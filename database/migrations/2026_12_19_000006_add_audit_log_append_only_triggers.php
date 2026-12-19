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

        foreach ($statements as $statement) {
            DB::unprepared($statement);
        }
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS ' . self::UPDATE_TRIGGER);
        DB::unprepared('DROP TRIGGER IF EXISTS ' . self::DELETE_TRIGGER);
    }
};
