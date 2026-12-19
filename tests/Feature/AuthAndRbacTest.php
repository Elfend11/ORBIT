<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class AuthAndRbacTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $ketuaRole = Role::where('name', 'ketua')->firstOrFail();
        $sekretarisRole = Role::where('name', 'sekretaris')->firstOrFail();

        $this->ketua = Admin::create([
            'role_id' => $ketuaRole->id,
            'name' => 'Ketua Test',
            'email' => 'ketua.test@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => $sekretarisRole->id,
            'name' => 'Sekretaris Test',
            'email' => 'sekretaris.test@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_admin_can_login_and_session_is_regenerated(): void
    {
        $oldSessionId = session()->getId();

        $response = $this->postJson('/auth/login', [
            'email' => $this->sekretaris->email,
            'password' => 'password123',
        ]);

        $response->assertOk()
            ->assertJsonPath('admin.role', 'sekretaris');

        $this->assertAuthenticatedAs($this->sekretaris);
        $this->assertNotEquals($oldSessionId, session()->getId());
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->sekretaris->id,
            'action' => 'login',
            'module' => 'auth',
        ]);
    }

    public function test_login_fails_with_invalid_credentials(): void
    {
        $response = $this->postJson('/auth/login', [
            'email' => $this->ketua->email,
            'password' => 'wrong-password',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        $this->assertGuest();
    }

    public function test_admin_can_logout_and_session_is_invalidated(): void
    {
        $this->actingAs($this->ketua);

        $response = $this->postJson('/auth/logout');

        $response->assertOk();
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->ketua->id,
            'action' => 'logout',
            'module' => 'auth',
        ]);
    }

    public function test_guest_cannot_access_internal_endpoints(): void
    {
        $this->getJson('/internal/me')->assertUnauthorized();
        $this->getJson('/internal/divisions')->assertUnauthorized();
        $this->postJson('/internal/divisions')->assertUnauthorized();
        $this->getJson('/internal/audit-logs')->assertUnauthorized();
    }

    public function test_ketua_has_read_only_access_and_cannot_write(): void
    {
        $this->actingAs($this->ketua);

        $this->getJson('/internal/me')->assertOk()->assertJsonPath('admin.role', 'ketua');
        $this->getJson('/internal/divisions')->assertOk();
        $this->getJson('/internal/audit-logs')->assertOk();
        $this->postJson('/internal/divisions', ['name' => 'Divisi Ketua'])->assertForbidden();
    }

    public function test_sekretaris_can_read_and_write_operational_data(): void
    {
        $this->actingAs($this->sekretaris);

        $this->getJson('/internal/divisions')->assertOk();
        $this->postJson('/internal/divisions', ['name' => 'Divisi Sekretaris'])->assertCreated();
        $this->getJson('/internal/audit-logs')->assertOk();
    }

    public function test_sekretaris_cannot_update_or_delete_audit_logs(): void
    {
        $log = AuditLog::create([
            'admin_id' => $this->sekretaris->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'target_id' => 1,
        ]);

        $this->assertFalse($this->sekretaris->can('update', $log));
        $this->assertFalse($this->sekretaris->can('delete', $log));

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/auth/login', [
                'email' => $this->ketua->email,
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $response = $this->postJson('/auth/login', [
            'email' => $this->ketua->email,
            'password' => 'password123',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
        $this->assertGuest();
    }
}
