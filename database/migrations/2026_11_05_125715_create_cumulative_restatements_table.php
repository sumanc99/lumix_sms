<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * When something earlier in a student's record changes (an earlier
     * semester compiled again, their opening balance, a course link or a
     * course equivalence), the cumulative figures of their later semesters
     * are worked out again with each semester's own frozen rules. Only
     * cumulative figures change, never a semester's own GPA; each change is
     * kept here, old and new side by side.
     */
    public function up(): void
    {
        Schema::create('cumulative_restatements', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('semester_result_id');
            $table->string('cause'); // recompiled | opening_balance | equivalence
            $table->foreignId('result_compilation_id')->nullable()->constrained()->nullOnDelete(); // the batch compiled again, when that was the cause
            $table->string('note')->nullable();
            $table->unsignedInteger('old_ctcr');
            $table->unsignedInteger('old_ctce');
            $table->decimal('old_ctgp', 9, 2);
            $table->decimal('old_cgpa', 4, 2)->nullable();
            $table->unsignedInteger('new_ctcr');
            $table->unsignedInteger('new_ctce');
            $table->decimal('new_ctgp', 9, 2);
            $table->decimal('new_cgpa', 4, 2)->nullable();
            $table->string('by');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('restated_at');

            $table->foreign(['semester_result_id', 'school_id'])->references(['id', 'school_id'])->on('semester_results')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cumulative_restatements');
    }
};
