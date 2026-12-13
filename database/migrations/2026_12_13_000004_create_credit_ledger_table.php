<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every movement of a user's credit, in nanodollars: + adds credit, - takes it.
 * A user's balance is the sum of their rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_ledger', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type'); // purchase, welcome, hold, release, charge
            $table->bigInteger('amount');
            $table->string('description');
            $table->timestamps();

            // A generation can be held, released and charged at most once each,
            // so the database itself refuses a double charge.
            $table->unique(['generation_id', 'type']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_ledger');
    }
};
