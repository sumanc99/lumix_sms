<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only history of a CBT's lifecycle: created, submitted, returned,
     * approved, live, closed, finalized and reopened - who did it, when, and
     * the status before and after.
     */
    public function up(): void
    {
        Schema::create('cbt_test_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_test_id')->constrained()->cascadeOnDelete();
            $table->string('event');
            $table->string('from_status')->nullable();
            $table->string('to_status')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at');

            $table->index(['cbt_test_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_test_events');
    }
};
