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

    public function test_all_26_orbit_tables_exist_with_version_history_constraints(): void
    {
        $tables = [
            'roles', 'admins', 'organization_profiles', 'divisions', 'positions',
            'members', 'member_publications', 'work_programs', 'tasks', 'task_members',
            'progress_adjustments', 'activities', 'activity_schedules', 'activity_responsibles',
            'lpj_documents', 'lpj_document_versions', 'lpj_extractions', 'lpj_committee_members', 'lpj_financial_items',
            'financial_categories', 'financial_transactions', 'financial_attachments',
            'evaluations', 'reports', 'public_contents', 'audit_logs',
        ];

        foreach ($tables as $table) {
            $this->assertTrue(Schema::hasTable($table), "Table {$table} does not exist.");
        }

        $columns = collect(Schema::getColumns('lpj_document_versions'))->keyBy('name');
        foreach ([
            'id', 'lpj_document_id', 'revision_number', 'original_filename', 'file_path',
            'file_type', 'file_size', 'uploaded_by', 'revision_reason', 'created_at',
        ] as $column) {
            $this->assertTrue($columns->has($column), "Column lpj_document_versions.{$column} does not exist.");
        }
        $this->assertTrue($columns['id']['auto_increment']);
        $this->assertFalse($columns['lpj_document_id']['nullable']);
        $this->assertFalse($columns['uploaded_by']['nullable']);
        $this->assertTrue($columns['revision_reason']['nullable']);

        $indexes = collect(Schema::getIndexes('lpj_document_versions'));
        $unique = $indexes->firstWhere('name', 'lpj_doc_versions_doc_rev_unique');
        $this->assertNotNull($unique);
        $this->assertTrue($unique['unique']);
        $this->assertSame(['lpj_document_id', 'revision_number'], $unique['columns']);

        $foreignKeys = collect(Schema::getForeignKeys('lpj_document_versions'));
        $documentFk = $foreignKeys->first(fn (array $fk) => $fk['columns'] === ['lpj_document_id']);
        $this->assertNotNull($documentFk);
        $this->assertSame('lpj_documents', $documentFk['foreign_table']);
        $this->assertSame(['id'], $documentFk['foreign_columns']);
        $this->assertSame('restrict', $documentFk['on_delete']);

        $uploaderFk = $foreignKeys->first(fn (array $fk) => $fk['columns'] === ['uploaded_by']);
        $this->assertNotNull($uploaderFk);
        $this->assertSame('admins', $uploaderFk['foreign_table']);
        $this->assertSame(['id'], $uploaderFk['foreign_columns']);
        $this->assertSame('restrict', $uploaderFk['on_delete']);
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
