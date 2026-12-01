<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_runs', function (Blueprint $table): void {
            $table->timestamp('scheduled_at_utc')->nullable();
            $table->string('scheduled_timezone', 64)->nullable();
            $table->index(['status', 'scheduled_at_utc']);
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_runs', function (Blueprint $table): void {
            $table->dropIndex(['status', 'scheduled_at_utc']);
            $table->dropColumn(['scheduled_at_utc', 'scheduled_timezone']);
        });
    }
};
