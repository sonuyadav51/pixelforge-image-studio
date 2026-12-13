<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Our record of each image request. Money columns are integer nanodollars (1 USD = 1e9).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->id();
            // Our own id: sent as the Idempotency-Key and in metadata, so we can match
            // webhooks even before we know Pixelforge's id.
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('pixelforge_id')->nullable()->unique();
            $table->string('status')->index();

            $table->text('prompt');
            $table->string('size');
            $table->string('quality');
            $table->json('reference_images');

            // What the user was shown before submitting (with markup).
            $table->unsignedBigInteger('estimated_min_charge');
            $table->unsignedBigInteger('estimated_max_charge');

            // Set when Pixelforge accepts it: the rates this generation is billed at.
            $table->json('rates')->nullable();

            // Set once, when it succeeds.
            $table->unsignedInteger('input_text_tokens')->nullable();
            $table->unsignedInteger('input_image_tokens')->nullable();
            $table->unsignedInteger('output_tokens')->nullable();
            $table->unsignedInteger('reasoning_tokens')->nullable();
            $table->unsignedBigInteger('provider_cost')->nullable();
            $table->unsignedBigInteger('charged')->nullable();

            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();

            // Submit retries (rate limits, overloads).
            $table->unsignedSmallInteger('submit_attempts')->default(0);
            $table->string('retry_reason')->nullable();
            $table->timestamp('next_retry_at')->nullable();

            $table->text('image_url')->nullable();
            $table->timestamp('image_url_expires_at')->nullable();

            // Pixelforge's own timestamps. completed_at decides the billing day in /v1/usage.
            $table->timestamp('provider_created_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable()->index();
            $table->timestamp('last_checked_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};
