<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DOC_UPDATE_TRIGGER = 'lpj_documents_prevent_verified_update';
    private const DOC_DELETE_TRIGGER = 'lpj_documents_prevent_verified_delete';
    private const VERSION_UPDATE_TRIGGER = 'lpj_document_versions_prevent_update';
    private const VERSION_DELETE_TRIGGER = 'lpj_document_versions_prevent_delete';

    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            $statements = [
                'DROP TRIGGER IF EXISTS ' . self::DOC_UPDATE_TRIGGER,
                'CREATE TRIGGER ' . self::DOC_UPDATE_TRIGGER . ' BEFORE UPDATE ON lpj_documents FOR EACH ROW '
                    . "BEGIN IF OLD.verification_status = 'verified' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'verified LPJ documents are immutable'; END IF; END",
                'DROP TRIGGER IF EXISTS ' . self::DOC_DELETE_TRIGGER,
                'CREATE TRIGGER ' . self::DOC_DELETE_TRIGGER . ' BEFORE DELETE ON lpj_documents FOR EACH ROW '
                    . "BEGIN IF OLD.verification_status = 'verified' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'verified LPJ documents cannot be deleted'; END IF; END",
                'DROP TRIGGER IF EXISTS ' . self::VERSION_UPDATE_TRIGGER,
                'CREATE TRIGGER ' . self::VERSION_UPDATE_TRIGGER . ' BEFORE UPDATE ON lpj_document_versions FOR EACH ROW '
                    . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LPJ document versions are immutable and cannot be updated'",
                'DROP TRIGGER IF EXISTS ' . self::VERSION_DELETE_TRIGGER,
                'CREATE TRIGGER ' . self::VERSION_DELETE_TRIGGER . ' BEFORE DELETE ON lpj_document_versions FOR EACH ROW '
                    . "SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'LPJ document versions are immutable and cannot be deleted'",
            ];
        } elseif ($driver === 'sqlite') {
            $statements = [
                'DROP TRIGGER IF EXISTS ' . self::DOC_UPDATE_TRIGGER,
                'CREATE TRIGGER ' . self::DOC_UPDATE_TRIGGER . " BEFORE UPDATE ON lpj_documents WHEN OLD.verification_status = 'verified' BEGIN "
                    . "SELECT RAISE(ABORT, 'verified LPJ documents are immutable'); END",
                'DROP TRIGGER IF EXISTS ' . self::DOC_DELETE_TRIGGER,
                'CREATE TRIGGER ' . self::DOC_DELETE_TRIGGER . " BEFORE DELETE ON lpj_documents WHEN OLD.verification_status = 'verified' BEGIN "
                    . "SELECT RAISE(ABORT, 'verified LPJ documents cannot be deleted'); END",
                'DROP TRIGGER IF EXISTS ' . self::VERSION_UPDATE_TRIGGER,
                'CREATE TRIGGER ' . self::VERSION_UPDATE_TRIGGER . ' BEFORE UPDATE ON lpj_document_versions BEGIN '
                    . "SELECT RAISE(ABORT, 'LPJ document versions are immutable and cannot be updated'); END",
                'DROP TRIGGER IF EXISTS ' . self::VERSION_DELETE_TRIGGER,
                'CREATE TRIGGER ' . self::VERSION_DELETE_TRIGGER . ' BEFORE DELETE ON lpj_document_versions BEGIN '
                    . "SELECT RAISE(ABORT, 'LPJ document versions are immutable and cannot be deleted'); END",
            ];
        } else {
            throw new \RuntimeException('Unsupported database driver for LPJ immutability triggers: ' . $driver);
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
                'Pembuatan trigger immutable LPJ gagal; trigger parsial telah dibersihkan. '
                . 'Periksa hak akses TRIGGER (dan izin trigger pada konfigurasi binary log MySQL) lalu jalankan ulang migration. '
                . 'Detail: ' . $e->getMessage(),
                0,
                $e
            );
        }
    }

    public function down(): void
    {
        foreach ($this->triggerNames() as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS ' . $trigger);
        }
    }

    /**
     * @return array<int, string>
     */
    private function triggerNames(): array
    {
        return [
            self::DOC_UPDATE_TRIGGER,
            self::DOC_DELETE_TRIGGER,
            self::VERSION_UPDATE_TRIGGER,
            self::VERSION_DELETE_TRIGGER,
        ];
    }

    private function assertTriggersExist(): void
    {
        $driver = DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            $existing = DB::table('sqlite_master')
                ->where('type', 'trigger')
                ->whereIn('name', $this->triggerNames())
                ->pluck('name')
                ->all();
        } elseif (in_array($driver, ['mysql', 'mariadb'], true)) {
            $existing = DB::table('information_schema.TRIGGERS')
                ->where('TRIGGER_SCHEMA', DB::connection()->getDatabaseName())
                ->whereIn('TRIGGER_NAME', $this->triggerNames())
                ->pluck('TRIGGER_NAME')
                ->all();
        } else {
            throw new \RuntimeException('Unsupported database driver for LPJ immutability triggers: ' . $driver);
        }

        $missing = array_values(array_diff($this->triggerNames(), $existing));
        if ($missing !== []) {
            throw new \RuntimeException('Trigger immutable LPJ tidak lengkap setelah dibuat: ' . implode(', ', $missing));
        }
    }

    private function dropTriggersQuietly(): void
    {
        foreach ($this->triggerNames() as $trigger) {
            try {
                DB::unprepared('DROP TRIGGER IF EXISTS ' . $trigger);
            } catch (\Throwable) {
                // Cleanup is best-effort; the migration remains unrecorded and can be retried.
            }
        }
    }
};
