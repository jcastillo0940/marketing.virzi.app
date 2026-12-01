<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletters', function (Blueprint $table): void {
            $table->longText('mjml_source')->nullable();
            $table->longText('compiled_html')->nullable();
            $table->longText('plain_text')->nullable();
        });

        Schema::table('newsletter_templates', function (Blueprint $table): void {
            $table->longText('mjml_source')->nullable();
            $table->longText('compiled_html')->nullable();
            $table->longText('plain_text')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_templates', function (Blueprint $table): void {
            $table->dropColumn(['mjml_source', 'compiled_html', 'plain_text']);
        });

        Schema::table('newsletters', function (Blueprint $table): void {
            $table->dropColumn(['mjml_source', 'compiled_html', 'plain_text']);
        });
    }
};
