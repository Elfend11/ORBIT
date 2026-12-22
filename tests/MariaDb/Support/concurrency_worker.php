<?php

use App\Models\Admin;
use App\Models\FinancialCategory;
use App\Models\FinancialTransaction;
use App\Models\LpjDocument;
use App\Models\Task;
use App\Models\WorkProgram;
use App\Services\AdminService;
use App\Services\FinanceService;
use App\Services\LpjService;
use App\Services\ProgressService;
use App\Services\TaskService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\MariaDb\Support\MariaDbTestGuard;

require __DIR__ . '/../../../vendor/autoload.php';

$app = require __DIR__ . '/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

/**
 * @return never
 */
function writeResult(array $payload, int $exitCode = 0): void
{
    fwrite(STDOUT, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL);
    exit($exitCode);
}

function waitForFile(string $path, float $timeoutSeconds): void
{
    $deadline = microtime(true) + $timeoutSeconds;
    while (! is_file($path)) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Timed out waiting for synchronization file: ' . $path);
        }
        usleep(20_000);
    }
}

function errorPayload(Throwable $e): array
{
    $payload = [
        'class' => get_class($e),
        'message' => $e->getMessage(),
        'code' => $e->getCode(),
    ];

    if ($e instanceof QueryException) {
        $payload['sql_state'] = $e->errorInfo[0] ?? null;
        $payload['driver_code'] = $e->errorInfo[1] ?? null;
        $payload['driver_message'] = $e->errorInfo[2] ?? null;
    }

    $previous = $e->getPrevious();
    if ($previous) {
        $payload['previous'] = errorPayload($previous);
    }

    return $payload;
}

function registerPauseOnRetrieved(array $spec): void
{
    $pause = $spec['pause_on_retrieved'] ?? null;
    if (! is_array($pause)) {
        return;
    }

    $modelClass = (string) ($pause['model'] ?? '');
    if ($modelClass === '' || ! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
        throw new RuntimeException('Invalid model class for pause_on_retrieved.');
    }

    $targetId = (int) ($pause['id'] ?? 0);
    $readyFile = (string) ($pause['ready_file'] ?? '');
    $releaseFile = (string) ($pause['release_file'] ?? '');
    $timeout = (float) ($pause['timeout'] ?? 20);

    if ($readyFile === '' || $releaseFile === '') {
        throw new RuntimeException('pause_on_retrieved requires ready_file and release_file.');
    }

    $modelClass::retrieved(function (Model $model) use ($targetId, $readyFile, $releaseFile, $timeout): void {
        if ((int) $model->getKey() !== $targetId) {
            return;
        }

        // Only pause once the service has acquired its transaction locks.
        if (DB::transactionLevel() <= 0) {
            return;
        }

        file_put_contents($readyFile, 'ready');
        waitForFile($releaseFile, $timeout);
    });
}

function lockRowAndWait(string $readyFile, string $releaseFile, int $timeoutSeconds): array
{
    $specReady = $GLOBALS['spec']['ready_file'] ?? $readyFile;
    $connection = DB::connection('mariadb');
    $connection->beginTransaction();

    try {
        $row = $connection->table($GLOBALS['spec']['params']['table'])
            ->where('id', (int) $GLOBALS['spec']['params']['id'])
            ->lockForUpdate()
            ->first();

        if (! $row) {
            throw new RuntimeException('Lock holder could not find target row.');
        }

        file_put_contents($specReady, 'ready');
        waitForFile($releaseFile, (float) $timeoutSeconds);
        $connection->rollBack();

        return ['locked' => true];
    } catch (Throwable $e) {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
        throw $e;
    }
}

