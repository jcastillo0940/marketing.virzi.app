<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_recurrences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('source_run_id')->constrained('newsletter_runs')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('frequency', 12);
            $table->string('timezone', 64);
            $table->string('local_time', 5);
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->unsignedTinyInteger('month_day')->nullable();
            $table->timestamp('next_run_at_utc');
            $table->timestamp('ends_at_utc')->nullable();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['paused_at', 'next_run_at_utc']);
        });

        Schema::table('newsletter_runs', function (Blueprint $table): void {
            $table->foreignId('recurrence_id')->nullable()->constrained('newsletter_recurrences')->restrictOnDelete();
            $table->string('recurrence_key', 32)->nullable();
            $table->string('recurrence_error', 180)->nullable();
            $table->unique(['recurrence_id', 'recurrence_key'], 'newsletter_run_occurrence_unique');
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_runs', function (Blueprint $table): void {
            $table->dropUnique('newsletter_run_occurrence_unique');
            $table->dropConstrainedForeignId('recurrence_id');
            $table->dropColumn(['recurrence_key', 'recurrence_error']);
        });

        Schema::dropIfExists('newsletter_recurrences');
    }
};
