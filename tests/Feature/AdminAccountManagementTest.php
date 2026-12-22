<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Role;
use App\Services\AdminService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminAccountManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->ketua = Admin::create([
            'role_id' => Role::where('name', 'ketua')->firstOrFail()->id,
            'name' => 'Ketua Akun',
            'email' => 'ketua-akun@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Akun',
            'email' => 'sekretaris-akun@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_access_admin_management_endpoints(): void
    {
        $this->getJson('/internal/admins')->assertUnauthorized();
        $this->getJson("/internal/admins/{$this->sekretaris->id}")->assertUnauthorized();
        $this->postJson('/internal/admins', [])->assertUnauthorized();
        $this->putJson("/internal/admins/{$this->sekretaris->id}", [])->assertUnauthorized();
        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")->assertUnauthorized();
        $this->postJson("/internal/admins/{$this->sekretaris->id}/activate")->assertUnauthorized();
    }

    public function test_both_roles_can_list_and_view_admins_without_password_exposure(): void
    {
        foreach ([$this->ketua, $this->sekretaris] as $actor) {
            $this->actingAs($actor);

            $list = $this->getJson('/internal/admins')->assertOk()->assertJsonPath('total', 2);
            $this->assertStringNotContainsString('password', $list->getContent());

            $show = $this->getJson("/internal/admins/{$this->sekretaris->id}")->assertOk()
                ->assertJsonPath('data.id', $this->sekretaris->id)
                ->assertJsonPath('data.role.name', 'sekretaris');
            $this->assertStringNotContainsString('password', $show->getContent());
        }
    }

    public function test_sekretaris_can_create_update_activate_and_deactivate_admins_with_audit(): void
    {
        $this->actingAs($this->sekretaris);

        $create = $this->postJson('/internal/admins', [
            'name' => 'Admin Baru',
            'email' => 'admin-baru@orbit.test',
            'password' => 'rahasia-awal-123',
            'role' => 'ketua',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Admin Baru')
            ->assertJsonPath('data.role.name', 'ketua')
            ->assertJsonPath('data.is_active', true);

        $this->assertStringNotContainsString('password', $create->getContent());
        $this->assertStringNotContainsString('rahasia-awal-123', $create->getContent());

        $adminId = $create->json('data.id');
        $created = Admin::findOrFail($adminId);
        $this->assertNotSame('rahasia-awal-123', $created->password);
        $this->assertTrue(Hash::check('rahasia-awal-123', $created->password));

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->sekretaris->id,
            'action' => 'create',
            'module' => 'admins',
            'target_id' => $adminId,
        ]);

        $createAudit = AuditLog::where('module', 'admins')->where('action', 'create')->firstOrFail();
        $this->assertStringNotContainsString('rahasia-awal-123', json_encode($createAudit->toArray()));
        $this->assertArrayNotHasKey('password', $createAudit->new_values ?? []);

        $originalHash = $created->password;

        $this->putJson("/internal/admins/{$adminId}", [
            'name' => 'Admin Baru Revisi',
            'email' => 'admin-baru-revisi@orbit.test',
            'role' => 'sekretaris',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Admin Baru Revisi')
            ->assertJsonPath('data.email', 'admin-baru-revisi@orbit.test')
            ->assertJsonPath('data.role.name', 'sekretaris');

        $this->assertSame($originalHash, Admin::findOrFail($adminId)->password);

        $this->putJson("/internal/admins/{$adminId}", [
            'password' => 'rahasia-baru-456',
        ])->assertOk();

        $updated = Admin::findOrFail($adminId);
        $this->assertTrue(Hash::check('rahasia-baru-456', $updated->password));
        $this->assertNotSame($originalHash, $updated->password);

        $updateAudit = AuditLog::where('module', 'admins')->where('action', 'update')->orderByDesc('id')->firstOrFail();
        $this->assertTrue($updateAudit->new_values['password_changed'] ?? false);
        $this->assertStringNotContainsString('rahasia-baru-456', json_encode($updateAudit->toArray()));
        $this->assertArrayNotHasKey('password', $updateAudit->new_values ?? []);

        $this->postJson("/internal/admins/{$adminId}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->sekretaris->id,
            'action' => 'deactivate',
            'module' => 'admins',
            'target_id' => $adminId,
        ]);

        auth()->logout();
        $this->postJson('/auth/login', [
            'email' => 'admin-baru-revisi@orbit.test',
            'password' => 'rahasia-baru-456',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertGuest();

        $this->actingAs($this->sekretaris);
        $this->postJson("/internal/admins/{$adminId}/deactivate")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Akun admin sudah nonaktif.');

        $this->postJson("/internal/admins/{$adminId}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->sekretaris->id,
            'action' => 'activate',
            'module' => 'admins',
            'target_id' => $adminId,
        ]);

        $this->postJson("/internal/admins/{$adminId}/activate")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Akun admin sudah aktif.');
    }

    public function test_admin_management_validation_errors(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/admins', [
            'name' => 'Duplikat',
            'email' => $this->ketua->email,
            'password' => 'password123',
            'role' => 'admin',
        ])->assertStatus(422)->assertJsonValidationErrors(['email', 'role']);

        $this->postJson('/internal/admins', [
            'name' => 'Password Pendek',
            'email' => 'pendek@orbit.test',
            'password' => '123',
            'role' => 'ketua',
        ])->assertStatus(422)->assertJsonValidationErrors(['password']);

        $this->putJson("/internal/admins/{$this->ketua->id}", [
            'email' => $this->sekretaris->email,
            'role' => 'admin',
        ])->assertStatus(422)->assertJsonValidationErrors(['email', 'role']);

        $this->assertDatabaseCount('admins', 2);
    }

    public function test_ketua_can_only_read_and_deactivate_sekretaris(): void
    {
        $otherKetua = Admin::create([
            'role_id' => $this->ketua->role_id,
            'name' => 'Ketua Lain',
            'email' => 'ketua-lain@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $otherSecretary = Admin::create([
            'role_id' => $this->sekretaris->role_id,
            'name' => 'Sekretaris Cadangan',
            'email' => 'sekretaris-cadangan@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->actingAs($this->ketua);

        $this->getJson('/internal/admins')->assertOk();
        $this->postJson('/internal/admins', [
            'name' => 'Dilarang',
            'email' => 'dilarang@orbit.test',
            'password' => 'password123',
            'role' => 'sekretaris',
        ])->assertForbidden();
        $this->putJson("/internal/admins/{$this->sekretaris->id}", ['name' => 'Dilarang'])->assertForbidden();
        $this->postJson("/internal/admins/{$this->sekretaris->id}/activate")->assertForbidden();
        $this->postJson("/internal/admins/{$this->ketua->id}/deactivate")->assertForbidden();
        $this->postJson("/internal/admins/{$otherKetua->id}/deactivate")->assertForbidden();

        $this->assertDatabaseHas('admins', ['id' => $this->ketua->id, 'is_active' => true]);
        $this->assertDatabaseHas('admins', ['id' => $otherKetua->id, 'is_active' => true]);

        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('admins', ['id' => $this->sekretaris->id, 'is_active' => false]);
        $this->assertDatabaseHas('admins', ['id' => $otherSecretary->id, 'is_active' => true]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->ketua->id,
            'action' => 'deactivate',
            'module' => 'admins',
            'target_id' => $this->sekretaris->id,
        ]);
    }

    public function test_self_deactivation_is_forbidden_and_inactive_admin_access_is_denied(): void
    {
        $this->actingAs($this->sekretaris);
        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")->assertForbidden();
        $this->assertDatabaseHas('admins', ['id' => $this->sekretaris->id, 'is_active' => true]);

        $target = Admin::create([
            'role_id' => $this->sekretaris->role_id,
            'name' => 'Sekretaris Nonaktif',
            'email' => 'nonaktif@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->postJson("/internal/admins/{$target->id}/deactivate")->assertOk();

        auth()->logout();
        $this->actingAs($target->fresh());

        $this->getJson('/internal/admins')->assertUnauthorized();
        $this->getJson('/internal/divisions')->assertUnauthorized();
        $this->getJson('/internal/me')->assertUnauthorized();
    }

    public function test_sekretaris_cannot_change_own_role(): void
    {
        $this->actingAs($this->sekretaris);
        $originalRoleId = $this->sekretaris->role_id;
        $originalHash = $this->sekretaris->password;

        $this->putJson("/internal/admins/{$this->sekretaris->id}", [
            'role' => 'ketua',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Anda tidak dapat mengubah peran akun sendiri.');

        $fresh = $this->sekretaris->fresh('role');
        $this->assertSame($originalRoleId, $fresh->role_id);
        $this->assertSame('sekretaris', $fresh->role->name);
        $this->assertSame($originalHash, $fresh->password);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'update',
            'module' => 'admins',
            'target_id' => $this->sekretaris->id,
        ]);
    }

    public function test_ketua_cannot_change_any_admin_role(): void
    {
        $this->actingAs($this->ketua);
        $seskretarisRoleId = $this->sekretaris->role_id;

        $this->putJson("/internal/admins/{$this->sekretaris->id}", [
            'role' => 'ketua',
        ])->assertForbidden();

        $this->putJson("/internal/admins/{$this->ketua->id}", [
            'role' => 'sekretaris',
        ])->assertForbidden();

        $this->assertDatabaseHas('admins', [
            'id' => $this->sekretaris->id,
            'role_id' => $seskretarisRoleId,
        ]);
        $this->assertDatabaseHas('admins', [
            'id' => $this->ketua->id,
            'role_id' => $this->ketua->role_id,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'update',
            'module' => 'admins',
        ]);
    }

    public function test_sekretaris_can_change_other_secretary_role_without_exposing_password_in_audit(): void
    {
        $otherSecretary = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Lain',
            'email' => 'sekretaris-lain@orbit.test',
            'password' => Hash::make('rahasia-lain-789'),
            'is_active' => true,
        ]);
        $oldRoleId = $otherSecretary->role_id;
        $ketuaRoleId = Role::where('name', 'ketua')->firstOrFail()->id;

        $response = $this->actingAs($this->sekretaris)
            ->putJson("/internal/admins/{$otherSecretary->id}", [
                'role' => 'ketua',
                'password' => 'rahasia-ganti-999',
            ])->assertOk()
            ->assertJsonPath('data.role.name', 'ketua');

        $this->assertStringNotContainsString('password', $response->getContent());
        $this->assertStringNotContainsString('rahasia-ganti-999', $response->getContent());

        $fresh = $otherSecretary->fresh('role');
        $this->assertSame($ketuaRoleId, $fresh->role_id);
        $this->assertTrue(Hash::check('rahasia-ganti-999', $fresh->password));

        $audit = AuditLog::where('module', 'admins')
            ->where('action', 'update')
            ->where('target_id', $otherSecretary->id)
            ->firstOrFail();
        $this->assertSame($oldRoleId, $audit->old_values['role_id']);
        $this->assertSame('sekretaris', $audit->old_values['role']);
        $this->assertSame($ketuaRoleId, $audit->new_values['role_id']);
        $this->assertSame('ketua', $audit->new_values['role']);
        $this->assertTrue($audit->new_values['password_changed'] ?? false);
        $this->assertArrayNotHasKey('password', $audit->old_values ?? []);
        $this->assertArrayNotHasKey('password', $audit->new_values ?? []);
        $this->assertStringNotContainsString('rahasia-ganti-999', json_encode($audit->toArray()));
        $this->assertStringNotContainsString($fresh->password, json_encode($audit->toArray()));
    }

    public function test_last_active_secretary_role_change_is_rejected(): void
    {
        $service = $this->app->make(AdminService::class);
        $originalRoleId = $this->sekretaris->role_id;

        try {
            $service->update($this->sekretaris, ['role' => 'ketua'], $this->ketua);
            $this->fail('The last active Secretary must not lose the Secretary role.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('minimal satu Sekretaris aktif', $exception->getMessage());
        }

        $this->assertDatabaseHas('admins', [
            'id' => $this->sekretaris->id,
            'role_id' => $originalRoleId,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'update',
            'module' => 'admins',
            'target_id' => $this->sekretaris->id,
        ]);
    }

    public function test_status_changes_are_audited_and_self_deactivation_is_rejected(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")->assertForbidden();
        $this->assertDatabaseHas('admins', ['id' => $this->sekretaris->id, 'is_active' => true]);

        $otherSecretary = Admin::create([
            'role_id' => $this->sekretaris->role_id,
            'name' => 'Sekretaris Status',
            'email' => 'sekretaris-status@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->postJson("/internal/admins/{$otherSecretary->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $deactivateAudit = AuditLog::where('module', 'admins')
            ->where('action', 'deactivate')
            ->where('target_id', $otherSecretary->id)
            ->firstOrFail();
        $this->assertTrue($deactivateAudit->old_values['is_active']);
        $this->assertFalse($deactivateAudit->new_values['is_active']);
        $this->assertArrayNotHasKey('password', $deactivateAudit->old_values ?? []);
        $this->assertArrayNotHasKey('password', $deactivateAudit->new_values ?? []);

        $this->postJson("/internal/admins/{$otherSecretary->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $activateAudit = AuditLog::where('module', 'admins')
            ->where('action', 'activate')
            ->where('target_id', $otherSecretary->id)
            ->firstOrFail();
        $this->assertFalse($activateAudit->old_values['is_active']);
        $this->assertTrue($activateAudit->new_values['is_active']);
    }

    public function test_ketua_cannot_deactivate_last_active_secretary(): void
    {
        $this->actingAs($this->ketua);

        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'Sekretaris aktif terakhir tidak dapat dinonaktifkan. Tambahkan atau aktifkan Sekretaris lain terlebih dahulu.'
            );

        $this->assertDatabaseHas('admins', [
            'id' => $this->sekretaris->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'deactivate',
            'module' => 'admins',
            'target_id' => $this->sekretaris->id,
        ]);
    }

    public function test_ketua_can_deactivate_secretary_when_another_active_secretary_exists(): void
    {
        $otherSecretary = $this->createAdmin('sekretaris', 'Sekretaris Cadangan Dua', 'sekretaris-cadangan-dua@orbit.test');

        $this->actingAs($this->ketua);
        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('admins', [
            'id' => $this->sekretaris->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('admins', [
            'id' => $otherSecretary->id,
            'is_active' => true,
        ]);
    }

    public function test_deactivating_non_secretary_account_remains_allowed(): void
    {
        $otherKetua = $this->createAdmin('ketua', 'Ketua Nonaktif', 'ketua-nonaktif@orbit.test');

        $this->actingAs($this->sekretaris);
        $this->postJson("/internal/admins/{$otherKetua->id}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('admins', [
            'id' => $otherKetua->id,
            'is_active' => false,
        ]);
    }

    public function test_inactive_secretary_is_not_counted_as_active_for_last_secretary_guard(): void
    {
        $inactiveSecretary = $this->createAdmin(
            'sekretaris',
            'Sekretaris Nonaktif Guard',
            'sekretaris-nonaktif-guard@orbit.test',
            false
        );

        $this->actingAs($this->ketua);
        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")
            ->assertStatus(422);

        $this->assertDatabaseHas('admins', [
            'id' => $this->sekretaris->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('admins', [
            'id' => $inactiveSecretary->id,
            'is_active' => false,
        ]);
    }

    public function test_deactivation_requests_cannot_remove_all_active_secretaries(): void
    {
        // SQLite cannot execute a true InnoDB concurrent race. This verifies the
        // invariant across successive requests; the role-row lock is the MySQL
        // concurrency guard and remains subject to staging validation.
        $otherSecretary = $this->createAdmin('sekretaris', 'Sekretaris Kedua', 'sekretaris-kedua@orbit.test');

        $this->actingAs($this->ketua);
        $this->postJson("/internal/admins/{$otherSecretary->id}/deactivate")->assertOk();
        $this->postJson("/internal/admins/{$this->sekretaris->id}/deactivate")->assertStatus(422);

        $this->assertDatabaseHas('admins', [
            'id' => $this->sekretaris->id,
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('admins', [
            'id' => $otherSecretary->id,
            'is_active' => false,
        ]);
        $this->assertSame(
            1,
            Admin::where('role_id', $this->sekretaris->role_id)->where('is_active', true)->count()
        );
    }

    public function test_secretary_activation_respects_authorization(): void
    {
        $inactiveSecretary = $this->createAdmin(
            'sekretaris',
            'Sekretaris Untuk Diaktifkan',
            'sekretaris-aktifkan@orbit.test',
            false
        );

        $this->actingAs($this->ketua);
        $this->postJson("/internal/admins/{$inactiveSecretary->id}/activate")->assertForbidden();

        $this->actingAs($this->sekretaris);
        $this->postJson("/internal/admins/{$inactiveSecretary->id}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('admins', [
            'id' => $inactiveSecretary->id,
            'is_active' => true,
        ]);
    }

    private function createAdmin(string $role, string $name, string $email, bool $isActive = true): Admin
    {
        return Admin::create([
            'role_id' => Role::where('name', $role)->firstOrFail()->id,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('password123'),
            'is_active' => $isActive,
        ]);
    }
}
