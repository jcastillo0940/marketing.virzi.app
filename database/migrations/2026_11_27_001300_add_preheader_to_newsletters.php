<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletters', function (Blueprint $table): void {
            $table->string('preheader', 180)->nullable()->after('subject');
        });
        Schema::table('newsletter_templates', function (Blueprint $table): void {
            $table->string('preheader', 180)->nullable()->after('subject');
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_templates', fn (Blueprint $table) => $table->dropColumn('preheader'));
        Schema::table('newsletters', fn (Blueprint $table) => $table->dropColumn('preheader'));
    }
};
