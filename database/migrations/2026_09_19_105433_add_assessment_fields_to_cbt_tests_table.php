<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A CBT is explicitly a test or an exam, belongs to one academic session
     * (semester) of its course, may count out of a different maximum than its
     * question total, and goes through Exam Officer review before it is live.
     */
    public function up(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->string('type')->default('test')->after('title'); // test | exam
            $table->foreignId('academic_session_id')->nullable()->after('course_id')->constrained()->cascadeOnDelete();
            $table->decimal('max_score', 8, 2)->nullable()->after('duration_minutes');
            $table->foreignId('validated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('validated_at')->nullable();
            $table->text('review_note')->nullable();
        });

        // Existing tests (if any) go to their school's current session; ones that cannot be placed are dropped.
        DB::statement('UPDATE cbt_tests SET academic_session_id = (
            SELECT academic_sessions.id FROM academic_sessions
            JOIN courses ON courses.school_id = academic_sessions.school_id
            WHERE courses.id = cbt_tests.course_id AND academic_sessions.is_current = true
            LIMIT 1
        )');
        DB::table('cbt_tests')->whereNull('academic_session_id')->delete();

        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->foreignId('academic_session_id')->nullable(false)->change();
            $table->string('type')->default(null)->change(); // no default: the creator must choose
            $table->string('status')->default('draft')->change(); // draft | pending_review | live | closed

            // targets for the assessment's composite keys
            $table->unique(['id', 'course_id', 'academic_session_id']);
            $table->unique(['id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->dropUnique(['id', 'type']);
            $table->dropUnique(['id', 'course_id', 'academic_session_id']);
            $table->dropConstrainedForeignId('validated_by');
            $table->dropColumn(['type', 'max_score', 'validated_at', 'review_note']);
            $table->dropConstrainedForeignId('academic_session_id');
        });
    }
};
