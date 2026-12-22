<?php

namespace Tests\MariaDb;

use App\Models\AuditLog;
use App\Models\Division;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use PDOException;
use Throwable;

class MariaDbHardeningTest extends MariaDbConcurrencyTestCase
{
    private const INTEGRITY_MESSAGE = 'Operasi ditolak oleh aturan integritas data.';

    private const CONFLICT_MESSAGE = 'Permintaan tidak dapat diproses karena konflik atau waktu tunggu database. Silakan coba lagi.';

    public function test_innodb_configuration_all_tables_migrations_and_triggers_are_effective_on_mariadb(): void
    {
        $this->assertSame('InnoDB', config('database.connections.mariadb.engine'));
        $this->assertSame('InnoDB', config('database.connections.mysql.engine'));
        $this->assertSame('mariadb', DB::connection('mariadb')->getDriverName());

        $tables = DB::select(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_TYPE = 'BASE TABLE'
             ORDER BY TABLE_NAME"
        );
        $this->assertNotEmpty($tables);

        foreach ($tables as $table) {
            $this->assertSame(
                'InnoDB',
                (string) $table->ENGINE,
                'Table ' . $table->TABLE_NAME . ' must use InnoDB for row-locking transactions.'
            );
        }

        $migrationFiles = collect(File::files(database_path('migrations')))
            ->map(fn ($file) => $file->getFilenameWithoutExtension())
            ->sort()
            ->values()
            ->all();
        $appliedMigrations = DB::table('migrations')->pluck('migration')->sort()->values()->all();

        $this->assertCount(17, $migrationFiles);
        $this->assertSame($migrationFiles, $appliedMigrations);

        $triggerRows = DB::select(
            'SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA = DATABASE() ORDER BY TRIGGER_NAME'
        );
        $triggers = array_map(fn ($row) => (string) $row->TRIGGER_NAME, $triggerRows);
        $expectedTriggers = [
            'audit_logs_prevent_delete',
            'audit_logs_prevent_update',
            'lpj_documents_prevent_verified_delete',
            'lpj_documents_prevent_verified_update',
            'lpj_document_versions_prevent_delete',
            'lpj_document_versions_prevent_update',
        ];

        $this->assertSame($expectedTriggers, $triggers);
    }

    public function test_real_sqlstate_45000_trigger_error_is_rendered_as_safe_422_json(): void
    {
        $admins = $this->seedAdmins();
        $sekretaris = $admins['sekretaris'];

        $log = AuditLog::create([
            'admin_id' => $sekretaris->id,
            'role_name' => 'sekretaris',
            'action' => 'create',
            'module' => 'members',
            'target_id' => 1,
            'created_at' => now(),
        ]);

        Route::get('/_orbit-probe/trigger-45000', function () use ($log): void {
            DB::table('audit_logs')->where('id', $log->id)->update(['action' => 'tampered']);
        });

        $response = $this->getJson('/_orbit-probe/trigger-45000');

        $response->assertStatus(422)
            ->assertJsonPath('message', self::INTEGRITY_MESSAGE);

        $content = (string) $response->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $content);
        $this->assertStringNotContainsString('audit_logs', $content);
        $this->assertStringNotContainsString('UPDATE', $content);
        $this->assertStringNotContainsString('append-only', $content);

