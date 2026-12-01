<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletters', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('segment_version_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('subject', 150);
            $table->string('heading', 160);
            $table->text('body');
            $table->string('link_url', 2048)->nullable();
            $table->string('link_label', 80)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletters');
    }
};
