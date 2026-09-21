<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per student per session (semester): the state of the student's
     * whole course list - draft, submitted, approved or rejected.
     */
    public function up(): void
    {
        Schema::create('course_registration_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('academic_session_id')->constrained()->cascadeOnDelete();
            $table->string('status')->default('draft'); // draft | submitted | approved | rejected
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();

            // explicit name: the generated one is over MySQL's 64-character limit
            $table->unique(['student_id', 'academic_session_id'], 'course_registration_submissions_student_session_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_registration_submissions');
    }
};
