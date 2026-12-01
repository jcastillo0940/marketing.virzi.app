<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('segments', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->unique();
            $table->timestamps();
        });

        Schema::create('segment_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('segment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('list_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version');
            $table->string('operator', 8);
            $table->json('rules');
            $table->timestamp('created_at');
            $table->unique(['segment_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('segment_versions');
        Schema::dropIfExists('segments');
    }
};
