<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_programs', function (Blueprint $table) {
            $table->text('objective')->nullable()->after('description');
            $table->text('target')->nullable()->after('objective');
            $table->foreignId('division_id')->nullable()->after('target')->constrained('divisions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('work_programs', function (Blueprint $table) {
            $table->dropForeign(['division_id']);
            $table->dropColumn(['objective', 'target', 'division_id']);
        });
    }
};
