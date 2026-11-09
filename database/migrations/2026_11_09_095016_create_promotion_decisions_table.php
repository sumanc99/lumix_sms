<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What the promotion rules recommend for a student at the end of an
     * academic year, worked out once every semester of the year is finalized,
     * and what was decided and applied. One current decision per student and
     * year: is_current is true for it and null once superseded (a unique
     * index ignores nulls), so superseded ones stay as history with the
     * status they had then. A decision is
     * superseded, never edited, when the results it was worked out from
     * change; an applied one is never undone. outcomes keeps, for each outcome
     * the rules have, where it moves the student, so an override can be
     * applied the same way. Level-history rows written by applying a decision
     * point back to it.
     */
    public function up(): void
    {
        Schema::create('promotion_decisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->string('academic_year');
            $table->unsignedBigInteger('department_id');
            $table->string('level_code');
            $table->boolean('is_final_level');
            $table->foreignId('result_policy_version_id')->constrained()->restrictOnDelete();
            $table->boolean('is_current')->nullable()->default(true); // true, or null once superseded
            $table->string('status')->default('recommended'); // recommended | approved | rejected | applied (kept when superseded)
            $table->string('recommended_outcome');
            $table->string('recommended_movement'); // next | stay | none | graduate | final_stay
            $table->string('recommended_status')->nullable(); // academic status the matched rule sets
            $table->unsignedSmallInteger('rule_number');
            $table->json('criteria_report');
            $table->json('facts');
            $table->json('outcomes'); // outcome => [level_movement, sets_academic_status], from the rules
            $table->json('warnings');
            $table->string('final_outcome')->nullable();
            $table->string('final_movement')->nullable();
            $table->string('final_status')->nullable();
            $table->text('override_reason')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('evaluated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('evaluated_at');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('applied_at')->nullable();
            $table->foreignId('supersedes_id')->nullable()->constrained('promotion_decisions')->nullOnDelete();
            $table->timestamp('superseded_at')->nullable();
            $table->timestamps();

            $table->unique(['student_id', 'academic_year', 'is_current'], 'promotion_decisions_current_unique');
            $table->unique(['id', 'school_id']);
            $table->index(['school_id', 'academic_year', 'department_id', 'level_code'], 'promotion_decisions_class_index');
            $table->foreign(['student_id', 'school_id'])->references(['id', 'school_id'])->on('students')->restrictOnDelete();
            $table->foreign(['department_id', 'school_id'])->references(['id', 'school_id'])->on('departments')->restrictOnDelete();
        });

        Schema::table('student_level_histories', function (Blueprint $table) {
            $table->foreign('promotion_decision_id')->references('id')->on('promotion_decisions')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_level_histories', function (Blueprint $table) {
            $table->dropForeign(['promotion_decision_id']);
        });

        Schema::dropIfExists('promotion_decisions');
    }
};
