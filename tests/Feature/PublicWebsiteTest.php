<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Division;
use App\Models\Member;
use App\Models\MemberPublication;
use App\Models\OrganizationProfile;
use App\Models\Position;
use App\Models\PublicContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicWebsiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_access_public_organization_info(): void
    {
        OrganizationProfile::create([
            'name' => 'ORBIT Org',
            'tagline' => 'Organize. Collaborate. Monitor.',
            'vision' => 'Visi',
            'mission' => 'Misi',
            'is_published' => true,
            'published_at' => now(),
        ]);

        Division::create(['name' => 'IT', 'description' => 'Divisi IT']);
        Position::create(['name' => 'Ketua', 'level' => 1]);

        $this->getJson('/public/organization')
            ->assertOk()
            ->assertJsonPath('profile.name', 'ORBIT Org')
            ->assertJsonCount(1, 'divisions')
            ->assertJsonCount(1, 'positions');
    }

    public function test_public_members_only_shows_published_and_hides_sensitive_fields(): void
    {
        $published = Member::create([
            'nim' => '123456789',
            'full_name' => 'Anggota Publik',
            'email' => 'publik@orbit.local',
            'phone' => '081234567890',
            'generation' => 2024,
            'full_bio' => 'Biodata sangat pribadi',
            'status' => 'active',
        ]);
        MemberPublication::create([
            'member_id' => $published->id,
            'is_published' => true,
            'public_bio' => 'Bio singkat publik',
            'consented_at' => now(),
        ]);

        $private = Member::create([
            'nim' => '987654321',
            'full_name' => 'Anggota Privat',
            'phone' => '089876543210',
            'generation' => 2024,
            'status' => 'active',
        ]);
        MemberPublication::create([
            'member_id' => $private->id,
            'is_published' => false,
        ]);

        $response = $this->getJson('/public/members');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.full_name', 'Anggota Publik')
            ->assertJsonMissing(['nim' => '123456789'])
            ->assertJsonMissing(['phone' => '081234567890'])
            ->assertJsonMissing(['full_bio' => 'Biodata sangat pribadi'])
            ->assertJsonMissing(['full_name' => 'Anggota Privat']);
    }

    public function test_public_members_statistics_and_parameter_validation(): void
    {
        $published = Member::create([
            'nim' => '111',
            'full_name' => 'A',
            'generation' => 2023,
            'status' => 'active',
        ]);
        MemberPublication::create([
            'member_id' => $published->id,
            'is_published' => true,
            'consented_at' => now(),
        ]);

        $unpublished = Member::create([
            'nim' => '222',
            'full_name' => 'B',
            'generation' => 2024,
            'status' => 'active',
        ]);
        MemberPublication::create([
            'member_id' => $unpublished->id,
            'is_published' => false,
        ]);

        // Legacy active member without a publication consent row is excluded.
        Member::create([
            'nim' => '333',
            'full_name' => 'C',
            'generation' => 2024,
            'status' => 'active',
        ]);

        $inactive = Member::create([
            'nim' => '444',
            'full_name' => 'D',
            'generation' => 2024,
            'status' => 'inactive',
        ]);
        MemberPublication::create([
            'member_id' => $inactive->id,
            'is_published' => true,
            'consented_at' => now(),
        ]);

        $this->getJson('/public/members/statistics')
            ->assertOk()
            ->assertJsonPath('total_active_members', 1)
            ->assertJsonCount(1, 'by_generation')
            ->assertJsonPath('by_generation.0.generation', 2023)
            ->assertJsonPath('by_generation.0.total', 1);

        $this->getJson('/public/members?generation=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['generation']);
    }

    public function test_public_activities_and_contents_hide_unpublished_items(): void
    {
        Activity::create(['title' => 'Kegiatan Publik', 'is_public' => true, 'status' => 'planned']);
        Activity::create(['title' => 'Kegiatan Internal', 'is_public' => false, 'status' => 'planned']);

        PublicContent::create(['slug' => 'tentang', 'title' => 'Tentang', 'content' => 'Isi', 'status' => 'published']);
        PublicContent::create(['slug' => 'rahasia', 'title' => 'Draft', 'content' => 'Draft', 'status' => 'draft']);

        $this->getJson('/public/activities')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Kegiatan Publik');

        $this->getJson('/public/contents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'tentang');

        $this->getJson('/public/contents/rahasia')->assertNotFound();
    }
}
