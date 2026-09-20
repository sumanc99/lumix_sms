<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only log of what happened during an attempt (tab switches,
     * connection changes, session takeovers, warnings, how it ended) so a
     * lecturer or Exam Officer can review it. `counted` marks the events that
     * count towards the violation limit.
     */
    public function up(): void
    {
        Schema::create('cbt_attempt_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_attempt_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->boolean('counted')->default(false);
            $table->timestamp('occurred_at')->nullable(); // reported by the browser, clamped by the server
            $table->timestamp('received_at');
            $table->json('meta')->nullable();

            $table->index(['cbt_attempt_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_attempt_events');
    }
};
