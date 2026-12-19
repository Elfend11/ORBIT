<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class AuditLogImmutabilityTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Audit',
            'email' => 'sekretaris-audit@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_database_triggers_reject_direct_update_and_delete_but_allow_insert(): void
    {
        $log = AuditLog::create([
            'admin_id' => $this->admin->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'target_id' => 1,
            'created_at' => now(),
        ]);

        try {
            DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'tampered']);
            $this->fail('Direct SQL update on audit_logs must be rejected by the database trigger.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'action' => 'create',
        ]);

        try {
            DB::table('audit_logs')->where('id', $log->id)->delete();
            $this->fail('Direct SQL delete on audit_logs must be rejected by the database trigger.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);

        $insertedId = DB::table('audit_logs')->insertGetId([
            'admin_id' => $this->admin->id,
            'role_name' => 'sekretaris',
            'action' => 'inserted',
            'module' => 'members',
            'target_id' => 2,
            'created_at' => now(),
        ]);

        $this->assertGreaterThan(0, $insertedId);
        $this->assertDatabaseHas('audit_logs', [
            'id' => $insertedId,
            'action' => 'inserted',
        ]);
    }

    public function test_eloquent_model_guards_reject_update_and_delete(): void
    {
        $log = AuditLog::create([
            'admin_id' => $this->admin->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'target_id' => 1,
            'created_at' => now(),
        ]);

        try {
            $log->update(['action' => 'tampered']);
            $this->fail('Model update on audit log must be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'action' => 'create',
        ]);

        try {
            $log->delete();
            $this->fail('Model delete on audit log must be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertDatabaseHas('audit_logs', ['id' => $log->id]);
    }
}
