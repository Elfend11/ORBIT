<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\Member;
use App\Models\MemberPublication;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MediaManagementTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');

        $this->ketua = Admin::create([
            'role_id' => Role::where('name', 'ketua')->firstOrFail()->id,
            'name' => 'Ketua Media',
            'email' => 'ketua-media@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Media',
            'email' => 'sekretaris-media@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    private function createMember(bool $published = true, string $status = 'active'): Member
    {
        $member = Member::create([
            'nim' => 'MEDIA-' . uniqid(),
            'full_name' => 'Anggota Media',
            'generation' => 2026,
            'division_id' => Division::create(['name' => 'Divisi ' . uniqid()])->id,
            'status' => $status,
        ]);

        MemberPublication::create([
            'member_id' => $member->id,
            'is_published' => $published,
            'public_bio' => 'Bio publik anggota',
            'consented_at' => $published ? now() : null,
        ]);

        return $member;
    }

    public function test_sekretaris_can_upload_member_photo_and_public_access_is_gated(): void
    {
        $member = $this->createMember(true, 'active');

        $this->actingAs($this->sekretaris);

        $response = $this->postJson("/internal/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->image('anggota.jpg', 40, 40),
        ])->assertOk()
            ->assertJsonPath('message', 'Foto anggota berhasil diunggah.');

        $updated = $member->fresh();
        $this->assertNotNull($updated->photo_path);
        $this->assertStringStartsWith('members/photos/', $updated->photo_path);
        $this->assertMatchesRegularExpression('#^members/photos/\d{4}/\d{2}/[0-9a-f-]+\.jpg$#', $updated->photo_path);
        Storage::disk('local')->assertExists($updated->photo_path);

        $this->assertDatabaseHas('audit_logs', [
            'admin_id' => $this->sekretaris->id,
            'action' => 'upload_photo',
            'module' => 'members',
            'target_id' => $member->id,
        ]);

        $list = $this->getJson('/public/members')->assertOk()
            ->assertJsonPath('data.0.photo_url', "/public/members/{$member->id}/photo");
        $this->assertStringNotContainsString($updated->photo_path, $list->getContent());
        $this->assertStringNotContainsString('photo_path', $list->getContent());

        $photo = $this->get("/public/members/{$member->id}/photo")->assertOk();
        $this->assertSame(Storage::disk('local')->get($updated->photo_path), $photo->streamedContent() ?: file_get_contents($photo->baseResponse->getFile()->getPathname()));

        // Unpublished members are not publicly served.
        $member->publication()->update(['is_published' => false]);
        $this->get("/public/members/{$member->id}/photo")->assertNotFound();

        // Inactive published members are not publicly served either.
        $member->publication()->update(['is_published' => true]);
        $member->update(['status' => 'inactive']);
        $this->get("/public/members/{$member->id}/photo")->assertNotFound();

        // Missing underlying files return 404.
        $member->update(['status' => 'active']);
        Storage::disk('local')->delete($updated->photo_path);
        $this->get("/public/members/{$member->id}/photo")->assertNotFound();
    }

    public function test_replacing_photo_removes_old_file_and_invalid_upload_is_rejected(): void
    {
        $member = $this->createMember();

        $this->actingAs($this->sekretaris);

        $firstPath = $this->postJson("/internal/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->image('pertama.png', 20, 20),
        ])->assertOk()->json('data.photo_path');

        $this->assertStringEndsWith('.png', $firstPath);
        Storage::disk('local')->assertExists($firstPath);

        $secondPath = $this->postJson("/internal/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->image('kedua.webp', 20, 20),
        ])->assertOk()->json('data.photo_path');

        $this->assertNotSame($firstPath, $secondPath);
        $this->assertStringEndsWith('.webp', $secondPath);
        Storage::disk('local')->assertMissing($firstPath);
        Storage::disk('local')->assertExists($secondPath);

        $this->postJson("/internal/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->create('dokumen.pdf', 20, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors(['photo']);

        $this->assertSame($secondPath, $member->fresh()->photo_path);
        Storage::disk('local')->assertExists($secondPath);
    }

    public function test_photo_upload_requires_sekretaris_role(): void
    {
        $member = $this->createMember();

        $this->postJson("/internal/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->image('tamu.jpg', 10, 10),
        ])->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->postJson("/internal/members/{$member->id}/photo", [
            'photo' => UploadedFile::fake()->image('ketua.jpg', 10, 10),
        ])->assertForbidden();

        $this->assertNull($member->fresh()->photo_path);
        $this->assertDatabaseMissing('audit_logs', [
            'action' => 'upload_photo',
            'module' => 'members',
            'target_id' => $member->id,
        ]);
    }

    public function test_uploaded_photo_urls_are_only_exposed_for_published_members(): void
    {
        $unpublished = $this->createMember(false);
        $unpublished->update(['photo_path' => 'members/photos/2026/12/tidak-publik.jpg']);
        Storage::disk('local')->put('members/photos/2026/12/tidak-publik.jpg', 'gambar');

        $this->getJson('/public/members')->assertOk()->assertJsonCount(0, 'data');
        $this->get("/public/members/{$unpublished->id}/photo")->assertNotFound();
    }
}
