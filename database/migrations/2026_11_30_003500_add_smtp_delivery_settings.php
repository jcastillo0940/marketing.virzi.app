<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_mail_settings', function (Blueprint $table): void {
            $table->string('smtp_host', 255)->nullable();
            $table->unsignedSmallInteger('smtp_port')->nullable();
            $table->string('smtp_encryption', 8)->nullable();
            $table->string('smtp_username', 254)->nullable();
            $table->text('smtp_password_encrypted')->nullable();
            $table->boolean('smtp_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('organization_mail_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'smtp_host', 'smtp_port', 'smtp_encryption', 'smtp_username',
                'smtp_password_encrypted', 'smtp_enabled',
            ]);
        });
    }
};
