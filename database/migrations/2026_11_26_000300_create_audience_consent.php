<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lists', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->foreignId('list_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->string('email_key', 254);
            $table->string('status', 24);
            $table->timestamps();
            $table->primary(['list_id', 'contact_id']);
            $table->index(['list_id', 'status']);
        });

        Schema::create('contact_consents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('list_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('email_key', 254);
            $table->string('status', 24);
            $table->string('source', 120);
            $table->text('evidence');
            $table->string('notice_version', 40);
            $table->timestamp('created_at');
            $table->index(['contact_id', 'list_id', 'created_at']);
        });

        Schema::create('suppression_entries', function (Blueprint $table): void {
            $table->string('email_key', 254)->primary();
            $table->string('reason', 24);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppression_entries');
        Schema::dropIfExists('contact_consents');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('lists');
    }
};
