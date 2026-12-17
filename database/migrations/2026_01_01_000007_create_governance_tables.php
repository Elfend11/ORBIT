<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('evaluations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_program_id')->nullable()->constrained('work_programs')->nullOnDelete();
            $table->foreignId('activity_id')->nullable()->constrained('activities')->nullOnDelete();
            $table->text('results');
            $table->text('obstacles')->nullable();
            $table->text('solutions')->nullable();
            $table->text('recommendations')->nullable();
            $table->foreignId('created_by')->constrained('admins')->restrictOnDelete();
            $table->timestamps();
        });

        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('report_type', 50);
            $table->string('file_path', 255)->nullable();
            $table->json('parameters')->nullable();
            $table->foreignId('generated_by')->constrained('admins')->restrictOnDelete();
            $table->timestamps();

            $table->index('report_type');
        });

        Schema::create('public_contents', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('title', 200);
            $table->longText('content')->nullable();
            $table->enum('status', ['draft', 'published'])->default('draft');
            $table->foreignId('updated_by')->nullable()->constrained('admins')->nullOnDelete();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admin_id')->constrained('admins')->restrictOnDelete();
            $table->string('role_name', 50);
            $table->string('action', 100);
            $table->string('module', 100);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['module', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('public_contents');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('evaluations');
    }
};
