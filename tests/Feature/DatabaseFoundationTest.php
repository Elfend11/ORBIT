<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Tests\TestCase;

class DatabaseFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_25_orbit_tables_exist(): void
    {
        $tables = [
            'roles', 'admins', 'organization_profiles', 'divisions', 'positions',
            'members', 'member_publications', 'work_programs', 'tasks', 'task_members',
            'progress_adjustments', 'activities', 'activity_schedules', 'activity_responsibles',
            'lpj_documents', 'lpj_extractions', 'lpj_committee_members', 'lpj_financial_items',
            'financial_categories', 'financial_transactions', 'financial_attachments',
            'evaluations', 'reports', 'public_contents', 'audit_logs',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} does not exist.");
        }
    }

    public function test_role_seeder_is_idempotent(): void
    {
        $this->seed(RoleSeeder::class);
        $this->seed(RoleSeeder::class);

        $this->assertDatabaseCount('roles', 2);
        $this->assertDatabaseHas('roles', ['name' => 'ketua']);
        $this->assertDatabaseHas('roles', ['name' => 'sekretaris']);
    }

    public function test_audit_log_is_append_only(): void
    {
        $this->seed(RoleSeeder::class);
        $role = Role::where('name', 'sekretaris')->firstOrFail();

        $admin = Admin::create([
            'role_id' => $role->id,
            'name' => 'Test Sekretaris',
            'email' => 'sekretaris.test@orbit.local',
            'password' => Hash::make('secret-test-123'),
            'is_active' => true,
        ]);

        $log = AuditLog::create([
            'admin_id' => $admin->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'target_id' => 1,
        ]);

        $this->expectException(LogicException::class);
        $log->update(['action' => 'tampered']);
    }
}
