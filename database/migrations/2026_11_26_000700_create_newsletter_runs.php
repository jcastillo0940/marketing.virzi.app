<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('newsletter_id')->constrained()->restrictOnDelete();
            $table->foreignId('segment_version_id')->constrained()->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('queued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20);
            $table->json('content');
            $table->timestamps();
            $table->index(['status', 'updated_at']);
        });

        Schema::create('newsletter_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('newsletter_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->restrictOnDelete();
            $table->string('email_key', 254);
            $table->string('status', 20);
            $table->timestamps();
            $table->unique(['newsletter_run_id', 'contact_id']);
            $table->index(['newsletter_run_id', 'status', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_deliveries');
        Schema::dropIfExists('newsletter_runs');
    }
};
