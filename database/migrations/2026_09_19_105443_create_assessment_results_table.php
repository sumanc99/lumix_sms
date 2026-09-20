<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One mark per student per assessment. It hangs off the student's
     * approved course registration (student + course + session), and composite
     * keys make it impossible to attach a mark to a student, course or session
     * other than the registration's and the assessment's. The source is the
     * assessment's; the columns below say which import or CBT attempt it came from.
     */
    public function up(): void
    {
        Schema::table('course_registrations', function (Blueprint $table) {
            $table->unique(['id', 'student_id']);
            $table->unique(['id', 'course_id', 'academic_session_id']);
        });

        Schema::create('assessment_results', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('assessment_id');
            $table->unsignedBigInteger('course_registration_id');
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('academic_session_id');
            $table->decimal('score', 8, 2)->nullable();
            $table->string('status')->default('recorded'); // recorded | absent
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete(); // empty for CBT marks
            $table->foreignId('cbt_attempt_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('assessment_import_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('recorded_at');
            $table->timestamps();

            $table->unique(['assessment_id', 'student_id']);

            $table->foreign(['assessment_id', 'course_id', 'academic_session_id'])->references(['id', 'course_id', 'academic_session_id'])->on('assessments')->cascadeOnDelete();
            $table->foreign(['course_registration_id', 'student_id'])->references(['id', 'student_id'])->on('course_registrations')->cascadeOnDelete();
            $table->foreign(['course_registration_id', 'course_id', 'academic_session_id'])->references(['id', 'course_id', 'academic_session_id'])->on('course_registrations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assessment_results');

        Schema::table('course_registrations', function (Blueprint $table) {
            $table->dropUnique(['id', 'course_id', 'academic_session_id']);
            $table->dropUnique(['id', 'student_id']);
        });
    }
};
