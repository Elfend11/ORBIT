<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\OrganizationProfile;
use App\Models\Role;
use App\Services\AuditLogService;
use App\Services\OrganizationProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class OrganizationProfileTest extends TestCase
{
    use RefreshDatabase;

    private Admin $ketua;
    private Admin $sekretaris;

    protected function setUp(): void
    {
        parent::setUp();

        $ketuaRole = Role::create(['name' => 'ketua', 'display_name' => 'Ketua']);
        $sekretarisRole = Role::create(['name' => 'sekretaris', 'display_name' => 'Sekretaris']);

        $this->ketua = Admin::create([
            'role_id' => $ketuaRole->id,
            'name' => 'Ketua Org',
            'email' => 'ketua-org@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => $sekretarisRole->id,
            'name' => 'Sekretaris Org',
            'email' => 'sekretaris-org@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_draft_is_not_visible_to_public_until_published(): void
    {
        $this->actingAs($this->sekretaris);

        $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Draft',
            'tagline' => 'Tagline Draft',
            'vision' => 'Visi Draft',
        ])->assertOk()
            ->assertJsonPath('data.is_published', false)
            ->assertJsonPath('data.draft_payload.name', 'ORBIT Draft');

        $this->assertDatabaseCount('organization_profiles', 1);
        $this->assertDatabaseHas('audit_logs', [
            'module' => 'organization_profiles',
            'action' => 'save_draft',
        ]);

        // Guest tidak melihat draft
        auth()->logout();
        $this->getJson('/')->assertOk();
        $this->assertNull(OrganizationProfile::where('is_published', true)->first());
    }

    public function test_publish_updates_public_profile_and_subsequent_draft_preserves_published_version(): void
    {
        $this->actingAs($this->sekretaris);

        // Simpan draft v1 lalu publish
        $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Resmi',
            'tagline' => 'Organize. Collaborate. Monitor.',
            'vision' => 'Visi v1',
        ])->assertOk();

        $this->postJson('/internal/organization-profile/publish')
            ->assertOk()
            ->assertJsonPath('data.is_published', true)
            ->assertJsonPath('data.name', 'ORBIT Resmi')
            ->assertJsonPath('data.vision', 'Visi v1');

        $this->assertDatabaseHas('audit_logs', [
            'module' => 'organization_profiles',
            'action' => 'publish',
        ]);

        // Simpan draft v2 tanpa publish -> versi publik v1 tetap terjaga
        $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Revisi Draft',
            'tagline' => 'Tagline Baru',
            'vision' => 'Visi v2',
        ])->assertOk();

        $this->assertDatabaseCount('organization_profiles', 1);
        $published = OrganizationProfile::where('is_published', true)->first();
        $this->assertNotNull($published);
        $this->assertEquals('ORBIT Resmi', $published->name);
        $this->assertEquals('Visi v1', $published->vision);
        $this->assertEquals('ORBIT Revisi Draft', $published->draft_payload['name']);
    }

    public function test_ketua_can_read_but_cannot_modify_or_publish_organization_profile(): void
    {
        $this->actingAs($this->ketua);

        $this->getJson('/internal/organization-profile')->assertOk();
        $this->putJson('/internal/organization-profile', ['name' => 'Coba Ubah'])->assertForbidden();
        $this->postJson('/internal/organization-profile/publish')->assertForbidden();
    }

    public function test_draft_profile_is_never_public_and_publishing_preserves_published_fields(): void
    {
        $this->actingAs($this->sekretaris);

        $this->putJson('/internal/organization-profile', [
            'name' => 'Draft Publik',
            'tagline' => 'Tagline Draft',
            'vision' => 'Visi Draft',
        ])->assertOk();

        $this->getJson('/internal/organization-profile')
            ->assertOk()
            ->assertJsonPath('data.draft_payload.name', 'Draft Publik');

        auth()->logout();
        $publicDraft = $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile', null);
        $this->assertStringNotContainsString('Draft Publik', $publicDraft->getContent());
        $this->assertStringNotContainsString('draft_payload', $publicDraft->getContent());
        $this->getJson('/public/organization/logo')->assertNotFound();

        $this->actingAs($this->sekretaris);
        $this->postJson('/internal/organization-profile/publish')
            ->assertOk()
            ->assertJsonPath('data.name', 'Draft Publik')
            ->assertJsonPath('data.is_published', true);

        auth()->logout();
        $publicPublished = $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.name', 'Draft Publik')
            ->assertJsonPath('profile.vision', 'Visi Draft');
        $this->assertStringNotContainsString('draft_payload', $publicPublished->getContent());

        $this->actingAs($this->sekretaris);
        $this->putJson('/internal/organization-profile', [
            'name' => 'Draft Kedua',
            'tagline' => 'Tagline Kedua',
            'vision' => 'Visi Kedua',
        ])->assertOk();

        auth()->logout();
        $publicAfterDraft = $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.name', 'Draft Publik')
            ->assertJsonPath('profile.vision', 'Visi Draft');
        $this->assertStringNotContainsString('Draft Kedua', $publicAfterDraft->getContent());
        $this->assertStringNotContainsString('Visi Kedua', $publicAfterDraft->getContent());
    }

    public function test_publish_failure_keeps_previously_published_profile_intact(): void
    {
        $this->actingAs($this->sekretaris);

        $this->putJson('/internal/organization-profile', [
            'name' => 'Versi Publik',
            'tagline' => 'Tagline Publik',
            'vision' => 'Visi Publik',
        ])->assertOk();
        $this->postJson('/internal/organization-profile/publish')->assertOk();

        $publishedAt = OrganizationProfile::firstOrFail()->published_at?->toDateTimeString();
        $this->assertNotNull($publishedAt);

        DB::table('organization_profiles')->update([
            'draft_payload' => json_encode(['name' => '']),
        ]);

        $this->postJson('/internal/organization-profile/publish')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Tidak ada draft profil organisasi yang valid untuk diterbitkan.');

        $profile = OrganizationProfile::firstOrFail();
        $this->assertTrue($profile->is_published);
        $this->assertSame('Versi Publik', $profile->name);
        $this->assertSame('Visi Publik', $profile->vision);
        $this->assertSame($publishedAt, $profile->published_at?->toDateTimeString());

        $this->putJson('/internal/organization-profile', [
            'name' => 'Versi Baru',
            'tagline' => 'Tagline Baru',
            'vision' => 'Visi Baru',
        ])->assertOk();

        $this->mock(AuditLogService::class, function ($mock): void {
            $mock->shouldReceive('record')->andThrow(new RuntimeException('audit db failure'));
        });

        $service = $this->app->make(OrganizationProfileService::class);

        try {
            $service->publish($this->sekretaris);
            $this->fail('Publish must fail when audit logging fails.');
        } catch (RuntimeException $exception) {
            $this->assertSame('audit db failure', $exception->getMessage());
        }

        $profile = OrganizationProfile::firstOrFail();
        $this->assertTrue($profile->is_published);
        $this->assertSame('Versi Publik', $profile->name);
        $this->assertSame('Tagline Publik', $profile->tagline);
        $this->assertSame('Visi Publik', $profile->vision);
        $this->assertSame('Versi Baru', $profile->draft_payload['name'] ?? null);
        $this->assertSame($publishedAt, $profile->published_at?->toDateTimeString());
    }

    public function test_logo_upload_stays_in_draft_until_publish_and_old_logo_is_cleaned(): void
    {
        Storage::fake('local');

        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/organization-profile/logo', [
            'logo' => UploadedFile::fake()->image('logo-awal.jpg', 20, 20),
        ])->assertStatus(422)
            ->assertJsonPath('message', 'Profil organisasi belum tersedia. Silakan simpan draft profil terlebih dahulu.');

        $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Logo',
            'vision' => 'Visi Logo',
        ])->assertOk();

        $this->postJson('/internal/organization-profile/logo', [
            'logo' => UploadedFile::fake()->create('logo.pdf', 20, 'application/pdf'),
        ])->assertStatus(422)->assertJsonValidationErrors(['logo']);

        $this->postJson('/internal/organization-profile/logo', [
            'logo' => UploadedFile::fake()->image('logo-1.jpg', 30, 30),
        ])->assertOk()
            ->assertJsonPath('message', 'Logo organisasi berhasil diunggah ke draft.');

        $firstDraft = OrganizationProfile::firstOrFail()->draft_logo_path;
        $this->assertNotNull($firstDraft);
        $this->assertStringStartsWith('organization/logo/', $firstDraft);
        $this->assertNull(OrganizationProfile::firstOrFail()->logo_path);
        Storage::disk('local')->assertExists($firstDraft);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'upload_logo',
            'module' => 'organization_profiles',
            'target_id' => OrganizationProfile::firstOrFail()->id,
        ]);

        auth()->logout();
        $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.logo_url', null);
        $this->get('/public/organization/logo')->assertNotFound();

        $this->actingAs($this->sekretaris);
        $this->postJson('/internal/organization-profile/logo', [
            'logo' => UploadedFile::fake()->image('logo-2.png', 30, 30),
        ])->assertOk();

        $secondDraft = OrganizationProfile::firstOrFail()->draft_logo_path;
        $this->assertNotSame($firstDraft, $secondDraft);
        $this->assertStringEndsWith('.png', $secondDraft);
        Storage::disk('local')->assertMissing($firstDraft);
        Storage::disk('local')->assertExists($secondDraft);

        $this->postJson('/internal/organization-profile/publish')
            ->assertOk()
            ->assertJsonPath('data.logo_path', $secondDraft)
            ->assertJsonPath('data.draft_logo_path', null);

        auth()->logout();
        $public = $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.logo_url', '/public/organization/logo');
        $this->assertStringNotContainsString($secondDraft, $public->getContent());
        $logo = $this->get('/public/organization/logo')->assertOk();
        $this->assertSame(Storage::disk('local')->get($secondDraft), $logo->streamedContent());

        $this->actingAs($this->sekretaris);
        $this->postJson('/internal/organization-profile/logo', [
            'logo' => UploadedFile::fake()->image('logo-3.webp', 30, 30),
        ])->assertOk();

        $thirdDraft = OrganizationProfile::firstOrFail()->draft_logo_path;
        $this->assertStringEndsWith('.webp', $thirdDraft);
        $this->assertSame($secondDraft, OrganizationProfile::firstOrFail()->logo_path);

        auth()->logout();
        $stillOld = $this->get('/public/organization/logo')->assertOk();
        $this->assertSame(Storage::disk('local')->get($secondDraft), $stillOld->streamedContent());

        $this->actingAs($this->ketua);
        $this->postJson('/internal/organization-profile/logo', [
            'logo' => UploadedFile::fake()->image('ketua.jpg', 20, 20),
        ])->assertForbidden();

        $this->actingAs($this->sekretaris);
        $this->putJson('/internal/organization-profile', [
            'name' => 'ORBIT Logo',
            'vision' => 'Visi Logo',
        ])->assertOk();
        $this->postJson('/internal/organization-profile/publish')
            ->assertOk()
            ->assertJsonPath('data.logo_path', $thirdDraft);

        Storage::disk('local')->assertMissing($secondDraft);
        Storage::disk('local')->assertExists($thirdDraft);

        auth()->logout();
        $newLogo = $this->get('/public/organization/logo')->assertOk();
        $this->assertSame(Storage::disk('local')->get($thirdDraft), $newLogo->streamedContent());
    }

    public function test_migration_marks_legacy_profiles_as_published_without_data_loss(): void
    {
        $migration = require database_path('migrations/2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php');

        $migration->down();

        $id = DB::table('organization_profiles')->insertGetId([
            'name' => 'Profil Lama',
            'tagline' => 'Tagline Lama',
            'vision' => 'Visi Lama',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration->up();

        $row = DB::table('organization_profiles')->find($id);
        $this->assertNotNull($row);
        $this->assertSame('Profil Lama', $row->name);
        $this->assertSame('Visi Lama', $row->vision);
        $this->assertSame(1, (int) $row->is_published);
        $this->assertNotNull($row->published_at);
        $this->assertNull($row->draft_payload);
    }
}
