<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Division;
use App\Models\Role;
use App\Models\WorkProgram;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class WorkProgramFr19Test extends TestCase
{
    use RefreshDatabase;

    private Admin $sekretaris;
    private Division $division;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create([
            'name' => 'sekretaris',
            'display_name' => 'Sekretaris',
        ]);

        $this->sekretaris = Admin::create([
            'role_id' => $role->id,
            'name' => 'Sekretaris Test',
            'email' => 'sekretaris@orbit.test',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);

        $this->division = Division::create([
            'name' => 'Divisi Pendidikan',
            'description' => 'Mengelola program pendidikan',
        ]);
    }

    public function test_sekretaris_can_create_work_program_with_fr19_fields_and_division(): void
    {
        $response = $this->actingAs($this->sekretaris)
            ->postJson('/internal/work-programs', [
                'title' => 'Pelatihan Kepemimpinan',
                'description' => 'Pelatihan kaderisasi tahunan',
                'objective' => 'Meningkatkan kapasitas kepemimpinan anggota',
                'target' => 'Minimal 80% anggota aktif mengikuti pelatihan',
                'division_id' => $this->division->id,
                'period_year' => 2026,
                'start_date' => '2026-03-01',
                'end_date' => '2026-03-15',
                'status' => 'planned',
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.title', 'Pelatihan Kepemimpinan')
            ->assertJsonPath('data.objective', 'Meningkatkan kapasitas kepemimpinan anggota')
            ->assertJsonPath('data.target', 'Minimal 80% anggota aktif mengikuti pelatihan')
            ->assertJsonPath('data.division_id', $this->division->id);

        $this->assertDatabaseHas('work_programs', [
            'title' => 'Pelatihan Kepemimpinan',
            'division_id' => $this->division->id,
        ]);
    }

    public function test_create_work_program_requires_valid_division_id(): void
    {
        $response = $this->actingAs($this->sekretaris)
            ->postJson('/internal/work-programs', [
                'title' => 'Program Tanpa Divisi',
                'period_year' => 2026,
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['division_id']);
    }

    public function test_sekretaris_can_update_and_view_work_program_with_division(): void
    {
        $program = WorkProgram::create([
            'title' => 'Program Awal',
            'description' => 'Deskripsi awal',
            'objective' => 'Tujuan awal',
            'target' => 'Target awal',
            'division_id' => $this->division->id,
            'period_year' => 2026,
            'status' => 'planned',
            'created_by' => $this->sekretaris->id,
        ]);

        $otherDivision = Division::create([
            'name' => 'Divisi Humas',
            'description' => 'Hubungan masyarakat',
        ]);

        $updateResponse = $this->actingAs($this->sekretaris)
            ->putJson("/internal/work-programs/{$program->id}", [
                'objective' => 'Tujuan diperbarui',
                'target' => 'Target diperbarui',
                'division_id' => $otherDivision->id,
            ]);

        $updateResponse->assertOk()
            ->assertJsonPath('data.objective', 'Tujuan diperbarui')
            ->assertJsonPath('data.target', 'Target diperbarui')
            ->assertJsonPath('data.division_id', $otherDivision->id);

        $showResponse = $this->actingAs($this->sekretaris)
            ->getJson("/internal/work-programs/{$program->id}");

        $showResponse->assertOk()
            ->assertJsonPath('data.division.id', $otherDivision->id)
            ->assertJsonPath('data.division.name', 'Divisi Humas');
    }

    public function test_legacy_work_program_with_null_division_remains_readable_without_inventing_division(): void
    {
        $divisionCountBefore = Division::count();

        $legacyId = DB::table('work_programs')->insertGetId([
            'title' => 'Program Legacy Tanpa Divisi',
            'description' => 'Data lama sebelum divisi wajib',
            'period_year' => 2025,
            'status' => 'planned',
            'auto_progress' => 0,
            'final_progress' => 0,
            'division_id' => null,
            'created_by' => $this->sekretaris->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->sekretaris);

        $this->getJson("/internal/work-programs/{$legacyId}")
            ->assertOk()
            ->assertJsonPath('data.id', $legacyId)
            ->assertJsonPath('data.title', 'Program Legacy Tanpa Divisi')
            ->assertJsonPath('data.division_id', null)
            ->assertJsonPath('data.division', null);

        $list = $this->getJson('/internal/work-programs')->assertOk();
        $this->assertTrue(collect($list->json('data'))->contains(
            fn (array $program) => $program['id'] === $legacyId && $program['division_id'] === null
        ));

        // Editing other fields keeps legacy program readable; no division is fabricated.
        $this->putJson("/internal/work-programs/{$legacyId}", [
            'objective' => 'Objektif dilengkapi manual',
        ])->assertOk()
            ->assertJsonPath('data.division_id', null)
            ->assertJsonPath('data.division', null)
            ->assertJsonPath('data.objective', 'Objektif dilengkapi manual');

        $this->assertSame($divisionCountBefore, Division::count());
        $this->assertDatabaseHas('work_programs', [
            'id' => $legacyId,
            'division_id' => null,
            'objective' => 'Objektif dilengkapi manual',
        ]);

        // Manual completion assigns an existing division when the admin is ready.
        $this->putJson("/internal/work-programs/{$legacyId}", [
            'division_id' => $this->division->id,
        ])->assertOk()
            ->assertJsonPath('data.division_id', $this->division->id);

        $this->getJson("/internal/work-programs/{$legacyId}")
            ->assertOk()
            ->assertJsonPath('data.division_id', $this->division->id)
            ->assertJsonPath('data.division.id', $this->division->id);
    }

    public function test_division_used_by_work_program_cannot_be_deleted_but_unused_division_can(): void
    {
        $this->actingAs($this->sekretaris);

        $usedDivision = Division::create(['name' => 'Divisi Dipakai Program']);
        $programId = $this->postJson('/internal/work-programs', [
            'title' => 'Program Penahan Divisi',
            'division_id' => $usedDivision->id,
            'period_year' => 2026,
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/internal/divisions/{$usedDivision->id}")
            ->assertStatus(422)
            ->assertJsonPath('message', 'Divisi tidak dapat dihapus karena masih digunakan oleh program kerja.');

        $this->assertDatabaseHas('divisions', ['id' => $usedDivision->id]);
        $this->assertDatabaseHas('work_programs', ['id' => $programId, 'division_id' => $usedDivision->id]);

        $unusedDivision = Division::create(['name' => 'Divisi Tidak Dipakai']);
        $this->deleteJson("/internal/divisions/{$unusedDivision->id}")->assertOk();

        $this->assertDatabaseMissing('divisions', ['id' => $unusedDivision->id]);
    }
}
