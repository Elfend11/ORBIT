<?php

namespace Tests\MariaDb;

use App\Models\Admin;
use App\Models\Role;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\MariaDb\Support\InteractsWithPrivateStorage;
use Tests\MariaDb\Support\MariaDbTestGuard;
use Tests\TestCase;

abstract class MariaDbConcurrencyTestCase extends TestCase
{
    use InteractsWithPrivateStorage;

    protected string $suffix;

    protected string $runtimeDir = '';

    /** @var array<string, array<string, mixed>> */
    protected array $workers = [];

    protected function setUp(): void
    {
        parent::setUp();

        MariaDbTestGuard::assertSafeTarget();

        $this->suffix = Str::lower(Str::random(10));
        $this->setUpPrivateStorage('concurrency');

        $this->runtimeDir = storage_path('framework/testing/mariadb-runtime-' . Str::lower(Str::random(12)));
        File::ensureDirectoryExists($this->runtimeDir);

        MariaDbTestGuard::resetApplicationData();
    }

    protected function tearDown(): void
    {
        try {
            $this->terminateWorkers();
            MariaDbTestGuard::resetApplicationData();
        } finally {
            if ($this->runtimeDir !== '' && File::isDirectory($this->runtimeDir)) {
                File::deleteDirectory($this->runtimeDir);
            }

            $this->tearDownPrivateStorage();
            $this->cleanupTempFiles();

            parent::tearDown();
        }
    }

    protected function runtimeFile(string $prefix): string
    {
        return $this->runtimeDir . DIRECTORY_SEPARATOR . $prefix . '-' . Str::lower(Str::random(8));
    }

    /**
     * @return array{ketua: Admin, sekretaris: Admin}
     */
    protected function seedAdmins(): array
    {
        $this->seed(RoleSeeder::class);

        $ketua = $this->createAdmin('ketua', 'Ketua ' . $this->suffix);
        $sekretaris = $this->createAdmin('sekretaris', 'Sekretaris ' . $this->suffix);

        return ['ketua' => $ketua, 'sekretaris' => $sekretaris];
    }

    protected function createAdmin(string $roleName, string $label, bool $active = true): Admin
    {
        $role = Role::where('name', $roleName)->firstOrFail();

        return Admin::create([
            'role_id' => $role->id,
            'name' => $label,
            'email' => Str::lower(Str::random(12)) . '-' . $this->suffix . '@example.test',
            'password' => Hash::make('password123'),
            'is_active' => $active,
        ]);
    }

    protected function makeWorkerDocx(string $name, string $activityTitle = 'Rapat Anggota'): string
    {
        return $this->makeTempDocxPath($name, $activityTitle);
    }

    protected function storeFixtureDocx(string $directory = 'lpj/2026/12'): string
    {
        $source = $this->makeWorkerDocx('fixture-' . Str::lower(Str::random(8)) . '.docx', 'Rapat Anggota ' . $this->suffix);
        $relativePath = trim($directory, '/') . '/fixture-' . Str::lower(Str::random(12)) . '.docx';
        $target = $this->storageRoot . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        File::ensureDirectoryExists(dirname($target));

        if (! copy($source, $target)) {
            throw new RuntimeException('Unable to copy fixture DOCX into isolated test storage.');
        }

        return $relativePath;
    }