        $this->assertDatabaseHas('audit_logs', [
            'id' => $log->id,
            'action' => 'create',
        ]);
    }

    public function test_deadlock_and_lock_timeout_query_exceptions_are_rendered_as_controlled_409_json(): void
    {
        Route::get('/_orbit-probe/deadlock', function (): void {
            throw $this->syntheticQueryException(
                'SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction',
                '40001',
                1213,
                'Deadlock found when trying to get lock; try restarting transaction',
                40001
            );
        });

        Route::get('/_orbit-probe/lock-timeout', function (): void {
            throw $this->syntheticQueryException(
                'SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction',
                'HY000',
                1205,
                'Lock wait timeout exceeded; try restarting transaction',
                0
            );
        });

        Route::get('/_orbit-probe/unique-violation', function (): void {
            throw $this->syntheticQueryException(
                "SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'ketua' for key 'roles.roles_name_unique'",
                '23000',
                1062,
                "Duplicate entry 'ketua' for key 'roles.roles_name_unique'",
                23000
            );
        });

        foreach (['deadlock', 'lock-timeout'] as $probe) {
            $response = $this->getJson('/_orbit-probe/' . $probe);
            $response->assertStatus(409)
                ->assertJsonPath('message', self::CONFLICT_MESSAGE);

            $content = (string) $response->getContent();
            $this->assertStringNotContainsString('SQLSTATE', $content);
            $this->assertStringNotContainsString('secret_table', $content);
            $this->assertStringNotContainsString('Deadlock found', $content);
            $this->assertStringNotContainsString('Lock wait timeout', $content);
        }

        $unique = $this->getJson('/_orbit-probe/unique-violation');
        $unique->assertStatus(500);
        $this->assertNotSame(self::CONFLICT_MESSAGE, $unique->json('message'));
        $this->assertNotSame(self::INTEGRITY_MESSAGE, $unique->json('message'));
    }

    public function test_real_mariadb_lock_wait_timeout_is_mapped_to_409_without_leaking_sql(): void
    {
        $division = Division::create(['name' => 'Divisi Lock ' . $this->suffix]);
        $readyFile = $this->runtimeFile('hold-ready');
        $releaseFile = $this->runtimeFile('hold-release');

        $holdKey = $this->startWorker([
            'action' => 'hold_lock',
            'params' => [
                'table' => 'divisions',
                'id' => $division->id,
            ],
            'ready_file' => $readyFile,
            'release_file' => $releaseFile,
            'lock_timeout' => 20,
        ], 'hold-lock');

        try {
            $this->waitForPath($readyFile, 15.0);

            $originalTimeout = (int) (DB::selectOne('SELECT @@SESSION.innodb_lock_wait_timeout AS timeout')->timeout ?? 50);
            $divisionId = $division->id;

            Route::get('/_orbit-probe/real-lock-timeout', function () use ($divisionId, $originalTimeout): void {
                $connection = DB::connection('mariadb');
                $connection->unprepared('SET SESSION innodb_lock_wait_timeout = 1');
                try {
                    DB::table('divisions')->where('id', $divisionId)->update(['name' => 'Blocked update']);
                } finally {
                    $connection->unprepared('SET SESSION innodb_lock_wait_timeout = ' . $originalTimeout);
                }
            });

            $response = $this->getJson('/_orbit-probe/real-lock-timeout');

            $response->assertStatus(409)
                ->assertJsonPath('message', self::CONFLICT_MESSAGE);

            $content = (string) $response->getContent();
            $this->assertStringNotContainsString('SQLSTATE', $content);
            $this->assertStringNotContainsString('divisions', $content);
            $this->assertStringNotContainsString('Lock wait timeout', $content);

            $this->assertDatabaseHas('divisions', [
                'id' => $division->id,
                'name' => 'Divisi Lock ' . $this->suffix,
            ]);
        } finally {
            file_put_contents($releaseFile, 'release');
            $hold = $this->waitWorker($holdKey, 20.0);
            $this->assertTrue($hold['payload']['ok'] ?? false, 'Lock holder worker must finish cleanly.');
        }
    }

    public function test_real_mariadb_deadlock_is_retried_and_both_workers_complete(): void
    {
        $first = Division::create(['name' => 'Divisi Deadlock A ' . $this->suffix]);
        $second = Division::create(['name' => 'Divisi Deadlock B ' . $this->suffix]);
        $barrierFile = $this->runtimeFile('deadlock-barrier');
        $readyA = $this->runtimeFile('deadlock-ready-a');
        $readyB = $this->runtimeFile('deadlock-ready-b');

        $keyA = $this->startWorker([
            'action' => 'db.two_row_deadlock',
            'params' => [
                'first_table' => 'divisions',
                'first_id' => $first->id,
                'second_table' => 'divisions',
                'second_id' => $second->id,
                'ready_after_first' => $readyA,
                'barrier_file' => $barrierFile,
                'barrier_timeout' => 15,
                'attempts' => 3,
                'lock_wait_timeout' => 10,
            ],
        ], 'deadlock-a');

        $keyB = $this->startWorker([
            'action' => 'db.two_row_deadlock',
            'params' => [
                'first_table' => 'divisions',
                'first_id' => $second->id,
                'second_table' => 'divisions',
                'second_id' => $first->id,
                'ready_after_first' => $readyB,
                'barrier_file' => $barrierFile,
                'barrier_timeout' => 15,
                'attempts' => 3,
                'lock_wait_timeout' => 10,
            ],
        ], 'deadlock-b');

        $this->waitForPath($readyA, 15.0);
        $this->waitForPath($readyB, 15.0);
        file_put_contents($barrierFile, 'go');

        $workerA = $this->waitWorker($keyA, 25.0);
        $workerB = $this->waitWorker($keyB, 25.0);

        $this->assertTrue($workerA['payload']['ok'] ?? false, 'Deadlock worker A must succeed after retry: ' . json_encode($workerA['payload']));
        $this->assertTrue($workerB['payload']['ok'] ?? false, 'Deadlock worker B must succeed after retry: ' . json_encode($workerB['payload']));

        $attemptsA = (int) ($workerA['payload']['result']['attempts_used'] ?? 0);
        $attemptsB = (int) ($workerB['payload']['result']['attempts_used'] ?? 0);

        $this->assertGreaterThanOrEqual(1, $attemptsA);
        $this->assertGreaterThanOrEqual(1, $attemptsB);
        $this->assertLessThanOrEqual(3, $attemptsA);
        $this->assertLessThanOrEqual(3, $attemptsB);
        $this->assertGreaterThanOrEqual(2, max($attemptsA, $attemptsB), 'The deadlock victim must be retried at least once.');
        $this->assertGreaterThanOrEqual(3, $attemptsA + $attemptsB);

        $this->assertDatabaseHas('divisions', ['id' => $first->id]);
        $this->assertDatabaseHas('divisions', ['id' => $second->id]);
    }

    private function syntheticQueryException(
        string $message,
        string $sqlState,
        int $driverCode,
        string $driverMessage,
        int $code
    ): QueryException {
        $previous = new PDOException($message, $code);
        $previous->errorInfo = [$sqlState, $driverCode, $driverMessage];

        return new QueryException(
            'mariadb',
            'UPDATE `secret_table` SET `x` = ? WHERE `id` = ?',
            [1, 2],
            $previous
        );
    }
}
