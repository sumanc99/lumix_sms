<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Requested changes to scores, decided as a batch (one reason, one
     * decision): a correction fixes one recorded mark; a moderation adds or
     * takes marks from course totals, without touching the marks, and is
     * applied when results are compiled. Each item keeps the course total and
     * grade before and after, and whether it turns a fail into a pass, which
     * needs a second person to approve unless the school allows one person to
     * (then the batch is marked self_approved). Items point at the course
     * registration, which outlives a recompile. A correction's mark change is
     * written to the mark's own history with source "correction".
     */
    public function up(): void
    {
        Schema::create('score_adjustment_batches', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('course_id');
            $table->string('kind'); // correction | moderation
            $table->text('reason');
            $table->string('status')->default('pending'); // pending | approved | rejected
            $table->boolean('crosses_pass_threshold')->default(false);
            $table->boolean('self_approved')->default(false);
            $table->text('self_approval_reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('requested_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();

            $table->unique(['id', 'school_id']);
            $table->index(['school_id', 'status']);
            $table->foreign(['academic_session_id', 'school_id'])->references(['id', 'school_id'])->on('academic_sessions')->restrictOnDelete();
            $table->foreign(['course_id', 'school_id'])->references(['id', 'school_id'])->on('courses')->restrictOnDelete();
        });

        Schema::create('score_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('score_adjustment_batch_id');
            $table->foreignId('course_registration_id')->constrained()->restrictOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('assessment_id')->nullable()->constrained()->restrictOnDelete(); // corrections only
            $table->decimal('original_score', 6, 2)->nullable(); // correction: the mark (null if none); moderation: null
            $table->decimal('new_score', 6, 2)->nullable();
            $table->decimal('delta', 6, 2);
            $table->decimal('original_total', 6, 2);
            $table->decimal('new_total', 6, 2);
            $table->string('original_grade');
            $table->string('new_grade');
            $table->boolean('crosses_pass_threshold');
            $table->timestamps();

            $table->foreign(['score_adjustment_batch_id', 'school_id'])->references(['id', 'school_id'])->on('score_adjustment_batches')->cascadeOnDelete();
        });

        Schema::table('course_results', function (Blueprint $table) {
            $table->decimal('moderation', 6, 2)->default(0)->after('total_score'); // approved moderations, already inside total_score
        });

        Schema::table('assessment_result_changes', function (Blueprint $table) {
            $table->foreignId('score_adjustment_id')->nullable()->after('cbt_attempt_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('assessment_result_changes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('score_adjustment_id');
        });

        Schema::table('course_results', function (Blueprint $table) {
            $table->dropColumn('moderation');
        });

        Schema::dropIfExists('score_adjustments');
        Schema::dropIfExists('score_adjustment_batches');
    }
};
