<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\PublicContent;
use App\Models\Role;
use App\Services\AuditLogService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use LogicException;
use Tests\TestCase;

class AuditLogPublicContentTest extends TestCase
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
            'name' => 'Ketua M11',
            'email' => 'ketua.m11@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris M11',
            'email' => 'sekretaris.m11@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    private function log(
        Admin $admin,
        string $action,
        string $module,
        ?int $targetId = null,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?string $createdAt = null
    ): AuditLog {
        return AuditLog::create([
            'admin_id' => $admin->id,
            'role_name' => $admin->role?->name ?? 'unknown',
            'action' => $action,
            'module' => $module,
            'target_id' => $targetId,
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'created_at' => $createdAt ?? now(),
        ]);
    }

    // ---------------- M11-01 AUDIT LOG ----------------

    public function test_audit_log_readable_by_ketua_and_sekretaris_but_not_guest(): void
    {
        $this->log($this->sekretaris, 'create', 'members', 11);

        $this->getJson('/internal/audit-logs')->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson('/internal/audit-logs')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.module', 'members')
            ->assertJsonPath('data.0.admin.name', 'Sekretaris M11');

        $this->actingAs($this->sekretaris);
        $this->getJson('/internal/audit-logs')->assertOk()->assertJsonPath('total', 1);
    }

    public function test_audit_log_filters_pagination_and_latest_ordering(): void
    {
        $this->log($this->sekretaris, 'create', 'members', 1, null, null, now()->subDays(3)->toDateTimeString());
        $this->log($this->ketua, 'delete', 'finance', 2, ['amount' => 10], null, now()->subDay()->toDateTimeString());
        $this->log($this->sekretaris, 'update', 'finance', 3, ['amount' => 10], ['amount' => 20], now()->toDateTimeString());
        $this->log($this->sekretaris, 'generate_report', 'reports', 4, null, null, now()->subHours(2)->toDateTimeString());

        $this->actingAs($this->sekretaris);

        $this->getJson('/internal/audit-logs')->assertOk()->assertJsonPath('total', 4);

        $this->getJson('/internal/audit-logs?module=finance')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.action', 'update');

        $this->getJson('/internal/audit-logs?action=generate_report')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.module', 'reports');

        $this->getJson("/internal/audit-logs?admin_id={$this->ketua->id}")
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.module', 'finance');

        $from = now()->subDays(2)->toDateString();
        $to = now()->toDateString();
        $this->getJson("/internal/audit-logs?date_from={$from}&date_to={$to}")
            ->assertOk()
            ->assertJsonPath('total', 3);

        $this->getJson('/internal/audit-logs?search=generate')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson('/internal/audit-logs?per_page=2')
            ->assertOk()
            ->assertJsonPath('per_page', 2)
            ->assertJsonPath('total', 4)
            ->assertJsonCount(2, 'data');

        $this->getJson('/internal/audit-logs')
            ->assertOk()
            ->assertJsonPath('data.0.action', 'update');
    }

    public function test_audit_log_detail_endpoint_returns_complete_information(): void
    {
        $log = $this->log(
            $this->sekretaris,
            'update',
            'members',
            7,
            ['name' => 'Lama'],
            ['name' => 'Baru']
        );

        $this->actingAs($this->ketua);

        $this->getJson("/internal/audit-logs/{$log->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $log->id)
            ->assertJsonPath('data.action', 'update')
            ->assertJsonPath('data.module', 'members')
            ->assertJsonPath('data.target_id', 7)
            ->assertJsonPath('data.role_name', 'sekretaris')
            ->assertJsonPath('data.admin.name', 'Sekretaris M11')
            ->assertJsonPath('data.old_values.name', 'Lama')
            ->assertJsonPath('data.new_values.name', 'Baru')
            ->assertJsonStructure([
                'data' => [
                    'id', 'admin_id', 'role_name', 'action', 'module',
                    'target_id', 'old_values', 'new_values', 'created_at', 'admin',
                ],
            ]);

        $this->getJson('/internal/audit-logs/999999')->assertNotFound();
    }

    public function test_audit_log_is_append_only_without_write_endpoints_or_service_operations(): void
    {
        $log = $this->log($this->sekretaris, 'create', 'members', 1);

        $this->assertFalse(method_exists(AuditLogService::class, 'update'));
        $this->assertFalse(method_exists(AuditLogService::class, 'delete'));
        $this->assertFalse($this->sekretaris->can('update', $log));
        $this->assertFalse($this->sekretaris->can('delete', $log));
        $this->assertFalse($this->ketua->can('update', $log));
        $this->assertFalse($this->ketua->can('delete', $log));

        $this->actingAs($this->sekretaris);
        $this->putJson("/internal/audit-logs/{$log->id}", ['action' => 'delete'])->assertStatus(405);
        $this->deleteJson("/internal/audit-logs/{$log->id}")->assertStatus(405);
        $this->postJson('/internal/audit-logs', [])->assertStatus(405);

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'action' => 'create',
            'module' => 'members',
        ]);
    }

    public function test_audit_log_model_guards_block_updates_and_deletes(): void
    {
        $log = $this->log($this->sekretaris, 'create', 'members', 1);

        try {
            $log->update(['action' => 'delete']);
            $this->fail('Audit log update should be blocked.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        try {
            $log->delete();
            $this->fail('Audit log delete should be blocked.');
        } catch (LogicException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        $this->assertDatabaseHas('audit_logs', ['id' => $log->id, 'action' => 'create']);
    }

    // ---------------- M11-02 PUBLIC CONTENT ----------------

    public function test_sekretaris_can_create_draft_and_published_content_with_audit_log(): void
    {
        $this->actingAs($this->sekretaris);

        $draft = $this->postJson('/internal/public-contents', [
            'title' => 'Artikel Draft',
            'slug' => 'artikel-draft',
            'content' => 'Isi draft',
        ])->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.updated_by', $this->sekretaris->id)
            ->assertJsonPath('data.updater.name', 'Sekretaris M11');

        $published = $this->postJson('/internal/public-contents', [
            'title' => 'Artikel Publik',
            'slug' => 'artikel-publik',
            'content' => 'Isi publik',
            'status' => 'published',
        ])->assertCreated()->assertJsonPath('data.status', 'published');

        $this->assertDatabaseHas('public_contents', [
            'id' => $draft->json('data.id'),
            'slug' => 'artikel-draft',
            'status' => 'draft',
        ]);
        $this->assertDatabaseHas('public_contents', [
            'id' => $published->json('data.id'),
            'slug' => 'artikel-publik',
            'status' => 'published',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'create',
            'module' => 'public_contents',
            'target_id' => $draft->json('data.id'),
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'create',
            'module' => 'public_contents',
            'target_id' => $published->json('data.id'),
        ]);
    }

    public function test_public_content_list_detail_filters_and_pagination(): void
    {
        $this->actingAs($this->sekretaris);

        $draftId = $this->postJson('/internal/public-contents', [
            'title' => 'Draft Pertama',
            'slug' => 'draft-pertama',
            'content' => 'Isi draft pertama',
        ])->assertCreated()->json('data.id');

        $this->postJson('/internal/public-contents', [
            'title' => 'Publik Kedua',
            'slug' => 'publik-kedua',
            'content' => 'Isi publik kedua',
            'status' => 'published',
        ])->assertCreated();

        $this->getJson('/internal/public-contents')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data');

        $this->getJson('/internal/public-contents?status=draft')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.slug', 'draft-pertama');

        $this->getJson('/internal/public-contents?search=publik-kedua')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson('/internal/public-contents?per_page=1')
            ->assertOk()
            ->assertJsonPath('per_page', 1)
            ->assertJsonPath('total', 2)
            ->assertJsonCount(1, 'data');

        $this->getJson("/internal/public-contents/{$draftId}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Draft Pertama')
            ->assertJsonPath('data.updater.name', 'Sekretaris M11');
    }

    public function test_public_content_validation_rejects_duplicate_slug_and_invalid_input(): void
    {
        $this->actingAs($this->sekretaris);

        $this->postJson('/internal/public-contents', [
            'title' => 'Konten Awal',
            'slug' => 'slug-unik',
            'content' => 'Isi',
        ])->assertCreated();

        $this->postJson('/internal/public-contents', [
            'title' => 'Slug Duplikat',
            'slug' => 'slug-unik',
            'content' => 'Isi',
        ])->assertStatus(422)->assertJsonValidationErrors(['slug']);

        $this->postJson('/internal/public-contents', [
            'slug' => 'tanpa-judul',
            'content' => 'Isi',
        ])->assertStatus(422)->assertJsonValidationErrors(['title']);

        $this->postJson('/internal/public-contents', [
            'title' => 'Status Salah',
            'slug' => 'status-salah',
            'content' => 'Isi',
            'status' => 'archived',
        ])->assertStatus(422)->assertJsonValidationErrors(['status']);

        $this->assertDatabaseCount('public_contents', 1);
    }

    public function test_sekretaris_can_update_content_and_toggle_publication_status_with_audit(): void
    {
        $this->actingAs($this->sekretaris);

        $id = $this->postJson('/internal/public-contents', [
            'title' => 'Konten Awal',
            'slug' => 'konten-awal',
            'content' => 'Isi awal',
            'status' => 'published',
        ])->assertCreated()->json('data.id');

        $this->putJson("/internal/public-contents/{$id}", [
            'status' => 'draft',
        ])->assertOk()->assertJsonPath('data.status', 'draft');

        $this->putJson("/internal/public-contents/{$id}", [
            'title' => 'Konten Revisi',
            'slug' => 'konten-revisi',
            'content' => 'Isi revisi',
            'status' => 'published',
        ])->assertOk()
            ->assertJsonPath('data.title', 'Konten Revisi')
            ->assertJsonPath('data.slug', 'konten-revisi')
            ->assertJsonPath('data.status', 'published');

        $updates = AuditLog::where('module', 'public_contents')->where('action', 'update')->orderBy('id')->get();
        $this->assertCount(2, $updates);
        $this->assertSame('published', $updates[0]->old_values['status']);
        $this->assertSame('draft', $updates[0]->new_values['status']);
        $this->assertSame('draft', $updates[1]->old_values['status']);
        $this->assertSame('published', $updates[1]->new_values['status']);
        $this->assertSame('Konten Awal', $updates[1]->old_values['title']);
        $this->assertSame('Konten Revisi', $updates[1]->new_values['title']);
    }

    public function test_update_respects_unique_slug_rule_ignoring_current_record(): void
    {
        $this->actingAs($this->sekretaris);

        $first = $this->postJson('/internal/public-contents', [
            'title' => 'Pertama',
            'slug' => 'slug-pertama',
            'content' => 'Isi',
        ])->assertCreated()->json('data.id');

        $second = $this->postJson('/internal/public-contents', [
            'title' => 'Kedua',
            'slug' => 'slug-kedua',
            'content' => 'Isi',
        ])->assertCreated()->json('data.id');

        $this->putJson("/internal/public-contents/{$first}", ['slug' => 'slug-pertama'])
            ->assertOk()
            ->assertJsonPath('data.slug', 'slug-pertama');

        $this->putJson("/internal/public-contents/{$first}", ['slug' => 'slug-kedua'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['slug']);

        $this->putJson("/internal/public-contents/{$second}", ['title' => 'Kedua Revisi'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Kedua Revisi');
    }

    public function test_sekretaris_can_delete_content_with_audit_log(): void
    {
        $this->actingAs($this->sekretaris);

        $id = $this->postJson('/internal/public-contents', [
            'title' => 'Konten Hapus',
            'slug' => 'konten-hapus',
            'content' => 'Isi',
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/internal/public-contents/{$id}")->assertOk();

        $this->assertDatabaseMissing('public_contents', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'public_contents',
            'target_id' => $id,
        ]);

        $log = AuditLog::where('module', 'public_contents')->where('action', 'delete')->firstOrFail();
        $this->assertSame('konten-hapus', $log->old_values['slug']);
        $this->assertNull($log->new_values);
    }

    public function test_guest_and_ketua_public_content_access_rules(): void
    {
        $this->actingAs($this->sekretaris);
        $contentId = $this->postJson('/internal/public-contents', [
            'title' => 'Konten RBAC',
            'slug' => 'konten-rbac',
            'content' => 'Isi',
        ])->assertCreated()->json('data.id');

        auth()->logout();
        $this->getJson('/internal/public-contents')->assertUnauthorized();
        $this->getJson("/internal/public-contents/{$contentId}")->assertUnauthorized();
        $this->postJson('/internal/public-contents', [])->assertUnauthorized();
        $this->putJson("/internal/public-contents/{$contentId}", [])->assertUnauthorized();
        $this->deleteJson("/internal/public-contents/{$contentId}")->assertUnauthorized();

        $this->actingAs($this->ketua);
        $this->getJson('/internal/public-contents')->assertOk();
        $this->getJson("/internal/public-contents/{$contentId}")->assertOk();
        $this->postJson('/internal/public-contents', [])->assertForbidden();
        $this->putJson("/internal/public-contents/{$contentId}", [])->assertForbidden();
        $this->deleteJson("/internal/public-contents/{$contentId}")->assertForbidden();
    }

    // ---------------- PUBLIC API INTEGRATION ----------------

    public function test_public_api_only_exposes_published_content(): void
    {
        $this->actingAs($this->sekretaris);

        $draftId = $this->postJson('/internal/public-contents', [
            'title' => 'Draft Publik',
            'slug' => 'draft-publik',
            'content' => 'Isi draft',
        ])->assertCreated()->json('data.id');

        $publishedId = $this->postJson('/internal/public-contents', [
            'title' => 'Artikel Terbit',
            'slug' => 'artikel-terbit',
            'content' => 'Isi terbit',
            'status' => 'published',
        ])->assertCreated()->json('data.id');

        $this->getJson('/public/contents')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'artikel-terbit')
            ->assertJsonPath('data.0.title', 'Artikel Terbit');

        $this->getJson('/public/contents/artikel-terbit')
            ->assertOk()
            ->assertJsonPath('data.slug', 'artikel-terbit')
            ->assertJsonPath('data.title', 'Artikel Terbit')
            ->assertJsonPath('data.content', 'Isi terbit');

        $this->getJson('/public/contents/draft-publik')->assertNotFound();
        $this->getJson('/public/contents/slug-tidak-ada')->assertNotFound();

        $this->putJson("/internal/public-contents/{$publishedId}", ['status' => 'draft'])->assertOk();
        $this->getJson('/public/contents/artikel-terbit')->assertNotFound();
        $this->getJson('/public/contents')->assertOk()->assertJsonCount(0, 'data');

        $this->putJson("/internal/public-contents/{$draftId}", ['status' => 'published'])->assertOk();
        $this->getJson('/public/contents/draft-publik')
            ->assertOk()
            ->assertJsonPath('data.slug', 'draft-publik');
        $this->getJson('/public/contents')->assertOk()->assertJsonCount(1, 'data');
    }
}
