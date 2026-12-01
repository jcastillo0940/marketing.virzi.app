<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->string('deferred_reason', 32)->nullable();
        });

        DB::table('newsletter_deliveries')->whereNotNull('deferred_until')->update(['deferred_reason' => 'frequency']);
    }

    public function down(): void
    {
        Schema::table('newsletter_deliveries', function (Blueprint $table): void {
            $table->dropColumn('deferred_reason');
        });
    }
};
