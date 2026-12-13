<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference images users upload (re-encoded, stored on R2). Every file is tied to its owner, so a
 * user can only reference their own uploads, and unused ones can be found and deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reference_uploads', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('disk');
            $table->string('path')->unique();
            $table->string('url', 2048)->unique();
            $table->string('mime_type');
            $table->unsignedSmallInteger('width');
            $table->unsignedSmallInteger('height');
            $table->unsignedInteger('bytes');
            $table->char('sha256', 64)->index();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reference_uploads');
    }
};
