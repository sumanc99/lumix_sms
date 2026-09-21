<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A lecturer is assigned to a course for one session (semester), so past
     * sessions keep who taught them. Existing assignments move to their
     * school's current session; any that cannot be placed are dropped.
     */
    public function up(): void
    {
        Schema::table('course_user', function (Blueprint $table) {
            $table->foreignId('academic_session_id')->nullable()->after('user_id')->constrained()->cascadeOnDelete();
        });

        DB::statement('UPDATE course_user SET academic_session_id = (
            SELECT academic_sessions.id FROM academic_sessions
            JOIN courses ON courses.school_id = academic_sessions.school_id
            WHERE courses.id = course_user.course_id AND academic_sessions.is_current = true
            LIMIT 1
        )');

        DB::table('course_user')->whereNull('academic_session_id')->delete();

        Schema::table('course_user', function (Blueprint $table) {
            $table->foreignId('academic_session_id')->nullable(false)->change();
            // add the new unique first: MySQL will not drop an index a foreign key still relies on
            $table->unique(['course_id', 'user_id', 'academic_session_id']);
            $table->dropUnique(['course_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('course_user', function (Blueprint $table) {
            $table->unique(['course_id', 'user_id']);
            $table->dropUnique(['course_id', 'user_id', 'academic_session_id']);
            $table->dropConstrainedForeignId('academic_session_id');
        });
    }
};
