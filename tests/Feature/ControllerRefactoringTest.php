<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Division;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\LpjDocument;
use App\Models\Member;
use App\Models\Position;
use App\Models\Role;
use App\Models\Task;
use App\Models\WorkProgram;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ControllerRefactoringTest extends TestCase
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
            'name' => 'Ketua Refactor',
            'email' => 'ketua-refactor@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris Refactor',
            'email' => 'sekretaris-refactor@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
    }

    public function test_filter_form_requests_validate_and_filter_without_changing_contracts(): void
    {
        $this->actingAs($this->sekretaris);

        $this->getJson('/internal/admins?role=invalid')->assertStatus(422)->assertJsonValidationErrors(['role']);
        $this->getJson('/internal/admins?is_active=maybe')->assertStatus(422)->assertJsonValidationErrors(['is_active']);
        $this->getJson('/internal/public-contents?status=archived')->assertStatus(422)->assertJsonValidationErrors(['status']);
        $this->getJson('/internal/public-contents?per_page=101')->assertStatus(422)->assertJsonValidationErrors(['per_page']);
        $this->getJson('/internal/members?per_page=51')->assertStatus(422)->assertJsonValidationErrors(['per_page']);
        $this->getJson('/internal/activities?per_page=abc')->assertOk();

        $this->postJson('/internal/public-contents', [
            'title' => 'Konten Filter',
            'slug' => 'konten-filter',
            'content' => 'Isi konten',
            'status' => 'published',
        ])->assertCreated();

        $this->postJson('/internal/public-contents', [
            'title' => 'Konten Draft',
            'slug' => 'konten-draft',
            'content' => 'Isi draft',
            'status' => 'draft',
        ])->assertCreated();

        $this->getJson('/internal/public-contents?status=published')
            ->assertOk()
            ->assertJsonPath('total', 1);

        $this->getJson('/internal/admins?role=ketua&is_active=1')
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_public_website_filters_validate_and_paginate(): void
    {
        $this->getJson('/public/contents?per_page=51')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);
        $this->getJson('/public/activities?per_page=0')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['per_page']);
        $this->getJson('/public/members?division_id=invalid')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['division_id']);
    }

    public function test_division_delete_respects_dependencies_and_preserves_messages(): void
    {
        $this->actingAs($this->sekretaris);

        $withMember = Division::create(['name' => 'Divisi Anggota']);
        Member::create([
            'nim' => 'DIV-001',
            'full_name' => 'Anggota Divisi',
            'generation' => 2026,
            'status' => 'active',
            'division_id' => $withMember->id,
        ]);

        $this->deleteJson("/internal/divisions/{$withMember->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Divisi tidak dapat dihapus karena masih memiliki anggota.');

        $withProgram = Division::create(['name' => 'Divisi Program']);
        WorkProgram::create([
            'title' => 'Program Divisi',
            'division_id' => $withProgram->id,
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);

        $this->deleteJson("/internal/divisions/{$withProgram->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Divisi tidak dapat dihapus karena masih digunakan oleh program kerja.');

        $this->assertDatabaseHas('divisions', ['id' => $withMember->id]);
        $this->assertDatabaseHas('divisions', ['id' => $withProgram->id]);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_update_form_requests_ignore_current_record_for_unique_validation(): void
    {
        $this->actingAs($this->sekretaris);

        $first = Division::create(['name' => 'Divisi Unik']);
        $second = Division::create(['name' => 'Divisi Lain']);

        $this->putJson("/internal/divisions/{$first->id}", ['name' => 'Divisi Unik'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Divisi Unik');

        $this->putJson("/internal/divisions/{$first->id}", ['name' => 'Divisi Lain'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name']);

        $this->putJson("/internal/divisions/{$first->id}", ['name' => 'Divisi Unik Revisi'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Divisi Unik Revisi');
        $this->assertDatabaseHas('divisions', ['id' => $second->id, 'name' => 'Divisi Lain']);
    }

    public function test_position_member_and_activity_delete_dependencies_are_enforced_via_services(): void
    {
        $this->actingAs($this->sekretaris);

        $position = Position::create(['name' => 'Jabatan Terpakai', 'level' => 1]);
        $member = Member::create([
            'nim' => 'POS-001',
            'full_name' => 'Anggota Jabatan',
            'generation' => 2026,
            'status' => 'active',
            'position_id' => $position->id,
        ]);

        $this->deleteJson("/internal/positions/{$position->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Jabatan tidak dapat dihapus karena masih digunakan anggota.');

        $program = WorkProgram::create([
            'title' => 'Program Penugasan',
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
        $task = Task::create([
            'work_program_id' => $program->id,
            'title' => 'Tugas Anggota',
            'status' => 'Belum Dikerjakan',
        ]);
        $task->members()->attach($member->id);

        $this->deleteJson("/internal/members/{$member->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Anggota tidak dapat dihapus karena masih memiliki penugasan atau kegiatan.');

        $activity = Activity::create([
            'title' => 'Kegiatan dengan LPJ',
            'status' => 'completed',
        ]);
        LpjDocument::create([
            'activity_id' => $activity->id,
            'original_filename' => 'lpj.pdf',
            'file_path' => 'lpj/2026/12/lpj.pdf',
            'file_type' => 'pdf',
            'file_size' => 10,
            'verification_status' => 'uploaded',
            'uploaded_by' => $this->sekretaris->id,
        ]);

        $this->deleteJson("/internal/activities/{$activity->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kegiatan tidak dapat dihapus karena memiliki dokumen LPJ, transaksi keuangan, atau evaluasi.');
        $this->assertDatabaseHas('activities', ['id' => $activity->id]);

        $activityWithFinance = Activity::create([
            'title' => 'Kegiatan dengan Transaksi',
            'status' => 'completed',
        ]);
        $category = FinancialCategory::create(['name' => 'Kategori Refactor', 'type' => 'income']);
        FinancialTransaction::create([
            'category_id' => $category->id,
            'activity_id' => $activityWithFinance->id,
            'type' => 'income',
            'amount' => 1000,
            'transaction_date' => '2026-12-20',
            'description' => 'Transaksi kegiatan',
            'created_by' => $this->sekretaris->id,
        ]);

        $this->deleteJson("/internal/activities/{$activityWithFinance->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Kegiatan tidak dapat dihapus karena memiliki dokumen LPJ, transaksi keuangan, atau evaluasi.');

        $programWithActivity = WorkProgram::create([
            'title' => 'Program dengan Kegiatan',
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
        Activity::create([
            'work_program_id' => $programWithActivity->id,
            'title' => 'Kegiatan Program',
            'status' => 'planned',
        ]);

        $this->deleteJson("/internal/work-programs/{$programWithActivity->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Program kerja tidak dapat dihapus karena masih memiliki tugas, penyesuaian progres, kegiatan, atau evaluasi.');

        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertDatabaseHas('positions', ['id' => $position->id]);
        $this->assertDatabaseHas('members', ['id' => $member->id]);
        $this->assertDatabaseHas('work_programs', ['id' => $programWithActivity->id]);
    }

    public function test_ketua_still_cannot_write_through_refactored_controllers(): void
    {
        $this->actingAs($this->ketua);

        $division = Division::create(['name' => 'Divisi Read Only']);
        $position = Position::create(['name' => 'Jabatan Read Only', 'level' => 1]);
        $member = Member::create([
            'nim' => 'RO-001',
            'full_name' => 'Anggota Read Only',
            'generation' => 2026,
            'status' => 'active',
        ]);
        $program = WorkProgram::create([
            'title' => 'Program Read Only',
            'period_year' => 2026,
            'created_by' => $this->sekretaris->id,
        ]);
        $activity = Activity::create(['title' => 'Kegiatan Read Only', 'status' => 'planned']);

        $this->postJson('/internal/divisions', ['name' => 'Ditolak'])->assertForbidden();
        $this->putJson("/internal/divisions/{$division->id}", ['name' => 'Ditolak'])->assertForbidden();
        $this->deleteJson("/internal/divisions/{$division->id}")->assertForbidden();
        $this->postJson('/internal/positions', ['name' => 'Ditolak'])->assertForbidden();
        $this->putJson("/internal/positions/{$position->id}", ['name' => 'Ditolak'])->assertForbidden();
        $this->deleteJson("/internal/positions/{$position->id}")->assertForbidden();
        $this->postJson('/internal/members', [])->assertForbidden();
        $this->putJson("/internal/members/{$member->id}", ['full_name' => 'Ditolak'])->assertForbidden();
        $this->deleteJson("/internal/members/{$member->id}")->assertForbidden();
        $this->postJson('/internal/work-programs', [])->assertForbidden();
        $this->putJson("/internal/work-programs/{$program->id}", ['title' => 'Ditolak'])->assertForbidden();
        $this->deleteJson("/internal/work-programs/{$program->id}")->assertForbidden();
        $this->postJson("/internal/work-programs/{$program->id}/adjust-progress", [
            'adjusted_progress_value' => 50,
            'reason' => 'Ditolak ketua',
        ])->assertForbidden();
        $this->postJson('/internal/activities', [])->assertForbidden();
        $this->putJson("/internal/activities/{$activity->id}", ['title' => 'Ditolak'])->assertForbidden();
        $this->deleteJson("/internal/activities/{$activity->id}")->assertForbidden();
    }
}
