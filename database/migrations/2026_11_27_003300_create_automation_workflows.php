<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('trigger_type', 40);
            $table->json('trigger_config')->nullable();
            $table->json('definition');
            $table->string('status', 16)->default('draft');
            $table->boolean('draft_dirty')->default(true);
            $table->unsignedInteger('published_version')->nullable();
            $table->timestamps();
            $table->index(['status', 'trigger_type']);
        });

        Schema::create('automation_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('trigger_type', 40);
            $table->json('trigger_config')->nullable();
            $table->json('definition');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->timestamps();
            $table->unique(['automation_id', 'version']);
        });

        Schema::create('automation_executions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('automation_version_id')->constrained('automation_versions')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->string('source_key', 180);
            $table->string('status', 16)->default('queued');
            $table->unsignedSmallInteger('current_step')->default(0);
            $table->timestamp('next_run_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('last_error_code', 48)->nullable();
            $table->timestamps();
            $table->unique(['automation_id', 'automation_version_id', 'source_key'], 'automation_execution_source_unique');
            $table->index(['status', 'next_run_at', 'updated_at']);
            $table->index(['contact_id', 'status']);
        });

        Schema::create('automation_step_executions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('automation_execution_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('step_index');
            $table->string('step_type', 24);
            $table->string('status', 16);
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->json('result')->nullable();
            $table->timestamps();
            $table->unique(['automation_execution_id', 'step_index'], 'automation_step_exec_unique');
            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_step_executions');
        Schema::dropIfExists('automation_executions');
        Schema::dropIfExists('automation_versions');
        Schema::dropIfExists('automations');
    }
};
