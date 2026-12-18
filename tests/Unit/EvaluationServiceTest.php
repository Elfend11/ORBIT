<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Models\Admin;
use App\Models\Role;
use App\Models\WorkProgram;
use App\Services\EvaluationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class EvaluationServiceTest extends TestCase
{
    use RefreshDatabase;

    private EvaluationService $service;
    private Admin $admin;
    private WorkProgram $workProgram;
    private Activity $activity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->service = $this->app->make(EvaluationService::class);
        $this->admin = Admin::create([
            'role_id' => Role::where('name', 'sekretaris')->firstOrFail()->id,
            'name' => 'Sekretaris',
            'email' => 'evaluation.unit@orbit.local',
            'password' => Hash::make('password123'),
            'is_active' => true,
        ]);
        $this->workProgram = WorkProgram::create([
            'title' => 'Program Evaluasi',
            'period_year' => 2026,
            'created_by' => $this->admin->id,
        ]);
        $this->activity = Activity::create([
            'work_program_id' => $this->workProgram->id,
            'title' => 'Kegiatan Evaluasi',
            'status' => 'completed',
        ]);
    }

    public function test_evaluation_requires_work_program_or_activity(): void
    {
        $this->expectException(RuntimeException::class);

        $this->service->create(['results' => 'Tanpa target'], $this->admin);
    }

    public function test_create_update_and_delete_record_consistent_audit_values(): void
    {
        $evaluation = $this->service->create([
            'work_program_id' => $this->workProgram->id,
            'results' => 'Hasil awal',
        ], $this->admin);

        $this->assertSame($this->admin->id, $evaluation->created_by);

        $updated = $this->service->update($evaluation, ['results' => 'Hasil revisi'], $this->admin);
        $this->assertSame('Hasil revisi', $updated->results);

        $audit = \App\Models\AuditLog::where('module', 'evaluations')->orderBy('id')->get();
        $this->assertCount(2, $audit);
        $this->assertSame('Hasil awal', $audit[1]->old_values['results']);
        $this->assertSame('Hasil revisi', $audit[1]->new_values['results']);

        $this->service->delete($updated, $this->admin);
        $this->assertDatabaseMissing('evaluations', ['id' => $evaluation->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'delete',
            'module' => 'evaluations',
            'target_id' => $evaluation->id,
        ]);
    }

    public function test_list_filters_and_pagination(): void
    {
        foreach (['Evaluasi satu', 'Evaluasi dua', 'Evaluasi tiga'] as $index => $results) {
            $this->service->create([
                'activity_id' => $this->activity->id,
                'results' => $results,
            ], $this->admin);
        }

        $this->assertSame(3, $this->service->list()->total());
        $this->assertSame(1, $this->service->list(['search' => 'dua'])->total());
        $this->assertSame(3, $this->service->list(['activity_id' => $this->activity->id])->total());
        $this->assertSame(0, $this->service->list(['work_program_id' => $this->workProgram->id])->total());

        $paged = $this->service->list(['per_page' => 2]);
        $this->assertSame(3, $paged->total());
        $this->assertCount(2, $paged->items());
    }
}
