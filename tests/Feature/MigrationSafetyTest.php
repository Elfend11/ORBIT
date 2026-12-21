<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\LpjDocument;
use App\Models\LpjDocumentVersion;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

class MigrationSafetyTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Migrasi',
            'email' => 'sekretaris-migrasi@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->activity = Activity::create([
            'title' => 'Kegiatan Migrasi',
            'status' => 'completed',
        ]);
    }

    private function migration(string $file): object
    {
        return require database_path('migrations/' . $file);
    }

    private function createLpj(array $overrides = []): LpjDocument
    {
        return LpjDocument::create(array_merge([
            'activity_id' => $this->activity->id,
            'original_filename' => 'lpj.pdf',
            'file_path' => 'lpj/2026/12/lpj.pdf',
            'file_type' => 'pdf',
            'file_size' => 100,
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->admin->id,
        ], $overrides));
    }

    public function test_h01_rollback_rejects_reviewed_lpj_before_destructive_changes(): void
    {
        $document = $this->createLpj(['verification_status' => 'reviewed']);

        $migration = $this->migration('2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php');

        try {
            $migration->down();
            $this->fail('Rollback must be rejected while reviewed LPJ rows exist.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('reviewed', $exception->getMessage());
            $this->assertStringContainsString('dibatalkan', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('lpj_documents', 'parent_document_id'));
        $this->assertTrue(Schema::hasColumn('lpj_documents', 'reviewed_at'));
        $this->assertTrue(Schema::hasColumn('lpj_documents', 'reviewed_by'));
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $document->id,
            'verification_status' => 'reviewed',
        ]);
    }

    public function test_h01_rollback_rejects_reviewed_metadata_preserved_on_verified_lpj(): void
    {
        $document = $this->createLpj([
            'verification_status' => 'verified',
            'reviewed_at' => now(),
            'reviewed_by' => $this->admin->id,
        ]);

        $migration = $this->migration('2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php');

        try {
            $migration->down();
            $this->fail('Rollback must be rejected while reviewed metadata exists.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('reviewed', $exception->getMessage());
            $this->assertStringContainsString('dibatalkan', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('lpj_documents', 'reviewed_at'));
        $this->assertTrue(Schema::hasColumn('lpj_documents', 'reviewed_by'));
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $document->id,
            'verification_status' => 'verified',
            'reviewed_by' => $this->admin->id,
        ]);
    }

    public function test_h01_rollback_rejects_revision_chain_rows_before_destructive_changes(): void
    {
        $parent = $this->createLpj(['verification_status' => 'verified']);
        $this->createLpj([
            'parent_document_id' => $parent->id,
            'revision_number' => 2,
            'verification_status' => 'uploaded',
        ]);

        $migration = $this->migration('2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php');

        try {
            $migration->down();
            $this->fail('Rollback must be rejected while revision rows exist.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('revisi', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('lpj_documents', 'parent_document_id'));
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $parent->id,
            'verification_status' => 'verified',
        ]);
        $this->assertDatabaseCount('lpj_documents', 2);
    }

    public function test_h01_rollback_succeeds_without_reviewed_or_revision_rows_and_up_restores_schema(): void
    {
        $triggers = $this->migration('2026_12_19_000007_add_lpj_immutability_triggers.php');
        $migration = $this->migration('2026_12_19_000002_enhance_lpj_state_machine_and_revisions.php');

        $triggers->down();
        $migration->down();

        $this->assertFalse(Schema::hasColumn('lpj_documents', 'parent_document_id'));
        $this->assertFalse(Schema::hasColumn('lpj_documents', 'revision_number'));
        $this->assertFalse(Schema::hasColumn('lpj_documents', 'reviewed_at'));
        $this->assertFalse(Schema::hasColumn('lpj_documents', 'rejected_at'));

        $migration->up();

        $this->assertTrue(Schema::hasColumn('lpj_documents', 'parent_document_id'));
        $this->assertTrue(Schema::hasColumn('lpj_documents', 'revision_number'));
        $this->assertTrue(Schema::hasColumn('lpj_documents', 'reviewed_at'));
        $this->assertTrue(Schema::hasColumn('lpj_documents', 'rejected_at'));

        $indexNames = collect(Schema::getIndexes('lpj_documents'))->pluck('name');
        $this->assertTrue($indexNames->contains('lpj_documents_parent_revision_unique'));
    }

    public function test_m06_lpj_version_backfill_is_idempotent_and_resumes_after_ddl_only_failure(): void
    {
        $document = $this->createLpj([
            'original_filename' => 'legacy-lpj.pdf',
            'file_path' => 'lpj/2026/12/legacy-lpj.pdf',
            'file_size' => 321,
        ]);

        $this->assertDatabaseCount('lpj_document_versions', 0);

        $migration = $this->migration('2026_12_19_000003_create_lpj_document_versions_table.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('lpj_document_versions', 1);
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $document->id,
            'revision_number' => 1,
            'original_filename' => 'legacy-lpj.pdf',
            'file_path' => 'lpj/2026/12/legacy-lpj.pdf',
            'file_type' => 'pdf',
            'file_size' => 321,
            'uploaded_by' => $this->admin->id,
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Validasi backfill lpj_document_versions gagal');
        DB::table('lpj_document_versions')->insert([
            'lpj_document_id' => $document->id,
            'revision_number' => 2,
            'original_filename' => 'extra.pdf',
            'file_path' => 'lpj/2026/12/extra.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
            'uploaded_by' => $this->admin->id,
            'created_at' => now(),
        ]);
        $migration->up();
    }

    public function test_m06_lpj_version_rollback_rejects_existing_history_and_drops_empty_table(): void
    {
        $migration = $this->migration('2026_12_19_000003_create_lpj_document_versions_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasTable('lpj_document_versions'));

        $migration->up();
        $this->assertTrue(Schema::hasTable('lpj_document_versions'));

        $document = $this->createLpj();
        $migration->up();
        $this->assertDatabaseCount('lpj_document_versions', 1);

        try {
            $migration->down();
            $this->fail('Rollback must be rejected while version history exists.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('riwayat versi', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasTable('lpj_document_versions'));
        $this->assertDatabaseHas('lpj_document_versions', [
            'lpj_document_id' => $document->id,
            'revision_number' => 1,
        ]);
    }

    public function test_m06_organization_profile_backfill_is_idempotent_and_resumable(): void
    {
        $migration = $this->migration('2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php');

        $migration->down();
        $this->assertFalse(Schema::hasColumn('organization_profiles', 'draft_payload'));
        $this->assertFalse(Schema::hasColumn('organization_profiles', 'is_published'));
        $this->assertFalse(Schema::hasColumn('organization_profiles', 'published_by'));

        $timestamp = '2026-01-02 03:04:05';
        $profileId = DB::table('organization_profiles')->insertGetId([
            'name' => 'ORBIT Legacy',
            'description' => 'Profil lama',
            'updated_by' => $this->admin->id,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ]);

        // Simulate a partial DDL failure where one column exists before rerunning.
        Schema::table('organization_profiles', function ($table) {
            $table->json('draft_payload')->nullable();
        });

        $migration->up();
        $migration->up();

        $this->assertDatabaseCount('organization_profiles', 1);
        $this->assertDatabaseHas('organization_profiles', [
            'id' => $profileId,
            'name' => 'ORBIT Legacy',
            'is_published' => 1,
            'published_by' => $this->admin->id,
        ]);
        $this->assertNotNull(DB::table('organization_profiles')->where('id', $profileId)->value('published_at'));
    }

    public function test_m06_organization_profile_rollback_rejects_unpublished_draft(): void
    {
        DB::table('organization_profiles')->insert([
            'name' => 'ORBIT Draft',
            'draft_payload' => json_encode(['name' => 'Draft Baru']),
            'is_published' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = $this->migration('2026_12_19_000004_add_draft_and_publish_to_organization_profiles_table.php');

        try {
            $migration->down();
            $this->fail('Rollback must be rejected while unpublished drafts exist.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('draft', $exception->getMessage());
        }

        $this->assertTrue(Schema::hasColumn('organization_profiles', 'draft_payload'));
        $this->assertTrue(Schema::hasColumn('organization_profiles', 'published_by'));
        $this->assertDatabaseHas('organization_profiles', ['name' => 'ORBIT Draft']);
    }

    public function test_m05_lpj_trigger_migration_recovers_from_partial_state_and_is_idempotent(): void
    {
        $migration = $this->migration('2026_12_19_000007_add_lpj_immutability_triggers.php');

        // Simulate a partial state where one stale trigger exists and the others are missing.
        DB::unprepared('DROP TRIGGER IF EXISTS lpj_documents_prevent_verified_update');
        DB::unprepared(
            'CREATE TRIGGER lpj_documents_prevent_verified_update BEFORE UPDATE ON lpj_documents BEGIN '
            . "SELECT RAISE(ABORT, 'stale partial trigger'); END"
        );

        $verified = $this->createLpj(['verification_status' => 'verified']);
        $draft = $this->createLpj(['original_filename' => 'draft.pdf']);

        $migration->up();
        $migration->up();

        $expectedTriggers = [
            'lpj_document_versions_prevent_delete',
            'lpj_document_versions_prevent_update',
            'lpj_documents_prevent_verified_delete',
            'lpj_documents_prevent_verified_update',
        ];

        $this->assertSame(
            $expectedTriggers,
            DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->whereIn('name', $expectedTriggers)
                ->orderBy('name')
                ->pluck('name')
                ->all()
        );

        try {
            DB::table('lpj_documents')->where('id', $verified->id)->update(['original_filename' => 'ubah.pdf']);
            $this->fail('Rerun trigger migration must keep verified-document immutability active.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
            $this->assertStringNotContainsString('stale partial trigger', $exception->getMessage());
        }

        DB::table('lpj_documents')->where('id', $draft->id)->update(['original_filename' => 'draft-ubah.pdf']);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $draft->id,
            'original_filename' => 'draft-ubah.pdf',
        ]);

        $migration->down();
        $this->assertSame(
            0,
            DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->whereIn('name', $expectedTriggers)
                ->count()
        );

        $migration->up();
        $this->assertSame(
            4,
            DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->whereIn('name', $expectedTriggers)
                ->count()
        );
    }

    public function test_m05_audit_trigger_migration_recovers_from_partial_state_and_is_idempotent(): void
    {
        $migration = $this->migration('2026_12_19_000006_add_audit_log_append_only_triggers.php');

        DB::unprepared('DROP TRIGGER IF EXISTS audit_logs_prevent_update');

        $logId = DB::table('audit_logs')->insertGetId([
            'admin_id' => $this->admin->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'target_id' => 1,
            'created_at' => now(),
        ]);

        $migration->up();
        $migration->up();

        $this->assertSame(
            ['audit_logs_prevent_delete', 'audit_logs_prevent_update'],
            collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'audit_logs_prevent_%' ORDER BY name"))
                ->pluck('name')
                ->all()
        );

        try {
            DB::table('audit_logs')->where('id', $logId)->update(['action' => 'tampered']);
            $this->fail('Rerun trigger migration must keep the update trigger active.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $insertedId = DB::table('audit_logs')->insertGetId([
            'admin_id' => $this->admin->id,
            'role_name' => 'sekretaris',
            'action' => 'inserted',
            'module' => 'members',
            'target_id' => 2,
            'created_at' => now(),
        ]);
        $this->assertGreaterThan(0, $insertedId);

        $migration->down();
        $this->assertSame(
            0,
            DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->where('name', 'like', 'audit_logs_prevent_%')
                ->count()
        );

        $migration->up();
        $this->assertSame(
            2,
            DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->where('name', 'like', 'audit_logs_prevent_%')
                ->count()
        );
    }

    public function test_m04_lpj_triggers_protect_verified_documents_and_versions_but_allow_revisions(): void
    {
        $verified = $this->createLpj(['verification_status' => 'verified']);
        $version = LpjDocumentVersion::create([
            'lpj_document_id' => $verified->id,
            'revision_number' => 1,
            'original_filename' => 'lpj.pdf',
            'file_path' => 'lpj/2026/12/lpj.pdf',
            'file_type' => 'pdf',
            'file_size' => 100,
            'uploaded_by' => $this->admin->id,
            'created_at' => now(),
        ]);

        try {
            DB::table('lpj_documents')->where('id', $verified->id)->update(['original_filename' => 'ubah.pdf']);
            $this->fail('Database trigger must reject verified LPJ document updates.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            DB::table('lpj_documents')->where('id', $verified->id)->delete();
            $this->fail('Database trigger must reject verified LPJ document deletes.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('cannot be deleted', $exception->getMessage());
        }

        try {
            DB::table('lpj_document_versions')->where('id', $version->id)->update(['original_filename' => 'ubah.pdf']);
            $this->fail('Database trigger must reject LPJ version updates.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        try {
            DB::table('lpj_document_versions')->where('id', $version->id)->delete();
            $this->fail('Database trigger must reject LPJ version deletes.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('immutable', $exception->getMessage());
        }

        $revision = $this->createLpj([
            'parent_document_id' => $verified->id,
            'revision_number' => 2,
            'verification_status' => 'uploaded',
        ]);
        LpjDocumentVersion::create([
            'lpj_document_id' => $revision->id,
            'revision_number' => 2,
            'original_filename' => 'lpj-revisi.pdf',
            'file_path' => 'lpj/2026/12/lpj-revisi.pdf',
            'file_type' => 'pdf',
            'file_size' => 120,
            'uploaded_by' => $this->admin->id,
            'revision_reason' => 'Revisi pasca-verifikasi',
            'created_at' => now(),
        ]);

        $this->assertDatabaseHas('lpj_documents', [
            'id' => $revision->id,
            'parent_document_id' => $verified->id,
            'revision_number' => 2,
        ]);
        $this->assertDatabaseCount('lpj_document_versions', 2);

        DB::table('lpj_documents')->where('id', $revision->id)->update(['original_filename' => 'revisi-ubah.pdf']);
        $this->assertDatabaseHas('lpj_documents', [
            'id' => $revision->id,
            'original_filename' => 'revisi-ubah.pdf',
        ]);

        try {
            DB::table('lpj_documents')->insert([
                'activity_id' => $this->activity->id,
                'parent_document_id' => $verified->id,
                'revision_number' => 2,
                'original_filename' => 'duplikat.pdf',
                'file_path' => 'lpj/2026/12/duplikat.pdf',
                'file_type' => 'pdf',
                'file_size' => 10,
                'verification_status' => 'uploaded',
                'uploaded_by' => $this->admin->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('Duplicate parent_document_id + revision_number must be rejected.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('UNIQUE constraint failed', $exception->getMessage());
        }
    }
}
