<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What is being marked: one row per course, session (semester) and
     * assessment, whether a CA test, a lecturer-recorded exam or a CBT. The
     * semester comes from the session and the level from the course, so
     * neither is repeated here. Composite keys keep the course and session
     * in the same school, and a CBT assessment in step with its CBT.
     */
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->unique(['id', 'school_id']);
        });

        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->string('title');
            $table->string('type'); // test | exam
            $table->string('source'); // lecturer | cbt
            $table->decimal('max_score', 8, 2);
            $table->string('status')->default('open'); // open | finalized
            $table->unsignedBigInteger('cbt_test_id')->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamps();

            $table->unique(['course_id', 'academic_session_id', 'title']);
            $table->unique(['id', 'course_id', 'academic_session_id']); // target for result keys

            $table->foreign(['course_id', 'school_id'])->references(['id', 'school_id'])->on('courses')->cascadeOnDelete();
            $table->foreign(['academic_session_id', 'school_id'])->references(['id', 'school_id'])->on('academic_sessions')->cascadeOnDelete();
            $table->foreign(['cbt_test_id', 'course_id', 'academic_session_id'])->references(['id', 'course_id', 'academic_session_id'])->on('cbt_tests')->cascadeOnDelete();
            $table->foreign(['cbt_test_id', 'type'])->references(['id', 'type'])->on('cbt_tests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessments');

        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->dropUnique(['id', 'school_id']);
        });
    }
};
