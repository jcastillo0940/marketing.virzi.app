<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_outbox', function (Blueprint $table): void {
            $table->id();
            $table->string('event_key', 120)->unique();
            $table->string('event_type', 80);
            $table->string('aggregate_type', 60);
            $table->unsignedBigInteger('aggregate_id');
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('available_at');
            $table->timestamp('locked_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->string('last_error_code', 60)->nullable();
            $table->timestamps();
            $table->index(['status', 'available_at', 'id']);
            $table->index(['aggregate_type', 'aggregate_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_outbox');
    }
};