    /**
     * @param array<string, mixed> $spec
     */
    protected function startWorker(array $spec, string $label = 'worker'): string
    {
        $spec['storage_root'] = $this->storageRoot;
        $specPath = $this->runtimeFile('spec-' . preg_replace('/[^A-Za-z0-9_-]/', '_', $label));
        file_put_contents($specPath, json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open(
            [PHP_BINARY, base_path('tests/MariaDb/Support/concurrency_worker.php'), $specPath],
            $descriptors,
            $pipes,
            base_path(),
            $this->workerEnv()
        );

        if (! is_resource($process)) {
            throw new RuntimeException('Failed to launch concurrency worker: ' . $label);
        }

        fclose($pipes[0]);

        $key = $label . '-' . Str::lower(Str::random(6));
        $this->workers[$key] = [
            'label' => $label,
            'process' => $process,
            'pipes' => $pipes,
            'spec_path' => $specPath,
            'done' => false,
            'result' => null,
        ];

        return $key;
    }

    /**
     * @return array<string, mixed>
     */
    protected function waitWorker(string $key, float $timeoutSeconds = 25.0): array
    {
        if (! isset($this->workers[$key])) {
            throw new RuntimeException('Unknown worker handle: ' . $key);
        }

        if ($this->workers[$key]['done']) {
            return $this->workers[$key]['result'];
        }

        $worker = $this->workers[$key];
        $process = $worker['process'];
        $pipes = $worker['pipes'];
        $deadline = microtime(true) + $timeoutSeconds;
        $exitCode = null;

        while (true) {
            $status = proc_get_status($process);
            if (! $status['running']) {
                $exitCode = (int) $status['exitcode'];
                break;
            }

            if (microtime(true) >= $deadline) {
                proc_terminate($process);
                foreach ([1, 2] as $pipeIndex) {
                    if (isset($pipes[$pipeIndex]) && is_resource($pipes[$pipeIndex])) {
                        fclose($pipes[$pipeIndex]);
                    }
                }
                proc_close($process);
                $this->workers[$key]['done'] = true;
                throw new RuntimeException('Timed out waiting for worker: ' . $worker['label']);
            }

            usleep(20_000);
        }

        $stdout = '';
        $stderr = '';
        if (isset($pipes[1]) && is_resource($pipes[1])) {
            $stdout = (string) stream_get_contents($pipes[1]);
            fclose($pipes[1]);
        }
        if (isset($pipes[2]) && is_resource($pipes[2])) {
            $stderr = (string) stream_get_contents($pipes[2]);
            fclose($pipes[2]);
        }

        $closeCode = proc_close($process);
        if ($exitCode === -1) {
            $exitCode = (int) $closeCode;
        }

        $payload = null;
        $lines = preg_split('/\R/', trim($stdout)) ?: [];
        foreach (array_reverse($lines) as $line) {
            $decoded = json_decode($line, true);
            if (is_array($decoded) && array_key_exists('ok', $decoded)) {
                $payload = $decoded;
                break;
            }
        }

        if ($payload === null) {
            $this->workers[$key]['done'] = true;
            throw new RuntimeException(
                'Worker returned invalid JSON: ' . $worker['label']
                . ' exit=' . $exitCode
                . ' stdout=' . substr($stdout, 0, 1000)
                . ' stderr=' . substr($stderr, 0, 1000)
            );
        }

        $result = [
            'label' => $worker['label'],
            'exit_code' => $exitCode,
            'payload' => $payload,
            'stdout' => $stdout,
            'stderr' => $stderr,
        ];

        $this->workers[$key]['done'] = true;
        $this->workers[$key]['result'] = $result;

        return $result;
    }

    protected function workerDone(string $key): bool
    {
        if (! isset($this->workers[$key]) || $this->workers[$key]['done']) {
            return true;
        }

        $status = proc_get_status($this->workers[$key]['process']);

        return ! $status['running'];
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, mixed> $extraSpec
     * @return array<string, mixed>
     */
    protected function runWorker(string $action, array $params = [], array $extraSpec = []): array
    {
        $key = $this->startWorker(array_merge([
            'action' => $action,
            'params' => $params,
        ], $extraSpec), $action);

        return $this->waitWorker($key);
    }

    protected function terminateWorkers(): void
    {
        foreach ($this->workers as $key => $worker) {
            if ($worker['done']) {
                continue;
            }

            $process = $worker['process'];
            $status = @proc_get_status($process);
            if (is_array($status) && $status['running']) {
                @proc_terminate($process);
            }

            foreach ($worker['pipes'] as $pipe) {
                if (is_resource($pipe)) {
                    @fclose($pipe);
                }
            }

            @proc_close($process);
            $this->workers[$key]['done'] = true;
        }
    }

    protected function waitForPath(string $path, float $timeoutSeconds = 15.0): void
    {
        $deadline = microtime(true) + $timeoutSeconds;
        while (! is_file($path)) {
            if (microtime(true) >= $deadline) {
                throw new RuntimeException('Timed out waiting for synchronization file: ' . basename($path));
            }
            usleep(20_000);
        }
    }

    protected function waitForLockWait(float $timeoutSeconds = 10.0): bool
    {
        $deadline = microtime(true) + $timeoutSeconds;
        do {
            if ($this->lockWaitCount() > 0) {
                return true;
            }
            usleep(20_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    protected function lockWaitCount(): int
    {
        $row = \Illuminate\Support\Facades\DB::selectOne("SHOW STATUS LIKE 'Innodb_row_lock_current_waits'");

        return (int) ($row->Value ?? 0);
    }

    /**
     * @return array<string, string>
     */
    private function workerEnv(): array
    {
        $inherited = getenv();
        $env = is_array($inherited) ? $inherited : [];
        $connection = config('database.connections.mariadb');

        $env['APP_ENV'] = 'testing';
        $env['APP_MAINTENANCE_DRIVER'] = 'file';
        $env['BCRYPT_ROUNDS'] = '4';
        $env['CACHE_STORE'] = 'array';
        $env['DB_CONNECTION'] = 'mariadb';
        $env['DB_HOST'] = (string) $connection['host'];
        $env['DB_PORT'] = (string) $connection['port'];
        $env['DB_DATABASE'] = (string) $connection['database'];
        $env['DB_USERNAME'] = (string) $connection['username'];
        $env['DB_PASSWORD'] = (string) $connection['password'];
        $env['MAIL_MAILER'] = 'array';
        $env['PULSE_ENABLED'] = 'false';
        $env['QUEUE_CONNECTION'] = 'sync';
        $env['SESSION_DRIVER'] = 'array';
        $env['TELESCOPE_ENABLED'] = 'false';

        return $env;
    }
}
