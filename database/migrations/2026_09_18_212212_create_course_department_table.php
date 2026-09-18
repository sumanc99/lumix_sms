<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which departments may take a shared elective. One course row, many
     * departments - the elective is never duplicated per department. The
     * course and the department must be in the same school.
     */
    public function up(): void
    {
        Schema::create('course_department', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('school_id');
            $table->timestamps();

            $table->unique(['course_id', 'department_id']);

            $table->foreign(['course_id', 'school_id'])
                ->references(['id', 'school_id'])
                ->on('courses')
                ->cascadeOnDelete();

            $table->foreign(['department_id', 'school_id'])
                ->references(['id', 'school_id'])
                ->on('departments')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_department');
    }
};
