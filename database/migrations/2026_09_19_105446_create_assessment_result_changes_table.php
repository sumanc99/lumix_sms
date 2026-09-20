<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Append-only history of every score a result has held, so a re-upload or
     * a CBT regrade never loses what was there before.
     */
    public function up(): void
    {
        Schema::create('assessment_result_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_result_id')->constrained()->cascadeOnDelete();
            $table->decimal('old_score', 8, 2)->nullable();
            $table->decimal('new_score', 8, 2)->nullable();
            $table->string('source'); // lecturer | cbt
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assessment_import_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cbt_attempt_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('changed_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_result_changes');
    }
};
