<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Lecturer role is gone, and with it the only thing course_user
     * (course <-> teaching-staff assignment) was for. CA/test marks are now
     * owned by the Exam Officer (school/department-wide), not an assigned
     * teacher per course, so there is nothing left to migrate out of this
     * table before dropping it.
     */
    public function up(): void
    {
        Schema::dropIfExists('course_user');
    }

    public function down(): void
    {
        // Irreversible: the course-teaching-assignment concept is not coming back.
    }
};
