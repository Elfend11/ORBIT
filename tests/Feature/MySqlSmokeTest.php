<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\AuditLog;
use App\Models\Report;
use App\Models\Role;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class MySqlSmokeTest extends TestCase
{
    private bool $transactionStarted = false;

    private ?string $privateStorageRoot = null;

    private ?string $originalStorageRoot = null;

    private string $uniqueSuffix;

    private string $adminEmail;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('ORBIT_MYSQL_SMOKE') !== '1') {
            $this->markTestSkipped('Set explicit opt-in variables to run the MySQL smoke test.');
        }

        $this->assertSame('mysql', config('database.default'), 'The smoke test requires the mysql connection.');
        $allowedDatabase = getenv('ORBIT_MYSQL_SMOKE_DATABASE');
        $allowedPort = getenv('ORBIT_MYSQL_SMOKE_PORT');
        $allowedHost = getenv('ORBIT_MYSQL_SMOKE_HOST') ?: '127.0.0.1';

        $this->assertNotFalse($allowedDatabase, 'ORBIT_MYSQL_SMOKE_DATABASE must be set explicitly.');
        $this->assertNotFalse($allowedPort, 'ORBIT_MYSQL_SMOKE_PORT must be set explicitly.');
        $this->assertSame($allowedHost, config('database.connections.mysql.host'));
        $this->assertSame((int) $allowedPort, (int) config('database.connections.mysql.port'));
        $this->assertSame($allowedDatabase, config('database.connections.mysql.database'));
        $this->assertNotSame('orbit_mariadb_test', $allowedDatabase);
        $this->assertNotSame(3307, (int) $allowedPort);

        $connection = DB::selectOne('SELECT DATABASE() AS database_name, VERSION() AS server_version');
        $this->assertSame($allowedDatabase, $connection->database_name, 'Connected schema must match the explicit smoke-test target.');

        $nonInnoDbTables = DB::select(
            "SELECT TABLE_NAME FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
            AND COALESCE(ENGINE, '') <> 'InnoDB'"
        );
        $this->assertSame([], $nonInnoDbTables, 'All tables must use InnoDB before transactional smoke testing.');

        $expectedMigrations = collect(File::files(database_path('migrations')))
            ->map(fn ($file) => $file->getFilenameWithoutExtension())
            ->all();
        $appliedMigrations = DB::table('migrations')->pluck('migration')->all();
        $this->assertSame([], array_values(array_diff($expectedMigrations, $appliedMigrations)), 'Pending migrations must be reviewed before smoke testing.');

        $this->assertFalse((bool) config('filesystems.disks.local.serve'));
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.local.root'));

        $this->uniqueSuffix = Str::lower(Str::random(16));
        $this->adminEmail = 'm12-smoke-' . $this->uniqueSuffix . '@example.test';

        DB::beginTransaction();
        $this->transactionStarted = true;

        $this->originalStorageRoot = config('filesystems.disks.local.root');
        $this->privateStorageRoot = storage_path('framework/testing/disks/m12-mysql-smoke-' . $this->uniqueSuffix);
        config(['filesystems.disks.local.root' => $this->privateStorageRoot]);
        Storage::forgetDisk('local');
    }

    protected function tearDown(): void
    {
        try {
            if ($this->transactionStarted && DB::transactionLevel() > 0) {
                DB::rollBack();
                $this->assertDatabaseMissing('admins', ['email' => $this->adminEmail]);
            }

            if ($this->privateStorageRoot && File::isDirectory($this->privateStorageRoot)) {
                File::deleteDirectory($this->privateStorageRoot);
            }

            if ($this->originalStorageRoot !== null) {
                config(['filesystems.disks.local.root' => $this->originalStorageRoot]);
                Storage::forgetDisk('local');
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_mysql_smoke_covers_core_flows_and_rolls_back_test_data(): void
    {
        $secretaryRole = Role::where('name', 'sekretaris')->firstOrFail();
        $password = 'M12-' . Str::random(24);
        $admin = Admin::create([
            'role_id' => $secretaryRole->id,
            'name' => 'M12 Smoke Sekretaris',
            'email' => $this->adminEmail,
            'password' => Hash::make($password),
            'is_active' => true,
        ]);

        $this->postJson('/auth/login', ['email' => $this->adminEmail, 'password' => $password])
            ->assertOk()
            ->assertJsonPath('admin.role', 'sekretaris');

        $this->getJson('/internal/me')->assertOk()->assertJsonPath('admin.id', $admin->id);
        $this->getJson('/internal/dashboard/summary')->assertOk();
        $this->getJson('/public/organization')->assertOk();

        $divisionName = 'M12 Smoke ' . $this->uniqueSuffix;
        $divisionId = $this->postJson('/internal/divisions', ['name' => $divisionName])
            ->assertCreated()->json('data.id');

        $duplicateRejected = false;
        try {
            DB::table('divisions')->insert([
                'name' => $divisionName,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            $this->assertSame(1062, $exception->errorInfo[1] ?? null);
            $duplicateRejected = true;
        }
        $this->assertTrue($duplicateRejected, 'The divisions unique constraint must reject duplicate names.');

        $positionId = $this->postJson('/internal/positions', [
            'name' => 'M12 Smoke ' . $this->uniqueSuffix,
            'level' => 1,
        ])->assertCreated()->json('data.id');

        $memberNim = 'M12-' . $this->uniqueSuffix;
        $memberId = $this->postJson('/internal/members', [
            'nim' => $memberNim,
            'full_name' => 'M12 Smoke Member',
            'generation' => 2026,
            'division_id' => $divisionId,
            'position_id' => $positionId,
            'is_published' => true,
            'public_bio' => 'M12 smoke test member',
        ])->assertCreated()->json('data.id');
        $this->putJson("/internal/members/{$memberId}", ['full_name' => 'M12 Smoke Member Updated'])
            ->assertOk()->assertJsonPath('data.full_name', 'M12 Smoke Member Updated');

        $publicMembers = $this->getJson('/public/members')->assertOk();
        $publicMembers->assertJsonMissing(['nim' => $memberNim]);

        $this->deleteJson("/internal/members/{$memberId}")->assertOk();
        $this->deleteJson("/internal/divisions/{$divisionId}")->assertOk();
        $this->deleteJson("/internal/positions/{$positionId}")->assertOk();

        $programDivisionId = $this->postJson('/internal/divisions', [
            'name' => 'M12 Smoke Program Division ' . $this->uniqueSuffix,
        ])->assertCreated()->json('data.id');

        $programId = $this->postJson('/internal/work-programs', [
            'title' => 'M12 Smoke Program ' . $this->uniqueSuffix,
            'division_id' => $programDivisionId,
            'period_year' => 2026,
        ])->assertCreated()->json('data.id');
        $taskId = $this->postJson("/internal/work-programs/{$programId}/tasks", [
            'title' => 'M12 Smoke Task',
            'status' => 'Belum Dikerjakan',
        ])->assertCreated()->json('data.id');

        $invalidForeignKeyRejected = false;
        try {
            DB::table('tasks')->insert([
                'work_program_id' => PHP_INT_MAX,
                'title' => 'M12 Invalid FK Probe',
                'status' => 'Belum Dikerjakan',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            $this->assertSame(1452, $exception->errorInfo[1] ?? null);
            $invalidForeignKeyRejected = true;
        }
        $this->assertTrue($invalidForeignKeyRejected, 'The task foreign key must reject a missing work program.');

        $this->putJson("/internal/tasks/{$taskId}", ['status' => 'Menunggu Verifikasi'])
            ->assertOk()->assertJsonPath('data.status', 'Menunggu Verifikasi');
        $this->postJson("/internal/tasks/{$taskId}/verify")
            ->assertOk()->assertJsonPath('data.status', 'Selesai');
        $this->postJson("/internal/work-programs/{$programId}/adjust-progress", [
            'adjusted_progress_value' => 75,
            'reason' => 'M12 MySQL smoke check',
        ])->assertOk()->assertJsonPath('work_program.final_progress', '75.00');
        $this->getJson("/internal/work-programs/{$programId}")
            ->assertOk()->assertJsonPath('data.auto_progress', '100.00');

        $activityId = $this->postJson('/internal/activities', [
            'work_program_id' => $programId,
            'title' => 'M12 Smoke Activity',
            'status' => 'planned',
        ])->assertCreated()->json('data.id');

        $lpj = $this->post('/internal/lpj-documents', [
            'activity_id' => $activityId,
            'document' => UploadedFile::fake()->createWithContent('m12-smoke.pdf', '%PDF-1.4 smoke'),
        ], ['Accept' => 'application/json'])->assertCreated();
        $lpjId = $lpj->json('data.id');
        $lpjPath = $lpj->json('data.file_path');
        $this->assertFileExists(Storage::disk('local')->path($lpjPath));
        $this->get("/internal/lpj-documents/{$lpjId}/download")->assertOk();

        $incomeCategoryId = $this->postJson('/internal/finance/categories', [
            'name' => 'M12 Smoke Income ' . $this->uniqueSuffix,
            'type' => 'income',
        ])->assertCreated()->json('data.id');
        $expenseCategoryId = $this->postJson('/internal/finance/categories', [
            'name' => 'M12 Smoke Expense ' . $this->uniqueSuffix,
            'type' => 'expense',
        ])->assertCreated()->json('data.id');
        $this->postJson('/internal/finance/transactions', [
            'category_id' => $incomeCategoryId,
            'activity_id' => $activityId,
            'type' => 'income',
            'amount' => '100000.50',
            'transaction_date' => now()->toDateString(),
            'description' => 'M12 smoke income',
        ])->assertCreated();
        $this->postJson('/internal/finance/transactions', [
            'category_id' => $expenseCategoryId,
            'activity_id' => $activityId,
            'type' => 'expense',
            'amount' => '25000.25',
            'transaction_date' => now()->toDateString(),
            'description' => 'M12 smoke expense',
        ])->assertCreated();
        $this->getJson("/internal/finance/summary?activity_id={$activityId}")
            ->assertOk()->assertJsonPath('total_income', 100000.5)
            ->assertJsonPath('total_expense', 25000.25)
            ->assertJsonPath('balance', 75000.25);

        $this->postJson('/internal/evaluations', [
            'work_program_id' => $programId,
            'activity_id' => $activityId,
            'results' => 'M12 MySQL smoke evaluation',
        ])->assertCreated();

        $report = $this->postJson('/internal/reports/generate', [
            'title' => 'M12 Smoke Report',
            'report_type' => 'organization_summary',
            'sources' => ['work_programs', 'activities', 'tasks', 'evaluations', 'finance'],
            'work_program_id' => $programId,
            'activity_id' => $activityId,
        ])->assertCreated();
        $reportId = $report->json('data.id');
        $reportModel = Report::findOrFail($reportId);
        $this->assertIsArray($reportModel->parameters);
        $this->assertSame(1, $reportModel->parameters['schema_version']);
        $reportPath = Storage::disk('local')->path($reportModel->file_path);
        $this->assertFileExists($reportPath);
        $this->get("/internal/reports/{$reportId}/download")->assertOk();

        $contentSlug = 'm12-smoke-' . $this->uniqueSuffix;
        $this->postJson('/internal/public-contents', [
            'title' => 'M12 Smoke Published Content',
            'slug' => $contentSlug,
            'content' => 'M12 MySQL smoke content',
            'status' => 'published',
        ])->assertCreated();
        $this->getJson("/public/contents/{$contentSlug}")
            ->assertOk()
            ->assertJsonPath('data.slug', $contentSlug)
            ->assertJsonPath('data.title', 'M12 Smoke Published Content');

        $auditResponse = $this->getJson('/internal/audit-logs?per_page=100');
        $auditResponse->assertOk();
        $this->assertGreaterThan(0, $auditResponse->json('total'));
        $this->assertTrue(AuditLog::where('admin_id', $admin->id)->exists());

        $this->postJson('/auth/logout')->assertOk();
        $this->assertDatabaseHas('admins', ['email' => $this->adminEmail]);
    }
}
