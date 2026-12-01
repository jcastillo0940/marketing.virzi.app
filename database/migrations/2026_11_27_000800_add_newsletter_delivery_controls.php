<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->char('unsubscribe_token_hash', 64)->nullable()->unique();
            $table->text('unsubscribe_token_encrypted')->nullable();
        });

        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->foreignId('newsletter_run_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('newsletter_run_id');
        });

        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->dropUnique(['unsubscribe_token_hash']);
            $table->dropColumn(['unsubscribe_token_hash', 'unsubscribe_token_encrypted']);
        });
    }
};
