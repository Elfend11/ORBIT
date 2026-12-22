<?php

namespace Tests\MariaDb;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\LpjDocument;
use App\Models\LpjDocumentVersion;
use App\Models\LpjExtraction;
use App\Models\Member;
use App\Models\OrganizationProfile;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class MariaDbApplicationIntegrationTest extends MariaDbIntegrationTestCase
{
    private function uri(string $path): string
    {
        return $path;
    }

    public function test_authentication_rbac_and_audit_trail_against_mariadb(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $this->getJson('/internal/me')->assertUnauthorized();
        $this->postJson('/internal/divisions', ['name' => 'Guest Division'])->assertUnauthorized();
        $this->getJson('/internal/audit-logs')->assertUnauthorized();

        $this->postJson('/auth/login', [
            'email' => $sekretaris->email,
            'password' => 'wrong-password',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertGuest();

        $inactiveRole = Role::where('name', 'sekretaris')->firstOrFail();
        $inactive = Admin::create([
            'role_id' => $inactiveRole->id,
            'name' => 'Inactive Admin ' . $this->suffix,
            'email' => 'inactive-' . $this->suffix . '@example.test',
            'password' => Hash::make('password123'),
            'is_active' => false,
        ]);
        $this->postJson('/auth/login', [
            'email' => $inactive->email,
            'password' => 'password123',
        ])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->assertGuest();

        $this->postJson('/auth/login', [
            'email' => $sekretaris->email,
            'password' => 'password123',
        ])->assertOk()->assertJsonPath('admin.role', 'sekretaris');
        $this->assertAuthenticatedAs($sekretaris);
        $this->assertNotNull($sekretaris->fresh()->last_login_at);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'role_name' => 'sekretaris',
            'action' => 'login',
            'module' => 'auth',
            'target_id' => $sekretaris->id,
        ]);

        $this->getJson('/internal/me')->assertOk()->assertJsonPath('admin.id', $sekretaris->id);
        $this->getJson('/internal/divisions')->assertOk();
        $division = $this->postJson('/internal/divisions', ['name' => 'Divisi RBAC ' . $this->suffix])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Divisi RBAC ' . $this->suffix);
        $divisionId = $division->json('data.id');
        $this->assertDatabaseHas('divisions', ['id' => $divisionId, 'name' => 'Divisi RBAC ' . $this->suffix]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'create',
            'module' => 'divisions',
            'target_id' => $divisionId,
        ]);

        $this->postJson('/auth/logout')->assertOk();
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'logout',
            'module' => 'auth',
        ]);

        $this->actingAs($ketua);
        $this->getJson('/internal/me')->assertOk()->assertJsonPath('admin.role', 'ketua');
        $this->getJson('/internal/divisions')->assertOk();
        $this->getJson('/internal/members')->assertOk();
        $this->getJson('/internal/work-programs')->assertOk();
        $this->getJson('/internal/lpj-documents')->assertOk();
        $this->getJson('/internal/finance/summary')->assertOk();
        $this->getJson('/internal/reports')->assertOk();
        $this->getJson('/internal/audit-logs')->assertOk();
        $this->postJson('/internal/divisions', ['name' => 'Ketua Dilarang'])->assertForbidden();
        $this->putJson("/internal/divisions/{$divisionId}", ['name' => 'Ketua Ubah'])->assertForbidden();
        $this->deleteJson("/internal/divisions/{$divisionId}")->assertForbidden();
        $this->postJson('/internal/finance/categories', ['name' => 'Ketua Kategori', 'type' => 'income'])->assertForbidden();
        $this->assertDatabaseMissing('divisions', ['name' => 'Ketua Dilarang']);
        $this->assertDatabaseHas('divisions', ['id' => $divisionId]);
    }

    public function test_admin_account_management_guards_roles_passwords_and_last_secretary(): void
    {
        $admins = $this->seedAdmins();
        $ketua = $admins['ketua'];
        $sekretaris = $admins['sekretaris'];

        $this->actingAs($sekretaris);

        $created = $this->postJson('/internal/admins', [
            'name' => 'Admin Baru ' . $this->suffix,
            'email' => 'admin-baru-' . $this->suffix . '@example.test',
            'password' => 'rahasia-awal-123',
            'role' => 'sekretaris',
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('data.role.name', 'sekretaris')
            ->assertJsonPath('data.is_active', true);

        $this->assertStringNotContainsString('password', $created->getContent());
        $newAdminId = $created->json('data.id');
        $newAdmin = Admin::findOrFail($newAdminId);
        $this->assertTrue(Hash::check('rahasia-awal-123', $newAdmin->password));
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'create',
            'module' => 'admins',
            'target_id' => $newAdminId,
        ]);

        $this->putJson("/internal/admins/{$newAdminId}", [
            'name' => 'Admin Diperbarui ' . $this->suffix,
            'email' => 'admin-baru-revisi-' . $this->suffix . '@example.test',
            'role' => 'ketua',
            'password' => 'rahasia-baru-456',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Admin Diperbarui ' . $this->suffix)
            ->assertJsonPath('data.email', 'admin-baru-revisi-' . $this->suffix . '@example.test')
            ->assertJsonPath('data.role.name', 'ketua');

        $freshNew = Admin::findOrFail($newAdminId);
        $this->assertTrue(Hash::check('rahasia-baru-456', $freshNew->password));
        $this->assertSame('ketua', $freshNew->role->name);
        $updateAudit = AuditLog::where('module', 'admins')
            ->where('action', 'update')
            ->where('target_id', $newAdminId)
            ->latest('id')
            ->firstOrFail();
        $this->assertTrue($updateAudit->new_values['password_changed'] ?? false);
        $this->assertStringNotContainsString('rahasia-baru-456', json_encode($updateAudit->toArray()));

        $this->putJson("/internal/admins/{$sekretaris->id}", [
            'role' => 'ketua',
        ])->assertStatus(422)->assertJsonPath('message', 'Anda tidak dapat mengubah peran akun sendiri.');
        $this->postJson("/internal/admins/{$sekretaris->id}/deactivate")->assertForbidden();

        $list = $this->getJson('/internal/admins?role=sekretaris&is_active=1&per_page=100')
            ->assertOk();
        $this->assertStringNotContainsString('password', $list->getContent());
        $this->getJson('/internal/admins?search=' . urlencode('admin-baru-revisi-' . $this->suffix))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.id', $newAdminId);
        $this->getJson("/internal/admins/{$newAdminId}")
            ->assertOk()
            ->assertJsonPath('data.role.name', 'ketua');

        $this->postJson('/internal/admins', [
            'name' => 'Validasi',
            'email' => 'bukan-email',
            'password' => '123',
            'role' => 'invalid',
        ])->assertStatus(422)->assertJsonValidationErrors(['email', 'password', 'role']);

        // Ketua is read-only and can only deactivate a Sekretaris through policy.
        $this->actingAs($ketua);
        $this->getJson('/internal/admins')->assertOk();
        $this->postJson('/internal/admins', [
            'name' => 'Dilarang',
            'email' => 'dilarang-' . $this->suffix . '@example.test',
            'password' => 'password123',
            'role' => 'ketua',
        ])->assertForbidden();
        $this->putJson("/internal/admins/{$sekretaris->id}", ['name' => 'Dilarang'])->assertForbidden();
        $this->postJson("/internal/admins/{$ketua->id}/deactivate")->assertForbidden();

        // The only active Sekretaris cannot be deactivated even by Ketua.
        $this->postJson("/internal/admins/{$sekretaris->id}/deactivate")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Sekretaris aktif terakhir tidak dapat dinonaktifkan. Tambahkan atau aktifkan Sekretaris lain terlebih dahulu.');
        $this->assertTrue($sekretaris->fresh()->is_active);

        // With a second active Sekretaris, deactivation and activation are allowed and audited.
        $this->actingAs($sekretaris);
        $secondId = $this->postJson('/internal/admins', [
            'name' => 'Sekretaris Dua ' . $this->suffix,
            'email' => 'sekretaris-dua-' . $this->suffix . '@example.test',
            'password' => 'password123',
            'role' => 'sekretaris',
            'is_active' => true,
        ])->assertCreated()->json('data.id');

        $this->actingAs($ketua);
        $this->postJson("/internal/admins/{$secondId}/deactivate")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $ketua->id,
            'action' => 'deactivate',
            'module' => 'admins',
            'target_id' => $secondId,
        ]);
        $this->postJson("/internal/admins/{$secondId}/deactivate")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Akun admin sudah nonaktif.');

        $this->actingAs($sekretaris);
        $this->postJson("/internal/admins/{$secondId}/activate")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'activate',
            'module' => 'admins',
            'target_id' => $secondId,
        ]);

        $inactiveTarget = Admin::findOrFail($secondId);
        $inactiveTarget->update(['is_active' => false]);
        $this->actingAs($inactiveTarget);
        $this->getJson('/internal/me')->assertUnauthorized();
        $this->getJson('/internal/admins')->assertUnauthorized();
    }

    public function test_organization_profile_draft_publish_and_private_logo(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $this->actingAs($sekretaris);

        $this->postJson('/internal/organization-profile/publish')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Profil organisasi belum tersedia untuk diterbitkan.');

        $draft = $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Draft ' . $this->suffix,
            'tagline' => 'Organize. Collaborate. Monitor.',
            'description' => 'Deskripsi draft',
            'vision' => 'Visi Draft',
            'mission' => 'Misi Draft',
            'email' => 'org-' . $this->suffix . '@example.test',
            'phone' => '081200000001',
            'address' => 'Alamat Draft',
        ])->assertOk()
            ->assertJsonPath('data.is_published', false)
            ->assertJsonPath('data.draft_payload.name', 'ORBIT Draft ' . $this->suffix);

        $this->assertDatabaseHas('organization_profiles', [
            'id' => $draft->json('data.id'),
            'is_published' => false,
            'name' => 'ORBIT Draft ' . $this->suffix,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'save_draft',
            'module' => 'organization_profiles',
            'target_id' => $draft->json('data.id'),
        ]);
        $this->getJson('/public/organization')->assertOk()->assertJsonPath('profile', null);

        $logo = $this->makePngUploadedFile('logo-' . $this->suffix . '.png');
        $upload = $this->post('/internal/organization-profile/logo', [
            'logo' => $logo,
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('message', 'Logo organisasi berhasil diunggah ke draft.');
        $draftLogoPath = $upload->json('data.draft_logo_path');
        $this->assertNotEmpty($draftLogoPath);
        Storage::disk('local')->assertExists($draftLogoPath);
        $this->assertStringStartsWith('organization/logo/', $draftLogoPath);
        $this->get('/public/organization/logo')->assertNotFound();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'upload_logo',
            'module' => 'organization_profiles',
            'target_id' => $draft->json('data.id'),
        ]);

        $published = $this->postJson('/internal/organization-profile/publish')
            ->assertOk()
            ->assertJsonPath('message', 'Profil organisasi berhasil diterbitkan.')
            ->assertJsonPath('data.is_published', true)
            ->assertJsonPath('data.name', 'ORBIT Draft ' . $this->suffix)
            ->assertJsonPath('data.vision', 'Visi Draft')
            ->assertJsonPath('data.logo_path', $draftLogoPath)
            ->assertJsonPath('data.draft_payload', null);
        $profileId = $published->json('data.id');
        $this->assertDatabaseHas('organization_profiles', [
            'id' => $profileId,
            'is_published' => true,
            'name' => 'ORBIT Draft ' . $this->suffix,
            'logo_path' => $draftLogoPath,
            'draft_payload' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'publish',
            'module' => 'organization_profiles',
            'target_id' => $profileId,
        ]);

        $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.name', 'ORBIT Draft ' . $this->suffix)
            ->assertJsonPath('profile.vision', 'Visi Draft')
            ->assertJsonPath('profile.logo_url', '/public/organization/logo')
            ->assertJsonPath('profile.email', 'org-' . $this->suffix . '@example.test');
        $logoResponse = $this->get('/public/organization/logo');
        $logoResponse->assertOk();
        $this->assertStringStartsWith('image/png', (string) $logoResponse->headers->get('content-type'));

        // Editing the draft must not leak to the public profile until published again.
        $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Draft Baru ' . $this->suffix,
            'vision' => 'Visi Baru',
        ])->assertOk()->assertJsonPath('data.is_published', true)
            ->assertJsonPath('data.draft_payload.name', 'ORBIT Draft Baru ' . $this->suffix);
        $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.name', 'ORBIT Draft ' . $this->suffix)
            ->assertJsonPath('profile.vision', 'Visi Draft');

        $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Draft Final ' . $this->suffix,
            'vision' => 'Visi Final',
            'mission' => 'Misi Final',
        ])->assertOk();
        $this->postJson('/internal/organization-profile/publish')
            ->assertOk()
            ->assertJsonPath('data.name', 'ORBIT Draft Final ' . $this->suffix)
            ->assertJsonPath('data.vision', 'Visi Final');
        $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.name', 'ORBIT Draft Final ' . $this->suffix)
            ->assertJsonPath('profile.vision', 'Visi Final');

        $this->actingAs($ketua);
        $this->putJson('/internal/organization-profile', ['name' => 'Ketua Dilarang'])->assertForbidden();
        $this->postJson('/internal/organization-profile/publish')->assertForbidden();

        $this->assertDatabaseMissing('organization_profiles', ['name' => 'Ketua Dilarang']);
    }

    public function test_divisions_positions_members_consent_private_photos_and_public_directory(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $generation = 2037 + (crc32($this->suffix) % 30);

        $this->actingAs($sekretaris);

        $divisionId = $this->postJson('/internal/divisions', [
            'name' => 'Divisi Anggota ' . $this->suffix,
            'description' => 'Divisi pengujian',
        ])->assertCreated()->json('data.id');
        $this->postJson('/internal/divisions', ['name' => 'Divisi Anggota ' . $this->suffix])
            ->assertStatus(422)->assertJsonValidationErrors(['name']);
        $this->putJson("/internal/divisions/{$divisionId}", [
            'name' => 'Divisi Anggota Revisi ' . $this->suffix,
            'description' => 'Revisi',
        ])->assertOk()->assertJsonPath('data.name', 'Divisi Anggota Revisi ' . $this->suffix);

        $positionId = $this->postJson('/internal/positions', [
            'name' => 'Koordinator ' . $this->suffix,
            'level' => 2,
            'description' => 'Koordinator divisi',
        ])->assertCreated()->json('data.id');
        $this->putJson("/internal/positions/{$positionId}", [
            'name' => 'Koordinator Utama ' . $this->suffix,
            'level' => 1,
        ])->assertOk()->assertJsonPath('data.name', 'Koordinator Utama ' . $this->suffix);

        $publishedOneId = $this->postJson('/internal/members', [
            'nim' => 'NIM-PUB-' . $this->suffix,
            'full_name' => 'Anggota Publik Satu ' . $this->suffix,
            'email' => 'publik1-' . $this->suffix . '@example.test',
            'phone' => '081200000101',
            'generation' => $generation,
            'division_id' => $divisionId,
            'position_id' => $positionId,
            'full_bio' => 'Biodata pribadi lengkap satu',
            'status' => 'active',
            'is_published' => true,
            'public_bio' => 'Bio publik satu',
        ])->assertCreated()
            ->assertJsonPath('data.publication.is_published', true)
            ->json('data.id');

        $publishedTwoId = $this->postJson('/internal/members', [
            'nim' => 'NIM-PUB2-' . $this->suffix,
            'full_name' => 'Anggota Publik Dua ' . $this->suffix,
            'email' => 'publik2-' . $this->suffix . '@example.test',
            'phone' => '081200000102',
            'generation' => $generation,
            'division_id' => $divisionId,
            'position_id' => $positionId,
            'full_bio' => 'Biodata pribadi lengkap dua',
            'status' => 'active',
            'is_published' => true,
            'public_bio' => 'Bio publik dua',
        ])->assertCreated()->json('data.id');

        $unpublishedId = $this->postJson('/internal/members', [
            'nim' => 'NIM-PRIV-' . $this->suffix,
            'full_name' => 'Anggota Privat ' . $this->suffix,
            'generation' => $generation,
            'division_id' => $divisionId,
            'status' => 'active',
            'is_published' => false,
        ])->assertCreated()->json('data.id');

        $inactiveId = $this->postJson('/internal/members', [
            'nim' => 'NIM-OFF-' . $this->suffix,
            'full_name' => 'Anggota Nonaktif ' . $this->suffix,
            'generation' => $generation,
            'division_id' => $divisionId,
            'status' => 'inactive',
            'is_published' => true,
        ])->assertCreated()->json('data.id');

        $this->postJson('/internal/members', [
            'nim' => 'NIM-PUB-' . $this->suffix,
            'full_name' => 'Duplikat NIM',
            'generation' => $generation,
        ])->assertStatus(422)->assertJsonValidationErrors(['nim']);

        $this->assertDatabaseHas('members', [
            'id' => $publishedOneId,
            'nim' => 'NIM-PUB-' . $this->suffix,
            'full_bio' => 'Biodata pribadi lengkap satu',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('member_publications', [
            'member_id' => $publishedOneId,
            'is_published' => true,
            'public_bio' => 'Bio publik satu',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'create',
            'module' => 'members',
            'target_id' => $publishedOneId,
        ]);

        $list = $this->getJson("/internal/members?search=NIM-PUB-{$this->suffix}&per_page=50")->assertOk();
        $this->assertGreaterThanOrEqual(1, $list->json('total'));
        $this->getJson("/internal/members/{$publishedOneId}")
            ->assertOk()
            ->assertJsonPath('data.publication.public_bio', 'Bio publik satu');

        // Private photo upload and public photo gating through consent/status.
        $photoOne = $this->makePngUploadedFile('foto1-' . $this->suffix . '.png');
        $photoRes = $this->post("/internal/members/{$publishedOneId}/photo", [
            'photo' => $photoOne,
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('message', 'Foto anggota berhasil diunggah.');
        $photoPath = $photoRes->json('data.photo_path');
        $this->assertNotEmpty($photoPath);
        $this->assertStringStartsWith('members/photos/', $photoPath);
        Storage::disk('local')->assertExists($photoPath);

        $photoTwo = $this->makePngUploadedFile('foto2-' . $this->suffix . '.png');
        $this->post("/internal/members/{$publishedTwoId}/photo", [
            'photo' => $photoTwo,
        ], ['Accept' => 'application/json'])->assertOk();

        $invalidUpload = UploadedFile::fake()->createWithContent('dokumen.txt', 'not an image');
        $this->post("/internal/members/{$publishedOneId}/photo", [
            'photo' => $invalidUpload,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $publicList = $this->getJson("/public/members?division_id={$divisionId}&generation={$generation}&per_page=50")
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data');
        $publicRows = collect($publicList->json('data'))->keyBy('id');
        $this->assertTrue($publicRows->has($publishedOneId));
        $this->assertTrue($publicRows->has($publishedTwoId));
        $this->assertFalse($publicRows->has($unpublishedId));
        $this->assertFalse($publicRows->has($inactiveId));
        foreach ($publicRows as $row) {
            $this->assertArrayNotHasKey('nim', $row);
            $this->assertArrayNotHasKey('phone', $row);
            $this->assertArrayNotHasKey('email', $row);
            $this->assertArrayNotHasKey('full_bio', $row);
        }
        $this->assertStringNotContainsString('NIM-PUB-' . $this->suffix, $publicList->getContent());
        $this->assertStringNotContainsString('081200000101', $publicList->getContent());
        $this->assertStringNotContainsString('Biodata pribadi lengkap satu', $publicList->getContent());
        $this->assertSame('Bio publik satu', $publicRows[$publishedOneId]['public_bio']);
        $this->assertSame('/public/members/' . $publishedOneId . '/photo', $publicRows[$publishedOneId]['photo_url']);

        $this->getJson('/public/members/statistics')
            ->assertOk()
            ->assertJsonPath('total_active_members', 2)
            ->assertJsonPath('by_generation.0.generation', $generation)
            ->assertJsonPath('by_generation.0.total', 2);

        $publicPhoto = $this->get("/public/members/{$publishedOneId}/photo");
        $publicPhoto->assertOk();
        $this->assertStringStartsWith('image/png', (string) $publicPhoto->headers->get('content-type'));

        // Unpublishing withdraws directory, statistics, and photo access without deleting the member.
        $this->actingAs($sekretaris);
        $this->putJson("/internal/members/{$publishedOneId}", [
            'is_published' => false,
        ])->assertOk()->assertJsonPath('data.publication.is_published', false);
        $this->getJson("/public/members?division_id={$divisionId}&generation={$generation}&per_page=50")
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonCount(1, 'data');
        $this->getJson('/public/members/statistics')
            ->assertOk()->assertJsonPath('total_active_members', 1);
        $this->get("/public/members/{$publishedOneId}/photo")->assertNotFound();
        $this->get("/public/members/{$publishedTwoId}/photo")->assertOk();
        $this->assertDatabaseHas('members', ['id' => $publishedOneId, 'status' => 'active']);

        // Dependency guards and deletion.
        $this->deleteJson("/internal/divisions/{$divisionId}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Divisi tidak dapat dihapus karena masih memiliki anggota.');
        $this->deleteJson("/internal/positions/{$positionId}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Jabatan tidak dapat dihapus karena masih digunakan anggota.');
        $this->deleteJson("/internal/members/{$publishedOneId}")
            ->assertOk()
            ->assertJsonPath('message', 'Anggota dihapus.');
        $this->assertDatabaseMissing('members', ['id' => $publishedOneId]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'delete',
            'module' => 'members',
            'target_id' => $publishedOneId,
        ]);

        $this->deleteJson("/internal/members/{$publishedTwoId}")->assertOk();
        $this->deleteJson("/internal/members/{$unpublishedId}")->assertOk();
        $this->deleteJson("/internal/members/{$inactiveId}")->assertOk();
        $this->deleteJson("/internal/positions/{$positionId}")->assertOk();
        $this->deleteJson("/internal/divisions/{$divisionId}")->assertOk();

        $this->actingAs($ketua);
        $this->postJson('/internal/members', [
            'nim' => 'NIM-KETUA-' . $this->suffix,
            'full_name' => 'Dilarang',
            'generation' => $generation,
        ])->assertForbidden();
    }

    public function test_work_program_task_verification_rejection_progress_and_override_history(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];

        $generation = 2037 + (crc32($this->suffix) % 30);
        $divisionId = Division::create(['name' => 'Divisi Program ' . $this->suffix])->id;

        $memberId = $this->actingAs($sekretaris)->postJson('/internal/members', [
            'nim' => 'NIM-TASK-' . $this->suffix,
            'full_name' => 'Anggota Tugas ' . $this->suffix,
            'generation' => $generation,
        ])->assertCreated()->json('data.id');

        $programId = $this->postJson('/internal/work-programs', [
            'title' => 'Program Kerja ' . $this->suffix,
            'description' => 'Program pengujian',
            'objective' => 'Tujuan program',
            'target' => 'Target program',
            'division_id' => $divisionId,
            'period_year' => 2026,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'status' => 'planned',
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('work_programs', [
            'id' => $programId,
            'title' => 'Program Kerja ' . $this->suffix,
            'objective' => 'Tujuan program',
            'division_id' => $divisionId,
            'created_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'create',
            'module' => 'work_programs',
            'target_id' => $programId,
        ]);

        $this->putJson("/internal/work-programs/{$programId}", [
            'title' => 'Program Kerja Revisi ' . $this->suffix,
            'end_date' => '2027-01-15',
        ])->assertOk()->assertJsonPath('data.title', 'Program Kerja Revisi ' . $this->suffix);
        $this->postJson('/internal/work-programs', [
            'title' => 'Tanggal Salah',
            'division_id' => $divisionId,
            'period_year' => 2026,
            'start_date' => '2026-12-31',
            'end_date' => '2026-01-01',
        ])->assertStatus(422)->assertJsonValidationErrors(['end_date']);

        $taskOneId = $this->postJson("/internal/work-programs/{$programId}/tasks", [
            'title' => 'Tugas Satu ' . $this->suffix,
            'description' => 'Deskripsi satu',
            'status' => 'Belum Dikerjakan',
            'due_date' => '2026-06-30',
            'member_ids' => [$memberId],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'Belum Dikerjakan')
            ->assertJsonPath('data.members.0.id', $memberId)
            ->json('data.id');

        $taskTwoId = $this->postJson("/internal/work-programs/{$programId}/tasks", [
            'title' => 'Tugas Dua ' . $this->suffix,
            'status' => 'Sedang Dikerjakan',
        ])->assertCreated()->json('data.id');

        $this->postJson("/internal/work-programs/{$programId}/tasks", [
            'title' => 'Status Final Dilarang',
            'status' => 'Selesai',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->assertDatabaseMissing('tasks', ['title' => 'Status Final Dilarang']);

        $this->assertDatabaseHas('tasks', [
            'id' => $taskOneId,
            'work_program_id' => $programId,
            'status' => 'Belum Dikerjakan',
            'verified_at' => null,
        ]);
        $this->assertDatabaseHas('task_members', ['task_id' => $taskOneId, 'member_id' => $memberId]);

        $this->getJson("/internal/work-programs/{$programId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '0.00')
            ->assertJsonPath('data.final_progress', '0.00');

        $this->postJson("/internal/tasks/{$taskOneId}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.');
        $this->postJson("/internal/tasks/{$taskTwoId}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tugas hanya dapat diverifikasi dari status Menunggu Verifikasi.');

        $this->putJson("/internal/tasks/{$taskOneId}", ['status' => 'Selesai'])
            ->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->putJson("/internal/tasks/{$taskOneId}", [
            'status' => 'Menunggu Verifikasi',
            'description' => 'Siap diverifikasi',
        ])->assertOk()->assertJsonPath('data.status', 'Menunggu Verifikasi');

        $this->postJson("/internal/tasks/{$taskOneId}/reject", ['reason' => '   '])
            ->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->postJson("/internal/tasks/{$taskOneId}/reject", ['reason' => 'Perlu perbaikan'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Sedang Dikerjakan');
        $this->assertDatabaseHas('tasks', [
            'id' => $taskOneId,
            'status' => 'Sedang Dikerjakan',
            'verified_at' => null,
            'verified_by' => null,
        ]);
        $rejectAudit = AuditLog::where('module', 'tasks')
            ->where('action', 'reject')
            ->where('target_id', $taskOneId)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('Perlu perbaikan', $rejectAudit->new_values['rejection_reason'] ?? null);

        $this->putJson("/internal/tasks/{$taskOneId}", ['status' => 'Menunggu Verifikasi'])
            ->assertOk();
        $this->postJson("/internal/tasks/{$taskOneId}/verify")
            ->assertOk()
            ->assertJsonPath('data.status', 'Selesai')
            ->assertJsonPath('data.verified_by', $sekretaris->id);
        $this->assertDatabaseHas('tasks', [
            'id' => $taskOneId,
            'status' => 'Selesai',
            'verified_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'verify',
            'module' => 'tasks',
            'target_id' => $taskOneId,
        ]);

        $this->getJson("/internal/work-programs/{$programId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '50.00')
            ->assertJsonPath('data.final_progress', '50.00');

        // Manual override is sticky and records fresh automatic progress plus audit history.
        $adjust = $this->postJson("/internal/work-programs/{$programId}/adjust-progress", [
            'adjusted_progress_value' => 75,
            'reason' => 'Menunggu verifikasi dokumentasi akhir',
        ])->assertOk()
            ->assertJsonPath('work_program.auto_progress', '50.00')
            ->assertJsonPath('work_program.final_progress', '75.00');
        $this->assertEquals(50.0, (float) $adjust->json('data.auto_progress_value'));
        $this->assertEquals(75.0, (float) $adjust->json('data.adjusted_progress_value'));
        $this->assertSame('Menunggu verifikasi dokumentasi akhir', $adjust->json('data.reason'));
        $this->assertSame($sekretaris->id, $adjust->json('data.adjusted_by'));
        $this->assertDatabaseHas('progress_adjustments', [
            'work_program_id' => $programId,
            'adjusted_progress_value' => 75.00,
            'adjusted_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $sekretaris->id,
            'action' => 'adjust_progress',
            'module' => 'work_programs',
            'target_id' => $programId,
        ]);

        $this->postJson('/internal/work-programs/' . $programId . '/adjust-progress', [
            'adjusted_progress_value' => 101,
            'reason' => 'Di luar rentang',
        ])->assertStatus(422)->assertJsonValidationErrors(['adjusted_progress_value']);
        $this->postJson('/internal/work-programs/' . $programId . '/adjust-progress', [
            'adjusted_progress_value' => 70,
        ])->assertStatus(422)->assertJsonValidationErrors(['reason']);

        $this->putJson("/internal/tasks/{$taskTwoId}", ['status' => 'Menunggu Verifikasi'])->assertOk();
        $this->postJson("/internal/tasks/{$taskTwoId}/verify")->assertOk()
            ->assertJsonPath('data.status', 'Selesai');

        $this->getJson("/internal/work-programs/{$programId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '100.00')
            ->assertJsonPath('data.final_progress', '75.00')
            ->assertJsonCount(1, 'data.progress_adjustments');

        $secondAdjust = $this->postJson("/internal/work-programs/{$programId}/adjust-progress", [
            'adjusted_progress_value' => 80,
            'reason' => 'Penyesuaian akhir kedua',
        ])->assertOk()
            ->assertJsonPath('work_program.auto_progress', '100.00')
            ->assertJsonPath('work_program.final_progress', '80.00');
        $this->assertEquals(100.0, (float) $secondAdjust->json('data.auto_progress_value'));

        $this->getJson("/internal/work-programs/{$programId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '100.00')
            ->assertJsonPath('data.final_progress', '80.00')
            ->assertJsonCount(2, 'data.progress_adjustments');

        $this->deleteJson("/internal/work-programs/{$programId}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Program kerja tidak dapat dihapus karena masih memiliki tugas, penyesuaian progres, kegiatan, atau evaluasi.');

        $this->deleteJson("/internal/tasks/{$taskOneId}")
            ->assertOk()
            ->assertJsonPath('message', 'Tugas dihapus.');
        $this->deleteJson("/internal/tasks/{$taskTwoId}")
            ->assertOk()
            ->assertJsonPath('message', 'Tugas dihapus.');
        $this->assertDatabaseMissing('tasks', ['id' => $taskOneId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'delete', 'module' => 'tasks', 'target_id' => $taskOneId]);
        $this->getJson("/internal/work-programs/{$programId}")
            ->assertOk()
            ->assertJsonPath('data.auto_progress', '0.00')
            ->assertJsonPath('data.final_progress', '80.00');
    }

    public function test_activity_schedules_responsibles_public_filter_and_deletion_guards(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $generation = 2037 + (crc32($this->suffix) % 30);
        $memberId = $this->actingAs($sekretaris)->postJson('/internal/members', [
            'nim' => 'NIM-ACT-' . $this->suffix,
            'full_name' => 'Penanggung Jawab ' . $this->suffix,
            'generation' => $generation,
        ])->assertCreated()->json('data.id');

        $activityId = $this->postJson('/internal/activities', [
            'title' => 'Kegiatan Publik ' . $this->suffix,
            'description' => 'Agenda kegiatan',
            'location' => 'Aula Utama',
            'status' => 'planned',
            'is_public' => true,
            'schedules' => [
                [
                    'start_datetime' => '2026-12-20 09:00:00',
                    'end_datetime' => '2026-12-20 12:00:00',
                    'location' => 'Aula Utama',
                    'notes' => 'Registrasi 08.30',
                ],
                [
                    'start_datetime' => '2026-12-21 09:00:00',
                    'end_datetime' => '2026-12-21 11:00:00',
                    'location' => 'Ruang Rapat',
                ],
            ],
            'responsible_ids' => [$memberId],
        ])->assertCreated()
            ->assertJsonPath('data.title', 'Kegiatan Publik ' . $this->suffix)
            ->assertJsonCount(2, 'data.schedules')
            ->assertJsonCount(1, 'data.responsibles')
            ->json('data.id');

        $this->assertDatabaseHas('activities', [
            'id' => $activityId,
            'title' => 'Kegiatan Publik ' . $this->suffix,
            'is_public' => true,
        ]);
        $this->assertDatabaseCount('activity_schedules', 2);
        $this->assertDatabaseHas('activity_responsibles', [
            'activity_id' => $activityId,
            'member_id' => $memberId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'create',
            'module' => 'activities',
            'target_id' => $activityId,
        ]);

        $this->getJson('/public/activities')
            ->assertOk()
            ->assertJsonPath('data.0.id', $activityId)
            ->assertJsonPath('data.0.title', 'Kegiatan Publik ' . $this->suffix)
            ->assertJsonCount(2, 'data.0.schedules');

        $this->getJson("/internal/activities/{$activityId}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Kegiatan Publik ' . $this->suffix)
            ->assertJsonCount(2, 'data.schedules')
            ->assertJsonPath('data.responsibles.0.id', $memberId);

        $this->putJson("/internal/activities/{$activityId}", [
            'title' => 'Kegiatan Publik Revisi ' . $this->suffix,
            'status' => 'ongoing',
            'schedules' => [
                [
                    'start_datetime' => '2026-12-22 13:00:00',
                    'end_datetime' => '2026-12-22 15:00:00',
                    'location' => 'Aula Baru',
                ],
            ],
            'responsible_ids' => [],
        ])->assertOk()
            ->assertJsonPath('data.title', 'Kegiatan Publik Revisi ' . $this->suffix)
            ->assertJsonCount(1, 'data.schedules')
            ->assertJsonCount(0, 'data.responsibles');
        $this->assertDatabaseHas('activity_schedules', [
            'activity_id' => $activityId,
            'location' => 'Aula Baru',
        ]);
        $this->assertDatabaseMissing('activity_schedules', [
            'activity_id' => $activityId,
            'location' => 'Aula Utama',
        ]);
        $this->assertDatabaseMissing('activity_responsibles', [
            'activity_id' => $activityId,
            'member_id' => $memberId,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'update',
            'module' => 'activities',
            'target_id' => $activityId,
        ]);

        $this->postJson('/internal/activities', [
            'title' => 'Jadwal Terbalik',
            'status' => 'planned',
            'is_public' => false,
            'schedules' => [
                [
                    'start_datetime' => '2026-12-20 12:00:00',
                    'end_datetime' => '2026-12-20 09:00:00',
                ],
            ],
        ])->assertStatus(422);

        // Private activity is hidden from the public website.
        $this->putJson("/internal/activities/{$activityId}", [
            'is_public' => false,
        ])->assertOk()->assertJsonPath('data.is_public', false);
        $this->getJson('/public/activities')
            ->assertOk()
            ->assertJsonMissing(['id' => $activityId]);

        $this->actingAs($ketua);
        $this->postJson('/internal/activities', ['title' => 'Ketua Dilarang'])->assertForbidden();
        $this->assertDatabaseMissing('activities', ['title' => 'Ketua Dilarang']);

        $this->actingAs($sekretaris);
        $this->deleteJson("/internal/activities/{$activityId}")
            ->assertOk()
            ->assertJsonPath('message', 'Kegiatan dihapus.');
        $this->assertDatabaseMissing('activities', ['id' => $activityId]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'activities',
            'target_id' => $activityId,
        ]);
    }

    public function test_lpj_upload_extraction_review_verification_rejection_reupload_and_revision(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];
        $ketua = $admins['ketua'];

        $divisionId = Division::create(['name' => 'Divisi LPJ ' . $this->suffix])->id;
        $programId = WorkProgram::create([
            'title' => 'Program LPJ ' . $this->suffix,
            'division_id' => $divisionId,
            'period_year' => 2026,
            'status' => 'ongoing',
            'created_by' => $sekretaris->id,
        ])->id;

        $this->actingAs($sekretaris);
        $activityId = $this->postJson('/internal/activities', [
            'work_program_id' => $programId,
            'title' => 'Kegiatan LPJ ' . $this->suffix,
            'status' => 'completed',
        ])->assertCreated()->json('data.id');

        $docx = $this->makeValidDocx('lpj-' . $this->suffix . '.docx', 'Rapat Anggota ' . $this->suffix);
        $upload = $this->post('/internal/lpj-documents', [
            'activity_id' => $activityId,
            'document' => $docx,
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('message', 'Dokumen LPJ berhasil diunggah.')
            ->assertJsonPath('data.verification_status', 'uploaded')
            ->assertJsonPath('data.revision_number', 1)
            ->assertJsonPath('data.original_filename', 'lpj-' . $this->suffix . '.docx');

        $docId = $upload->json('data.id');
        $originalPath = $upload->json('data.file_path');
        $this->assertStringStartsWith('lpj/', $originalPath);
        Storage::disk('local')->assertExists($originalPath);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'activity_id' => $activityId,
            'verification_status' => 'uploaded',
            'uploaded_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $docId,
            'revision_number' => 1,
            'file_path' => $originalPath,
            'uploaded_by' => $sekretaris->id,
            'revision_reason' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'upload',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);

        $this->getJson('/internal/lpj-documents?activity_id=' . $activityId . '&status=uploaded')
            ->assertOk()
            ->assertJsonPath('total', 1);
        $this->getJson("/internal/lpj-documents/{$docId}")
            ->assertOk()
            ->assertJsonPath('data.original_filename', 'lpj-' . $this->suffix . '.docx');

        // Verified verification gates.
        $this->postJson("/internal/lpj-documents/{$docId}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Dokumen belum diekstraksi sehingga tidak dapat diverifikasi.');

        $extract = $this->postJson("/internal/lpj-documents/{$docId}/extract")
            ->assertOk()
            ->assertJsonPath('data.activity_title', 'Rapat Anggota ' . $this->suffix)
            ->assertJsonPath('data.location', 'Aula Kampus')
            ->assertJsonPath('data.responsible_person', 'Budi Santoso');
        $this->assertDatabaseHas('lpj_documents', ['id' => $docId, 'verification_status' => 'extracted']);
        $this->assertDatabaseHas('lpj_extractions', [
            'lpj_document_id' => $docId,
            'activity_title' => 'Rapat Anggota ' . $this->suffix,
            'verified_by' => null,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'extract',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);

        $this->postJson("/internal/lpj-documents/{$docId}/verify")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Dokumen harus direview terlebih dahulu sebelum diverifikasi.');

        $review = $this->putJson("/internal/lpj-documents/{$docId}/extraction", [
            'activity_title' => 'Rapat Anggota Direview ' . $this->suffix,
            'activity_date' => '20 Desember 2026',
            'location' => 'Aula Utama Kampus',
            'responsible_person' => 'Budi Santoso',
            'implementation_results' => 'Kegiatan berjalan lancar',
            'obstacles' => 'Waktu terbatas',
            'solutions' => 'Koordinasi lebih awal',
            'evaluation_recommendations' => 'Dokumentasi dilengkapi',
            'committee_members' => [
                ['member_name' => 'Budi Santoso', 'role_name' => 'Ketua Pelaksana'],
                ['member_name' => 'Siti Aminah', 'role_name' => 'Sekretaris'],
            ],
            'financial_items' => [
                ['type' => 'income', 'description' => 'Dana Sponsorship', 'amount' => 500000],
                ['type' => 'expense', 'description' => 'Konsumsi Peserta', 'amount' => 150000],
            ],
        ])->assertOk()
            ->assertJsonPath('data.activity_title', 'Rapat Anggota Direview ' . $this->suffix)
            ->assertJsonPath('data.location', 'Aula Utama Kampus')
            ->assertJsonCount(2, 'data.committee_members')
            ->assertJsonCount(2, 'data.financial_items');

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'reviewed',
            'reviewed_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('lpj_committee_members', [
            'lpj_extraction_id' => $review->json('data.id'),
            'member_name' => 'Budi Santoso',
            'role_name' => 'Ketua Pelaksana',
        ]);
        $this->assertDatabaseHas('lpj_financial_items', [
            'lpj_extraction_id' => $review->json('data.id'),
            'type' => 'income',
            'description' => 'Dana Sponsorship',
            'amount' => 500000,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'review_extraction',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);

        $this->postJson("/internal/lpj-documents/{$docId}/verify")
            ->assertOk()
            ->assertJsonPath('message', 'Hasil ekstraksi LPJ berhasil diverifikasi.')
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.extraction.verified_by', $sekretaris->id);
        $this->assertDatabaseHas('lpj_extractions', [
            'lpj_document_id' => $docId,
            'verified_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'verify_extraction',
            'module' => 'lpj_documents',
            'target_id' => $docId,
        ]);

        // LPJ verification must never auto-create finance transactions.
        $this->assertDatabaseCount('financial_transactions', 0);

        // Verified document is immutable through services and database triggers.
        $this->postJson("/internal/lpj-documents/{$docId}/verify")->assertStatus(422);
        $this->postJson("/internal/lpj-documents/{$docId}/extract")->assertStatus(422);
        $this->putJson("/internal/lpj-documents/{$docId}/extraction", ['activity_title' => 'Ubah'])->assertStatus(422);
        $this->postJson("/internal/lpj-documents/{$docId}/reject", ['reason' => 'Coba tolak'])->assertStatus(422);
        $this->postJson('/internal/lpj-documents/' . $docId . '/reupload', [
            'document' => $this->makeValidDocx('reupload.docx'),
        ])->assertStatus(422);

        $versionRow = LpjDocumentVersion::where('lpj_document_id', $docId)->firstOrFail();
        $this->assertTriggerRejects(
            fn () => DB::table('lpj_documents')->where('id', $docId)->update(['original_filename' => 'tampered.docx']),
            'verified LPJ documents are immutable'
        );
        $this->assertTriggerRejects(
            fn () => DB::table('lpj_documents')->where('id', $docId)->delete(),
            'verified LPJ documents cannot be deleted'
        );
        $this->assertTriggerRejects(
            fn () => DB::table('lpj_document_versions')->where('id', $versionRow->id)->update(['revision_reason' => 'tampered']),
            'LPJ document versions are immutable and cannot be updated'
        );
        $this->assertTriggerRejects(
            fn () => DB::table('lpj_document_versions')->where('id', $versionRow->id)->delete(),
            'LPJ document versions are immutable and cannot be deleted'
        );
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'verified',
            'original_filename' => 'lpj-' . $this->suffix . '.docx',
        ]);

        // Private download access: guest denied, Ketua allowed, Sekretaris allowed.
        $this->getJson("/internal/lpj-documents/{$docId}/download")->assertOk();
        $this->actingAs($ketua);
        $download = $this->get("/internal/lpj-documents/{$docId}/download")->assertOk();
        $this->assertStringContainsString('lpj-' . $this->suffix . '.docx', (string) $download->headers->get('content-disposition'));
        $this->post("/internal/lpj-documents", [
            'activity_id' => $activityId,
            'document' => $this->makeValidDocx('ketua.docx'),
        ], ['Accept' => 'application/json'])->assertForbidden();

        // Post-verification correction creates a new revision and preserves the original.
        $this->actingAs($sekretaris);
        $revision = $this->post('/internal/lpj-documents/' . $docId . '/revise', [
            'document' => $this->makeValidDocx('revisi-' . $this->suffix . '.docx', 'Rapat Anggota Revisi ' . $this->suffix),
        ], ['Accept' => 'application/json'])->assertCreated()
            ->assertJsonPath('data.parent_document_id', $docId)
            ->assertJsonPath('data.revision_number', 2)
            ->assertJsonPath('data.verification_status', 'uploaded');
        $revisionId = $revision->json('data.id');
        $this->assertNotSame($docId, $revisionId);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $docId,
            'verification_status' => 'verified',
        ]);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $revisionId,
            'parent_document_id' => $docId,
            'revision_number' => 2,
            'verification_status' => 'uploaded',
        ]);
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $revisionId,
            'revision_number' => 2,
            'uploaded_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'revise',
            'module' => 'lpj_documents',
            'target_id' => $revisionId,
        ]);
        Storage::disk('local')->assertExists($originalPath);
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $docId,
            'revision_number' => 1,
        ]);
        $this->post('/internal/lpj-documents/' . $docId . '/revise', [
            'document' => $this->makeValidDocx('revisi-duplikat.docx'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Revisi untuk dokumen terverifikasi ini sudah dibuat atau sedang diproses.');
        $this->post('/internal/lpj-documents/' . $revisionId . '/revise', [
            'document' => $this->makeValidDocx('revisi-dari-unverified.docx'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Rejection, reupload, and version preservation.
        $rejectDoc = $this->post('/internal/lpj-documents', [
            'activity_id' => $activityId,
            'document' => $this->makeValidDocx('reject-' . $this->suffix . '.docx'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('data.id');
        $this->postJson("/internal/lpj-documents/{$rejectDoc}/extract")->assertOk();
        $this->postJson("/internal/lpj-documents/{$rejectDoc}/reject", [])->assertStatus(422)->assertJsonValidationErrors(['reason']);
        $this->postJson("/internal/lpj-documents/{$rejectDoc}/reject", ['reason' => 'Dokumen tidak lengkap'])
            ->assertOk()
            ->assertJsonPath('data.verification_status', 'rejected');
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $rejectDoc,
            'verification_status' => 'rejected',
            'rejection_reason' => 'Dokumen tidak lengkap',
            'rejected_by' => $sekretaris->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reject',
            'module' => 'lpj_documents',
            'target_id' => $rejectDoc,
        ]);
        $this->postJson("/internal/lpj-documents/{$rejectDoc}/reject", ['reason' => 'Tolak lagi'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Dokumen sudah dalam status ditolak.');

        $reuploaded = $this->post('/internal/lpj-documents/' . $rejectDoc . '/reupload', [
            'document' => $this->makeValidDocx('reupload-' . $this->suffix . '.docx'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('message', 'Dokumen LPJ berhasil diunggah ulang.')
            ->assertJsonPath('data.verification_status', 'uploaded')
            ->assertJsonPath('data.revision_number', 2)
            ->assertJsonPath('data.rejection_reason', null);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $rejectDoc,
            'verification_status' => 'uploaded',
            'revision_number' => 2,
            'rejection_reason' => null,
        ]);
        $this->assertDatabaseMissing('lpj_extractions', ['lpj_document_id' => $rejectDoc]);
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $rejectDoc,
            'revision_number' => 1,
        ]);
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $rejectDoc,
            'revision_number' => 2,
            'revision_reason' => 'Dokumen tidak lengkap',
        ]);
        $this->assertSame(2, LpjDocumentVersion::where('lpj_document_id', $rejectDoc)->count());
        $this->assertNotSame($originalPath, $reuploaded->json('data.file_path'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'reupload',
            'module' => 'lpj_documents',
            'target_id' => $rejectDoc,
        ]);

        // Extraction failure marks the document rejected while preserving the original file.
        $brokenUpload = $this->post('/internal/lpj-documents', [
            'activity_id' => $activityId,
            'document' => UploadedFile::fake()->createWithContent('rusak-' . $this->suffix . '.docx', 'bukan zip docx'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $brokenId = $brokenUpload->json('data.id');
        $brokenPath = $brokenUpload->json('data.file_path');
        $this->postJson("/internal/lpj-documents/{$brokenId}/extract")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Ekstraksi LPJ gagal.');
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $brokenId,
            'verification_status' => 'rejected',
        ]);
        $brokenExtraction = LpjExtraction::where('lpj_document_id', $brokenId)->firstOrFail();
        $this->assertArrayHasKey('error', $brokenExtraction->raw_payload ?? []);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'extract_failed',
            'module' => 'lpj_documents',
            'target_id' => $brokenId,
        ]);
        Storage::disk('local')->assertExists($brokenPath);

        // Unsupported format rejected at validation.
        $this->post('/internal/lpj-documents', [
            'activity_id' => $activityId,
            'document' => UploadedFile::fake()->createWithContent('salah-' . $this->suffix . '.txt', 'plain text'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Guest access to private LPJ endpoints is denied.
        $this->app['auth']->forgetGuards();
        auth()->logout();
        $this->getJson('/internal/lpj-documents')->assertUnauthorized();
        $this->getJson("/internal/lpj-documents/{$docId}/download")->assertUnauthorized();
    }

    /**
     * @param  callable(): mixed  $operation
     */
    private function assertTriggerRejects(callable $operation, string $expectedMessage): void
    {
        try {
            $operation();
            $this->fail('Expected database trigger rejection: ' . $expectedMessage);
        } catch (QueryException $e) {
            $this->assertSame('45000', (string) ($e->errorInfo[0] ?? ''));
            $this->assertSame(1644, (int) ($e->errorInfo[1] ?? 0));
            $this->assertStringContainsString($expectedMessage, (string) ($e->errorInfo[2] ?? $e->getMessage()));
        }
    }
}