function executeAction(string $action, array $p): array
{
    $service = fn (string $class) => app($class);

    return match ($action) {
        'lpj.revise' => (function () use ($p, $service) {
            $document = LpjDocument::findOrFail((int) $p['document_id']);
            $admin = Admin::findOrFail((int) $p['admin_id']);
            $file = new UploadedFile(
                $p['file_path'],
                $p['file_name'] ?? 'revision.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true
            );
            $revision = $service(LpjService::class)->revise($document, $file, $admin);

            return [
                'document_id' => $revision->id,
                'parent_document_id' => $revision->parent_document_id,
                'revision_number' => $revision->revision_number,
                'verification_status' => $revision->verification_status,
            ];
        })(),
        'lpj.extract' => (function () use ($p, $service) {
            $extraction = $service(LpjService::class)->extract(
                LpjDocument::findOrFail((int) $p['document_id']),
                Admin::findOrFail((int) $p['admin_id'])
            );

            return [
                'extraction_id' => $extraction->id,
                'activity_title' => $extraction->activity_title,
            ];
        })(),
        'lpj.update_extraction' => (function () use ($p, $service) {
            $extraction = $service(LpjService::class)->updateExtraction(
                LpjDocument::findOrFail((int) $p['document_id']),
                $p['data'] ?? [],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['extraction_id' => $extraction->id, 'activity_title' => $extraction->activity_title];
        })(),
        'lpj.verify' => (function () use ($p, $service) {
            $document = $service(LpjService::class)->verify(
                LpjDocument::findOrFail((int) $p['document_id']),
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['document_id' => $document->id, 'verification_status' => $document->verification_status];
        })(),
        'lpj.reject' => (function () use ($p, $service) {
            $document = $service(LpjService::class)->reject(
                LpjDocument::findOrFail((int) $p['document_id']),
                (string) $p['reason'],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['document_id' => $document->id, 'verification_status' => $document->verification_status];
        })(),
        'lpj.reupload' => (function () use ($p, $service) {
            $document = LpjDocument::findOrFail((int) $p['document_id']);
            $admin = Admin::findOrFail((int) $p['admin_id']);
            $file = new UploadedFile(
                $p['file_path'],
                $p['file_name'] ?? 'reupload.docx',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                null,
                true
            );
            $updated = $service(LpjService::class)->reupload($document, $file, $admin);

            return [
                'document_id' => $updated->id,
                'revision_number' => $updated->revision_number,
                'verification_status' => $updated->verification_status,
            ];
        })(),
        'task.create' => (function () use ($p, $service) {
            $task = $service(TaskService::class)->create(
                WorkProgram::findOrFail((int) $p['work_program_id']),
                $p['data'] ?? [],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['task_id' => $task->id, 'status' => $task->status];
        })(),
        'task.update' => (function () use ($p, $service) {
            $task = $service(TaskService::class)->update(
                Task::findOrFail((int) $p['task_id']),
                $p['data'] ?? [],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['task_id' => $task->id, 'status' => $task->status];
        })(),
        'task.verify' => (function () use ($p, $service) {
            $task = $service(TaskService::class)->verify(
                Task::findOrFail((int) $p['task_id']),
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['task_id' => $task->id, 'status' => $task->status];
        })(),
        'task.reject' => (function () use ($p, $service) {
            $task = $service(TaskService::class)->reject(
                Task::findOrFail((int) $p['task_id']),
                (string) $p['reason'],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['task_id' => $task->id, 'status' => $task->status];
        })(),
        'progress.recalculate' => (function () use ($p, $service) {
            $program = $service(ProgressService::class)->recalculate(
                WorkProgram::findOrFail((int) $p['work_program_id'])
            );

            return [
                'work_program_id' => $program->id,
                'auto_progress' => (string) $program->auto_progress,
                'final_progress' => (string) $program->final_progress,
            ];
        })(),
        'progress.adjust' => (function () use ($p, $service) {
            $program = WorkProgram::findOrFail((int) $p['work_program_id']);
            $admin = Admin::findOrFail((int) $p['admin_id']);
            $adjustment = $service(ProgressService::class)->adjustManually(
                $program,
                (float) $p['adjusted_progress_value'],
                (string) $p['reason'],
                $admin
            );

            return [
                'adjustment_id' => $adjustment->id,
                'work_program_id' => $program->id,
            ];
        })(),
        'finance.create_transaction' => (function () use ($p, $service) {
            $transaction = $service(FinanceService::class)->createTransaction(
                $p['data'],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return [
                'transaction_id' => $transaction->id,
                'type' => $transaction->type,
                'amount' => (string) $transaction->amount,
            ];
        })(),
        'finance.update_category' => (function () use ($p, $service) {
            $category = $service(FinanceService::class)->updateCategory(
                FinancialCategory::findOrFail((int) $p['category_id']),
                $p['data'] ?? [],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return ['category_id' => $category->id, 'type' => $category->type];
        })(),
        'finance.update_transaction' => (function () use ($p, $service) {
            $transaction = $service(FinanceService::class)->updateTransaction(
                FinancialTransaction::findOrFail((int) $p['transaction_id']),
                $p['data'] ?? [],
                Admin::findOrFail((int) $p['admin_id'])
            );

            return [
                'transaction_id' => $transaction->id,
                'type' => $transaction->type,
                'amount' => (string) $transaction->amount,
            ];
        })(),
        'admin.deactivate' => (function () use ($p, $service) {
            $admin = $service(AdminService::class)->deactivate(
                Admin::findOrFail((int) $p['target_id']),
                Admin::findOrFail((int) $p['actor_id'])
            );

            return ['admin_id' => $admin->id, 'is_active' => (bool) $admin->is_active];
        })(),
        'admin.update_role' => (function () use ($p, $service) {
            $admin = $service(AdminService::class)->update(
                Admin::findOrFail((int) $p['target_id']),
                ['role' => (string) $p['role']],
                Admin::findOrFail((int) $p['actor_id'])
            );

            return [
                'admin_id' => $admin->id,
                'role' => $admin->role?->name,
                'is_active' => (bool) $admin->is_active,
            ];
        })(),
        'db.lock_row' => (function () use ($p) {
            $connection = DB::connection('mariadb');
            if (isset($p['lock_wait_timeout'])) {
                $timeout = max(1, (int) $p['lock_wait_timeout']);
                $connection->unprepared('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
            }
            $attempts = max(1, (int) ($p['attempts'] ?? 1));
            $row = $connection->transaction(function () use ($connection, $p) {
                return $connection->table($p['table'])
                    ->where('id', (int) $p['id'])
                    ->lockForUpdate()
                    ->first();
            }, $attempts);

            return ['locked' => (bool) $row];
        })(),
        'db.two_row_deadlock' => (function () use ($p) {
            $connection = DB::connection('mariadb');
            if (isset($p['lock_wait_timeout'])) {
                $timeout = max(1, (int) $p['lock_wait_timeout']);
                $connection->unprepared('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
            }
            $attempts = max(1, (int) ($p['attempts'] ?? 3));
            $runs = 0;
            $result = $connection->transaction(function () use ($connection, $p, &$runs) {
                $runs++;
                $first = $connection->table($p['first_table'])
                    ->where('id', (int) $p['first_id'])
                    ->lockForUpdate()
                    ->first();
                if (! $first) {
                    throw new RuntimeException('First row not found for deadlock probe.');
                }

                file_put_contents((string) $p['ready_after_first'], 'ready');
                waitForFile((string) $p['barrier_file'], (float) ($p['barrier_timeout'] ?? 15));

                $second = $connection->table($p['second_table'])
                    ->where('id', (int) $p['second_id'])
                    ->lockForUpdate()
                    ->first();
                if (! $second) {
                    throw new RuntimeException('Second row not found for deadlock probe.');
                }

                return ['first' => (int) $first->id, 'second' => (int) $second->id];
            }, $attempts);

            return ['locked' => $result, 'attempts_used' => $runs];
        })(),
        default => throw new InvalidArgumentException('Unknown worker action: ' . $action),
    };
}

$specPath = $argv[1] ?? null;
if (! is_string($specPath) || ! is_file($specPath)) {
    writeResult(['ok' => false, 'error' => ['class' => RuntimeException::class, 'message' => 'Missing worker spec file.']], 2);
}

$GLOBALS['spec'] = json_decode((string) file_get_contents($specPath), true, 512, JSON_THROW_ON_ERROR);

try {
    MariaDbTestGuard::assertSafeTarget();

    $storageRoot = $GLOBALS['spec']['storage_root'] ?? null;
    if (is_string($storageRoot) && $storageRoot !== '') {
        $normalized = str_replace('\\', '/', $storageRoot);
        $expectedPrefix = str_replace('\\', '/', storage_path('framework/testing/disks/mariadb-'));
        if (! str_starts_with($normalized, $expectedPrefix)) {
            throw new RuntimeException('Refusing to use a non-test private storage root.');
        }
        config(['filesystems.disks.local.root' => $storageRoot]);
        Storage::forgetDisk('local');
    }

    $action = (string) ($GLOBALS['spec']['action'] ?? '');
    $params = is_array($GLOBALS['spec']['params'] ?? null) ? $GLOBALS['spec']['params'] : [];

    if (isset($GLOBALS['spec']['lock_wait_timeout'])) {
        $timeout = max(1, (int) $GLOBALS['spec']['lock_wait_timeout']);
        DB::connection('mariadb')->unprepared('SET SESSION innodb_lock_wait_timeout = ' . $timeout);
    }

    registerPauseOnRetrieved($GLOBALS['spec']);

    if ($action === 'hold_lock') {
        $result = lockRowAndWait(
            (string) ($GLOBALS['spec']['ready_file'] ?? ''),
            (string) ($GLOBALS['spec']['release_file'] ?? ''),
            (int) ($GLOBALS['spec']['lock_timeout'] ?? 20)
        );
        writeResult(['ok' => true, 'result' => $result]);
    }

    $readyFile = $GLOBALS['spec']['ready_file'] ?? null;
    if (is_string($readyFile) && $readyFile !== '') {
        file_put_contents($readyFile, 'ready');
    }

    $barrierFile = $GLOBALS['spec']['barrier_file'] ?? null;
    if (is_string($barrierFile) && $barrierFile !== '') {
        waitForFile($barrierFile, (float) ($GLOBALS['spec']['barrier_timeout'] ?? 15));
    }

    if (! empty($GLOBALS['spec']['wrap_transaction'])) {
        $connection = DB::connection('mariadb');
        $baseLevel = $connection->transactionLevel();
        $connection->beginTransaction();

        try {
            $result = executeAction($action, $params);

            $holdReady = $GLOBALS['spec']['hold_ready_file'] ?? null;
            if (is_string($holdReady) && $holdReady !== '') {
                file_put_contents($holdReady, 'ready');
            }

            $holdRelease = $GLOBALS['spec']['hold_release_file'] ?? null;
            if (is_string($holdRelease) && $holdRelease !== '') {
                waitForFile($holdRelease, (float) ($GLOBALS['spec']['hold_timeout'] ?? 20));
            }

            $connection->commit();
        } catch (Throwable $e) {
            while ($connection->transactionLevel() > $baseLevel) {
                try {
                    $connection->rollBack();
                } catch (Throwable) {
                    break;
                }
            }

            throw $e;
        }
    } else {
        $result = executeAction($action, $params);
    }

    writeResult(['ok' => true, 'result' => $result]);
} catch (Throwable $e) {
    writeResult(['ok' => false, 'error' => errorPayload($e)]);
}
