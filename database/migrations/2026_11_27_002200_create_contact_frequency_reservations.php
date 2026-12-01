<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('newsletter_deliveries', 'deferred_until')) {
            Schema::table('newsletter_deliveries', function (Blueprint $table): void {
                $table->timestamp('deferred_until')->nullable();
            });
        }
        if (! in_array('newsletter_deliveries_deferred_until_index', array_column(Schema::getIndexes('newsletter_deliveries'), 'name'), true)) {
            Schema::table('newsletter_deliveries', function (Blueprint $table): void {
                $table->index('deferred_until', 'newsletter_deliveries_deferred_until_index');
            });
        }

        if (! Schema::hasTable('contact_frequency_reservations')) {
            Schema::create('contact_frequency_reservations', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('delivery_id')->unique()->constrained('newsletter_deliveries')->cascadeOnDelete();
                $table->foreignId('contact_id')->constrained()->restrictOnDelete();
                $table->timestamp('reserved_at');
                $table->timestamp('consumed_at')->nullable();
                $table->timestamp('released_at')->nullable();
                $table->timestamps();
                $table->index(['contact_id', 'released_at', 'reserved_at'], 'cf_res_contact_released_reserved_idx');
            });
        } elseif (! in_array('cf_res_contact_released_reserved_idx', array_column(Schema::getIndexes('contact_frequency_reservations'), 'name'), true)) {
            Schema::table('contact_frequency_reservations', function (Blueprint $table): void {
                $table->index(['contact_id', 'released_at', 'reserved_at'], 'cf_res_contact_released_reserved_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_frequency_reservations');

        if (Schema::hasColumn('newsletter_deliveries', 'deferred_until')) {
            Schema::table('newsletter_deliveries', function (Blueprint $table): void {
                $table->dropIndex('newsletter_deliveries_deferred_until_index');
                $table->dropColumn('deferred_until');
            });
        }
    }
};
