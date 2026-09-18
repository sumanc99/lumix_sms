<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A course belongs to one of its school's levels (same composite key
     * students use), is offered in a semester, and is core or elective.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('level_code')->nullable()->after('department_id');
            $table->string('semester')->nullable()->after('level_code'); // first | second
            $table->boolean('is_elective')->default(false)->after('credit_units');
        });

        $this->backfillLevelsFromCourseCodes();

        Schema::table('courses', function (Blueprint $table) {
            $table->foreign(['school_id', 'level_code'])
                ->references(['school_id', 'code'])
                ->on('levels')
                ->noActionOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropForeign(['school_id', 'level_code']);
            $table->dropColumn(['level_code', 'semester', 'is_elective']);
        });
    }

    /**
     * Existing courses get a level from the first digit of their code
     * (CSC301 -> 300L) when that level exists for the school.
     */
    private function backfillLevelsFromCourseCodes(): void
    {
        foreach (DB::table('courses')->get(['id', 'school_id', 'code']) as $course) {
            if (! preg_match('/(\d)\d{2}/', $course->code, $matches)) {
                continue;
            }

            $levelCode = $matches[1].'00L';

            $exists = DB::table('levels')
                ->where('school_id', $course->school_id)
                ->where('code', $levelCode)
                ->exists();

            if ($exists) {
                DB::table('courses')->where('id', $course->id)->update(['level_code' => $levelCode]);
            }
        }
    }
};
