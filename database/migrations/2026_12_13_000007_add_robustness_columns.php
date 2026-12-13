<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('generations', function (Blueprint $table) {
            // A submit timed out or got a 5xx: Pixelforge may have created it. Never treat as "nothing created".
            $table->boolean('submit_outcome_unknown')->default(false)->after('submit_attempts');
            // Consecutive failed polls; the poller stops asking after too many (for example a 404).
            $table->unsignedSmallInteger('poll_failures')->default(0)->after('last_checked_at');
        });

        Schema::table('users', function (Blueprint $table) {
            // Deleted accounts are anonymised, not removed, so billing history and reconciliation stay intact.
            $table->softDeletes();
            $table->string('deleted_email_hash', 64)->nullable()->index();
        });

        // Billing rows must outlive their user: block hard deletes instead of cascading them away.
        Schema::table('generations', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
        Schema::table('credit_ledger', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('credit_ledger', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('generations', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn('deleted_email_hash');
        });
        Schema::table('generations', function (Blueprint $table) {
            $table->dropColumn(['submit_outcome_unknown', 'poll_failures']);
        });
    }
};
