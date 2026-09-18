<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A matric number is unique per school + faculty + department instead of
     * globally. A student's faculty is always its department's faculty, so
     * students.faculty_id is kept in step by a composite foreign key to
     * departments (id, faculty_id) that cascades when a department moves.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->unique(['id', 'faculty_id']);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->unsignedBigInteger('faculty_id')->nullable()->after('school_id');
        });

        DB::statement('UPDATE students SET faculty_id = (SELECT faculty_id FROM departments WHERE departments.id = students.department_id)');

        Schema::table('students', function (Blueprint $table) {
            $table->unsignedBigInteger('faculty_id')->nullable(false)->change();
            $table->dropUnique(['matric_number']);
            $table->unique(['school_id', 'faculty_id', 'department_id', 'matric_number'], 'students_school_faculty_department_matric_unique');
            $table->foreign(['department_id', 'faculty_id'])
                ->references(['id', 'faculty_id'])
                ->on('departments')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['department_id', 'faculty_id']);
            $table->dropUnique('students_school_faculty_department_matric_unique');
            $table->unique('matric_number');
            $table->dropColumn('faculty_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['id', 'faculty_id']);
        });
    }
};
