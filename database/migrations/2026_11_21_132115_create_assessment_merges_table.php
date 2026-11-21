<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two assessments of one course and semester joined into one (e.g. a CBT
     * and the assessment created for students who came after it closed). The
     * merged assessment's marks move into the kept one and it is deleted, so
     * this keeps what it was: its title, type, maximum and CBT, which marks
     * moved, which were converted to the kept maximum, and the lower marks
     * dropped for students marked in both (who keep the higher). A CBT whose
     * assessment was merged points at the assessment holding its marks.
     */
    public function up(): void
    {
        Schema::create('assessment_merges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_id')->nullable()->constrained()->nullOnDelete(); // the one kept
            $table->string('merged_title');
            $table->string('merged_type');
            $table->decimal('merged_max_score', 8, 2);
            $table->foreignId('merged_cbt_test_id')->nullable()->constrained('cbt_tests')->nullOnDelete();
            $table->decimal('kept_max_score', 8, 2);
            $table->json('moved_result_ids');
            $table->unsignedInteger('converted_count')->default(0);
            $table->json('dropped_marks')->nullable(); // [{student_id, score, from}] the lower of a student's two marks
            $table->text('reason');
            $table->foreignId('merged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('cbt_tests', function (Blueprint $table) {
            // no foreign key: on SQLite adding one rebuilds the table and drops its status check
            $table->unsignedBigInteger('merged_into_assessment_id')->nullable()->after('max_score')->index();
        });
    }

    public function down(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->dropIndex(['merged_into_assessment_id']);
            $table->dropColumn('merged_into_assessment_id');
        });

        Schema::dropIfExists('assessment_merges');
    }
};
