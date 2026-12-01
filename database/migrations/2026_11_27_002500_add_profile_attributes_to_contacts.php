<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->string('phone', 40)->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('province', 120)->nullable()->index();
            $table->string('contact_type', 24)->nullable()->index();
            $table->string('company', 120)->nullable();
            $table->string('origin', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropIndex(['province']);
            $table->dropIndex(['contact_type']);
            $table->dropColumn([
                'phone', 'date_of_birth', 'province', 'contact_type', 'company', 'origin',
            ]);
        });
    }
};
