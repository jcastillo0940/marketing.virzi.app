<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletters', function (Blueprint $table): void {
            $table->json('content_blocks')->nullable();
        });
        Schema::table('newsletter_templates', function (Blueprint $table): void {
            $table->json('content_blocks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_templates', function (Blueprint $table): void {
            $table->dropColumn('content_blocks');
        });
        Schema::table('newsletters', function (Blueprint $table): void {
            $table->dropColumn('content_blocks');
        });
    }
};
