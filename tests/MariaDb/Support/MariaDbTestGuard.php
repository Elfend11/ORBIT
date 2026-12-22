<?php

namespace Tests\MariaDb\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class MariaDbTestGuard
{
    public const EXPECTED_VERSION = '11.4.14-MariaDB';
    public const EXPECTED_HOST = '127.0.0.1';
    public const EXPECTED_PORT = 3307;
    public const EXPECTED_DATABASE = 'orbit_mariadb_test';
    public const EXPECTED_USERNAME = 'orbit_test';
    public const EXPECTED_DATADIR_MARKER = 'mariadb-orbit-test/data';

    /**
     * Fail closed unless the runtime connection is the isolated MariaDB test instance.
     *
     * @return array{version:string,database:string,port:int,current_user:string,datadir:string}
     */
    public static function assertSafeTarget(): array
    {
        $default = config('database.default');
        if ($default !== 'mariadb') {
            throw new RuntimeException('MariaDB tests require database.default=mariadb; got ' . var_export($default, true));
        }

        if (DB::getDefaultConnection() !== 'mariadb') {
            throw new RuntimeException('MariaDB tests require the default DB manager connection to be mariadb.');
        }

        $config = config('database.connections.mariadb');
        if (! is_array($config)) {
            throw new RuntimeException('MariaDB connection configuration is missing.');
        }

        if (($config['driver'] ?? null) !== 'mariadb') {
            throw new RuntimeException('Configured driver must be mariadb.');
        }
        if (($config['host'] ?? null) !== self::EXPECTED_HOST) {
            throw new RuntimeException('Configured host must be 127.0.0.1.');
        }
        if ((string) ($config['port'] ?? '') !== (string) self::EXPECTED_PORT) {
            throw new RuntimeException('Configured port must be 3307.');
        }
        if (($config['database'] ?? null) !== self::EXPECTED_DATABASE) {
            throw new RuntimeException('Configured database must be orbit_mariadb_test.');
        }
        if (($config['username'] ?? null) !== self::EXPECTED_USERNAME) {
            throw new RuntimeException('Configured username must be orbit_test.');
        }
        if ((int) ($config['port'] ?? 0) === 3306 || ($config['database'] ?? null) === 'orbit') {
            throw new RuntimeException('Refusing to run against the user MySQL database on port 3306.');
        }

        $connection = DB::connection('mariadb');
        if ($connection->getDriverName() !== 'mariadb') {
            throw new RuntimeException('Runtime PDO driver must be mariadb.');
        }

        $row = $connection->selectOne(
            'SELECT VERSION() AS server_version, DATABASE() AS database_name, @@port AS server_port, '
            . 'CURRENT_USER() AS current_account, @@datadir AS data_dir, @@read_only AS read_only_flag'
        );

        if (! is_object($row)) {
            throw new RuntimeException('Unable to verify MariaDB server identity.');
        }

        if (! str_starts_with((string) $row->server_version, self::EXPECTED_VERSION)) {
            throw new RuntimeException('Unexpected server version: ' . $row->server_version);
        }
        if ((string) $row->database_name !== self::EXPECTED_DATABASE) {
            throw new RuntimeException('Connected database must be orbit_mariadb_test; got ' . (string) $row->database_name);
        }
        if ((int) $row->server_port !== self::EXPECTED_PORT) {
            throw new RuntimeException('Connected server port must be 3307; got ' . (int) $row->server_port);
        }
        if (! str_starts_with((string) $row->current_account, self::EXPECTED_USERNAME . '@')) {
            throw new RuntimeException('Connected account must use orbit_test; got ' . (string) $row->current_account);
        }
        if ((int) $row->read_only_flag !== 0) {
            throw new RuntimeException('Isolated test server must be writable.');
        }

        $normalizedDataDir = str_replace('\\', '/', strtolower((string) $row->data_dir));
        if (! str_contains($normalizedDataDir, self::EXPECTED_DATADIR_MARKER)) {
            throw new RuntimeException('Connected datadir does not belong to the isolated MariaDB test instance.');
        }

        return [
            'version' => (string) $row->server_version,
            'database' => (string) $row->database_name,
            'port' => (int) $row->server_port,
            'current_user' => (string) $row->current_account,
            'datadir' => (string) $row->data_dir,
        ];
    }

    /**
     * Truncate application tables only after verifying the isolated test target.
     * Schema, migrations, and database triggers are preserved.
     *
     * @return array{before:array<string,int>,after:array<string,int>,tables:array<int,string>}
     */
    public static function resetApplicationData(): array
    {
        self::assertSafeTarget();

        if (DB::transactionLevel() !== 0) {
            throw new RuntimeException('Refusing to reset test data while a database transaction is open.');
        }

        $connection = DB::connection('mariadb');
        $before = self::stateCounts();
        $migrationsBefore = $connection->table('migrations')->count();
        $triggersBefore = count($connection->select('SHOW TRIGGERS'));

        $tables = $connection->table('information_schema.tables')
            ->where('table_schema', self::EXPECTED_DATABASE)
            ->where('table_type', 'BASE TABLE')
            ->where('table_name', '<>', 'migrations')
            ->orderBy('table_name')
            ->pluck('table_name')
            ->all();

        foreach ($tables as $table) {
            if (! is_string($table) || preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
                throw new RuntimeException('Unexpected table name during guarded reset.');
            }
        }

        $connection->unprepared('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach ($tables as $table) {
                $connection->unprepared('TRUNCATE TABLE `' . $table . '`');
            }
        } finally {
            $connection->unprepared('SET FOREIGN_KEY_CHECKS = 1');
        }

        $after = self::stateCounts();
        if ($connection->table('migrations')->count() !== $migrationsBefore) {
            throw new RuntimeException('Migration records changed during guarded application data reset.');
        }
        if (count($connection->select('SHOW TRIGGERS')) !== $triggersBefore) {
            throw new RuntimeException('Database triggers changed during guarded application data reset.');
        }

        return [
            'before' => $before,
            'after' => $after,
            'tables' => $tables,
        ];
    }

    /**
     * @return array<string,int>
     */
    public static function stateCounts(): array
    {
        $connection = DB::connection('mariadb');
        $tables = $connection->table('information_schema.tables')
            ->where('table_schema', self::EXPECTED_DATABASE)
            ->where('table_type', 'BASE TABLE')
            ->where('table_name', '<>', 'migrations')
            ->orderBy('table_name')
            ->pluck('table_name')
            ->all();

        $counts = [];
        foreach ($tables as $table) {
            $counts[(string) $table] = (int) $connection->table((string) $table)->count();
        }

        return $counts;
    }
}
