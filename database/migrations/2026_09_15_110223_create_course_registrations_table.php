<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_registrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();

            // required: the unique index below relies on it never being null,
            // since NULL != NULL would otherwise let duplicate registrations through
            $table->foreignId('academic_session_id')->constrained()->cascadeOnDelete();

            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();

            $table->timestamps();

            // explicit name: the generated one is over MySQL's 64-character limit
            $table->unique(['student_id', 'course_id', 'academic_session_id'], 'course_registrations_student_course_session_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_registrations');
    }
};
