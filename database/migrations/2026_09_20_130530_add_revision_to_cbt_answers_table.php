<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Answers are saved as (attempt, question) upserts. The revision is a
     * per-question counter kept by the browser: the server only ever keeps the
     * highest one, so retried, duplicated or reordered requests (including
     * answers queued while offline) can never roll an answer back.
     */
    public function up(): void
    {
        Schema::table('cbt_answers', function (Blueprint $table) {
            $table->unsignedInteger('revision')->default(0);
            $table->timestamp('answered_at')->nullable();
            $table->boolean('flagged')->default(false); // "review later" marker
        });
    }

    public function down(): void
    {
        Schema::table('cbt_answers', function (Blueprint $table) {
            $table->dropColumn(['revision', 'answered_at', 'flagged']);
        });
    }
};
