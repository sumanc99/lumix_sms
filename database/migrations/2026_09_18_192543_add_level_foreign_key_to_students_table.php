<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A student's level must be one of the levels of the student's own school:
     * (students.school_id, students.level) -> (levels.school_id, levels.code).
     * A NULL level is not checked, so students without a level stay valid.
     */
    public function up(): void
    {
        $this->repairExistingLevels();

        Schema::table('students', function (Blueprint $table) {
            $table->foreign(['school_id', 'level'])
                ->references(['school_id', 'code'])
                ->on('levels')
                ->noActionOnDelete()
                ->cascadeOnUpdate();
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropForeign(['school_id', 'level']);
        });
    }

    /**
     * Makes existing student levels satisfy the new constraint without losing
     * data: blanks become NULL, "300" becomes "300L" where that level exists,
     * and any remaining unknown value gets a level created for its school.
     */
    private function repairExistingLevels(): void
    {
        DB::table('students')->where('level', '')->update(['level' => null]);

        $now = now();

        $used = DB::table('students')->whereNotNull('level')->distinct()->get(['school_id', 'level']);

        foreach ($used as $row) {
            $exists = fn (string $code): bool => DB::table('levels')
                ->where('school_id', $row->school_id)
                ->where('code', $code)
                ->exists();

            if ($exists($row->level)) {
                continue;
            }

            if ($exists($row->level.'L')) {
                DB::table('students')
                    ->where('school_id', $row->school_id)
                    ->where('level', $row->level)
                    ->update(['level' => $row->level.'L']);

                continue;
            }

            DB::table('levels')->insert([
                'school_id' => $row->school_id,
                'code' => $row->level,
                'name' => $row->level,
                'sort_order' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
