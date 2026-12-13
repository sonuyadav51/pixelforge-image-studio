<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            // The unique index is what makes a duplicate delivery a no-op.
            $table->string('event_id')->unique();
            $table->string('type');
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedSmallInteger('delivery_attempt')->nullable();
            $table->json('payload');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};
