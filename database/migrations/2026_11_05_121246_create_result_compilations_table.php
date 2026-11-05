<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Compiled results. A batch is one session's results for one department
     * and level, worked out with a frozen copy of the policy in force (kept
     * with its hash). Each student in it has a semester result (the
     * semester's totals and GPA, and the cumulative totals and CGPA up to
     * then) and a course result per approved registration, which copies what
     * the course was (code, title, units...) so results read the same if the
     * course changes later. A registration with a result can't be deleted.
     * semester_order (start year × 10 + semester) orders a student's record.
     * Every step on a batch is kept in result_compilation_events.
     */
    public function up(): void
    {
        Schema::create('result_compilations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedBigInteger('department_id');
            $table->string('level_code');
            $table->unsignedInteger('semester_order');
            $table->foreignId('result_policy_version_id')->constrained()->restrictOnDelete();
            $table->json('policy_snapshot');
            $table->string('policy_hash', 64);
            $table->string('status')->default('compiled'); // compiled | submitted | approved | finalized | reopened | discarded
            $table->boolean('is_stale')->default(false);
            $table->foreignId('compiled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('compiled_at')->nullable();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();

            $table->unique(['academic_session_id', 'department_id', 'level_code'], 'result_compilations_batch_unique');
            $table->unique(['id', 'school_id']);
            $table->foreign(['academic_session_id', 'school_id'])->references(['id', 'school_id'])->on('academic_sessions')->restrictOnDelete();
            $table->foreign(['department_id', 'school_id'])->references(['id', 'school_id'])->on('departments')->restrictOnDelete();
        });

        Schema::create('result_compilation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('result_compilation_id')->constrained()->cascadeOnDelete();
            $table->string('event'); // compiled | recompiled | submitted | approved | finalized | discarded | reopened | marked_stale
            $table->string('by');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('note')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('happened_at');
        });

        Schema::create('semester_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('result_compilation_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->unsignedInteger('semester_order');
            $table->string('level_code');
            $table->unsignedInteger('tcr');
            $table->unsignedInteger('tce');
            $table->unsignedInteger('tcf');
            $table->decimal('tgp', 8, 2);
            $table->decimal('gpa', 4, 2)->nullable();
            $table->unsignedInteger('ctcr');
            $table->unsignedInteger('ctce');
            $table->decimal('ctgp', 9, 2);
            $table->decimal('cgpa', 4, 2)->nullable();
            $table->string('standing')->nullable();
            $table->boolean('is_incomplete')->default(false);
            $table->timestamps();

            $table->unique(['student_id', 'academic_session_id']);
            $table->unique(['id', 'school_id']);
            $table->index(['student_id', 'semester_order']);
            $table->foreign(['result_compilation_id', 'school_id'])->references(['id', 'school_id'])->on('result_compilations')->cascadeOnDelete();
            $table->foreign(['student_id', 'school_id'])->references(['id', 'school_id'])->on('students')->restrictOnDelete();
        });

        Schema::create('course_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('semester_result_id');
            $table->foreignId('course_registration_id')->unique()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('student_id');
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('semester_order');
            $table->string('repeat_key');
            $table->string('course_code');
            $table->string('course_title');
            $table->string('department_name')->nullable();
            $table->string('course_level_code')->nullable();
            $table->boolean('is_elective');
            $table->boolean('is_carryover');
            $table->unsignedSmallInteger('credit_units');
            $table->decimal('total_score', 6, 2);
            $table->decimal('rounded_score', 6, 2);
            $table->string('grade');
            $table->decimal('grade_point', 4, 2);
            $table->boolean('is_pass');
            $table->unsignedSmallInteger('missing_marks')->default(0); // counted as 0 under the "fail" policy
            $table->timestamps();

            $table->index(['student_id', 'semester_order']);
            $table->foreign(['semester_result_id', 'school_id'])->references(['id', 'school_id'])->on('semester_results')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_results');
        Schema::dropIfExists('semester_results');
        Schema::dropIfExists('result_compilation_events');
        Schema::dropIfExists('result_compilations');
    }
};
