<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_programs', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->year('period_year');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 30)->default('planned');
            $table->decimal('auto_progress', 5, 2)->default(0);
            $table->decimal('final_progress', 5, 2)->default(0);
            $table->foreignId('created_by')->constrained('admins')->restrictOnDelete();
            $table->timestamps();

            $table->index('status');
            $table->index('period_year');
        });

        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_program_id')->constrained('work_programs')->restrictOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->enum('status', [
                'Belum Dikerjakan',
                'Sedang Dikerjakan',
                'Menunggu Verifikasi',
                'Selesai',
            ])->default('Belum Dikerjakan');
            $table->date('due_date')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('task_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['task_id', 'member_id']);
        });

        Schema::create('progress_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_program_id')->constrained('work_programs')->restrictOnDelete();
            $table->decimal('auto_progress_value', 5, 2);
            $table->decimal('adjusted_progress_value', 5, 2);
            $table->text('reason');
            $table->foreignId('adjusted_by')->constrained('admins')->restrictOnDelete();
            $table->timestamps();

            $table->index('work_program_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progress_adjustments');
        Schema::dropIfExists('task_members');
        Schema::dropIfExists('tasks');
        Schema::dropIfExists('work_programs');
    }
};
