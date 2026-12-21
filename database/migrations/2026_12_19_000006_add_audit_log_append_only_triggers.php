<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const UPDATE_TRIGGER = 'audit_logs_prevent_update';
    private const DELETE_TRIGGER = 'audit_logs_prevent_delete';

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $statements = [
                'DROP TRIGGER IF EXISTS ' . self::UPDATE_TRIGGER,
                'CREATE TRIGGER ' . self::UPDATE_TRIGGER . ' BEFORE UPDATE ON audit_logs FOR EACH ROW '
                    . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs are append-only and cannot be updated'",
                'DROP TRIGGER IF EXISTS ' . self::DELETE_TRIGGER,
                'CREATE TRIGGER ' . self::DELETE_TRIGGER . ' BEFORE DELETE ON audit_logs FOR EACH ROW '
                    . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs are append-only and cannot be deleted'",
            ];
        } elseif ($driver === 'sqlite') {
            $statements = [
                'DROP TRIGGER IF EXISTS ' . self::UPDATE_TRIGGER,
                'CREATE TRIGGER ' . self::UPDATE_TRIGGER . ' BEFORE UPDATE ON audit_logs BEGIN '
                    . "SELECT RAISE(ABORT, 'audit_logs are append-only and cannot be updated'); END",
                'DROP TRIGGER IF EXISTS ' . self::DELETE_TRIGGER,
                'CREATE TRIGGER ' . self::DELETE_TRIGGER . ' BEFORE DELETE ON audit_logs BEGIN '
                    . "SELECT RAISE(ABORT, 'audit_logs are append-only and cannot be deleted'); END",
            ];
        } else {
            throw new \RuntimeException('Unsupported database driver for audit log append-only triggers: ' . $driver);
        }

        $this->dropTriggersQuietly();

        try {
            foreach ($statements as $statement) {
                DB::unprepared($statement);
            }

            $this->assertTriggersExist();
        } catch (\Throwable $e) {
            $this->dropTriggersQuietly();

            throw new \RuntimeException(
                'Pembuatan trigger append-only audit_logs gagal; trigger parsial telah dibersihkan. '
                . 'Periksa hak akses TRIGGER (dan izin trigger pada konfigurasi binary log MySQL) lalu jalankan ulang migration. '
                . 'Detail: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ' . self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS ' . self::DELETE_TRIGGER);
    }

    private function assertTriggersExist(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $existing = DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->whereIn('name', [self::UPDATE_TRIGGER, self::DELETE_TRIGGER])
                ->pluck('name')
                ->all();
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $existing = DB::table('information_schema.TRIGGERS')
                ->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())
                ->whereIn('TRIGGER_NAME', [self::UPDATE_TRIGGER, self::DELETE_TRIGGER])
                ->pluck('TRIGGER_NAME')
                ->all();
        } else {
            throw new \RuntimeException('Unsupported database driver for audit log append-only triggers: ' . $driver);
        }

        $missing = array_values(array_diff([self::UPDATE_TRIGGER, self::DELETE_TRIGGER], $existing));
        if ($missing !== []) {
            throw new \RuntimeException('Trigger audit_logs tidak lengkap setelah dibuat: ' . implode(', ', $missing));
        }
    }

    private function dropTriggersQuietly(): void
    {
        foreach ([self::UPDATE_TRIGGER, self::DELETE_TRIGGER] as $trigger) {
            try {
                DB::unprepared('DROP TRIGGER IF EXISTS ' . $trigger);
            } catch (\Throwable) {
                // Cleanup is best-effort; the migration remains unrecorded and can be retried.
            }
        }
    }
};
