<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletters', function (Blueprint $table): void {
            $table->boolean('ab_enabled')->default(false);
            $table->unsignedTinyInteger('ab_test_percent')->default(20);
            $table->unsignedSmallInteger('ab_duration_minutes')->default(60);
            $table->string('ab_metric', 20)->default('manual');
            $table->json('ab_variant_b')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('newsletters', function (Blueprint $table): void {
            $table->dropColumn(['ab_enabled', 'ab_test_percent', 'ab_duration_minutes', 'ab_metric', 'ab_variant_b']);
        });
    }
};
