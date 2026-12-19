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

        foreach ($statements as $statement) {
            DB::unprepared($statement);
        }
    }

    public function down(): void
    {
        foreach ([
            self::DOC_UPDATE_TRIGGER,
            self::DOC_DELETE_TRIGGER,
            self::VERSION_UPDATE_TRIGGER,
            self::VERSION_DELETE_TRIGGER,
        ] as $trigger) {
            DB::unprepared('DROP TRIGGER IF EXISTS ' . $trigger);
        }
    }
};
