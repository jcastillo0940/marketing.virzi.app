<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_forms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name', 120);
            $table->string('slug', 32)->unique();
            $table->json('list_ids');
            $table->text('privacy_notice');
            $table->string('notice_version', 40);
            $table->boolean('double_opt_in')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->index(['active', 'updated_at']);
        });

        Schema::create('subscription_confirmations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('form_id')->constrained('subscription_forms')->restrictOnDelete();
            $table->foreignId('contact_id')->constrained('contacts')->cascadeOnDelete();
            $table->string('email_key', 254);
            $table->json('list_ids');
            $table->string('notice_version', 40);
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
            $table->index(['contact_id', 'form_id', 'expires_at']);
        });

        Schema::create('contact_preference_tokens', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->unique()->constrained('contacts')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_confirmations');
        Schema::dropIfExists('contact_preference_tokens');
        Schema::dropIfExists('subscription_forms');
    }
};
