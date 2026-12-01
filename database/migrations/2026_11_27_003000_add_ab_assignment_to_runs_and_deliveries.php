<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_runs', function (Blueprint $table): void {
            $table->string('experiment_status', 24)->nullable();
            $table->string('ab_metric', 20)->nullable();
            $table->timestamp('ab_test_started_at')->nullable();
            $table->timestamp('ab_test_ends_at')->nullable();
            $table->char('ab_winner_variant', 1)->nullable();
            $table->index(['experiment_status', 'ab_test_ends_at']);
        });

        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->char('variant_key', 1)->nullable();
            $table->index(['newsletter_run_id', 'status', 'variant_key'], 'newsletter_delivery_ab_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->dropIndex('newsletter_delivery_ab_status_idx');
            $table->dropColumn('variant_key');
        });

        Schema::table('newsletter_runs', function (Blueprint $table): void {
            $table->dropIndex(['experiment_status', 'ab_test_ends_at']);
            $table->dropColumn(['experiment_status', 'ab_metric', 'ab_test_started_at', 'ab_test_ends_at', 'ab_winner_variant']);
        });
    }
};
