<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->char('tracking_token_hash', 64)->nullable()->unique();
            $table->text('tracking_token_encrypted')->nullable();
        });

        Schema::create('newsletter_tracking_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained('newsletter_deliveries')->cascadeOnDelete();
            $table->string('type', 12);
            $table->timestamp('first_seen_at');
            $table->unique(['delivery_id', 'type']);
            $table->index(['type', 'first_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_tracking_events');
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->dropUnique(['tracking_token_hash']);
            $table->dropColumn(['tracking_token_hash', 'tracking_token_encrypted']);
        });
    }
};
