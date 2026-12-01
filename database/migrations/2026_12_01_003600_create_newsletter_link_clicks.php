<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_link_clicks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('delivery_id')->constrained('newsletter_deliveries')->cascadeOnDelete();
            $table->unsignedSmallInteger('link_index');
            $table->string('url', 2048);
            $table->timestamp('first_seen_at');
            $table->unique(['delivery_id', 'link_index']);
            $table->index('first_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_link_clicks');
    }
};
