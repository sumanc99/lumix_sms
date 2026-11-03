<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row each time a student's level is set or changed, written by
     * StudentObserver. The composite key keeps the row in the student's own
     * school. promotion_decision_id is filled in by promotions later; its
     * table does not exist yet, so it has no foreign key for now.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unique(['id', 'school_id']);
        });

        Schema::create('student_level_histories', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id');
            $table->string('from_level_code')->nullable();
            $table->string('to_level_code')->nullable();
            $table->string('academic_year')->nullable();
            $table->unsignedBigInteger('promotion_decision_id')->nullable();
            $table->string('changed_by');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason')->nullable();
            $table->timestamp('changed_at');

            $table->index(['student_id', 'changed_at']);
            $table->foreign(['student_id', 'school_id'])->references(['id', 'school_id'])->on('students')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_level_histories');

        Schema::table('students', function (Blueprint $table) {
            $table->dropUnique(['id', 'school_id']);
        });
    }
};
