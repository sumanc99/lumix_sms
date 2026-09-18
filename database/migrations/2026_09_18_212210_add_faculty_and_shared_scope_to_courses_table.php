<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A course is one of three kinds, told apart by which parent it has:
     *   department course  - department_id (and its faculty_id) set
     *   faculty elective   - faculty_id set, department_id null
     *   school-wide elective - both null
     * Every parent must belong to the course's own school, enforced by
     * composite keys.
     */
    public function up(): void
    {
        // Targets for the composite keys below.
        Schema::table('faculties', function (Blueprint $table) {
            $table->unique(['id', 'school_id']);
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->unique(['id', 'school_id']);
        });

        Schema::table('courses', function (Blueprint $table) {
            $table->unsignedBigInteger('faculty_id')->nullable()->after('school_id');
            $table->unsignedBigInteger('department_id')->nullable()->change();
        });

        DB::statement('UPDATE courses SET faculty_id = (SELECT faculty_id FROM departments WHERE departments.id = courses.department_id)');

        Schema::table('courses', function (Blueprint $table) {
            $table->unique(['id', 'school_id']);

            $table->foreign(['faculty_id', 'school_id'])
                ->references(['id', 'school_id'])
                ->on('faculties')
                ->cascadeOnDelete();

            $table->foreign(['department_id', 'school_id'])
                ->references(['id', 'school_id'])
                ->on('departments')
                ->cascadeOnDelete();

            // a department course's faculty is always its department's faculty
            $table->foreign(['department_id', 'faculty_id'])
                ->references(['id', 'faculty_id'])
                ->on('departments')
                ->cascadeOnUpdate()
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropForeign(['department_id', 'faculty_id']);
            $table->dropForeign(['department_id', 'school_id']);
            $table->dropForeign(['faculty_id', 'school_id']);
            $table->dropUnique(['id', 'school_id']);
            $table->dropColumn('faculty_id');
        });

        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['id', 'school_id']);
        });

        Schema::table('faculties', function (Blueprint $table) {
            $table->dropUnique(['id', 'school_id']);
        });
    }
};
