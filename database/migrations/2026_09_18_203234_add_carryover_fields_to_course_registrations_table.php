<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Carryover support. The two level codes are snapshots taken at
     * registration time, so a later promotion or a course being re-levelled
     * cannot rewrite history when results are compiled.
     */
    public function up(): void
    {
        Schema::table('course_registrations', function (Blueprint $table) {
            $table->boolean('is_carryover')->default(false)->after('academic_session_id');
            $table->string('student_level_code')->nullable()->after('is_carryover');
            $table->string('course_level_code')->nullable()->after('student_level_code');
            $table->string('source')->default('self')->after('course_level_code'); // allocated | self
        });
    }

    public function down(): void
    {
        Schema::table('course_registrations', function (Blueprint $table) {
            $table->dropColumn(['is_carryover', 'student_level_code', 'course_level_code', 'source']);
        });
    }
};
