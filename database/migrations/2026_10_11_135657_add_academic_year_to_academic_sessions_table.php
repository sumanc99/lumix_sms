<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Links a First Semester session to its Second Semester sibling: two
     * sessions of the same school and academic_year are the two halves of
     * one academic year. Nullable so existing sessions keep working until
     * tagged; backfilled here from the "YYYY/YYYY" prefix of their name
     * where one is found, since that's the convention every session so far
     * was named with.
     */
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->string('academic_year')->nullable()->after('name');
        });

        $this->backfillFromName();

        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->unique(['school_id', 'academic_year', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->dropUnique(['school_id', 'academic_year', 'semester']);
            $table->dropColumn('academic_year');
        });
    }

    private function backfillFromName(): void
    {
        foreach (DB::table('academic_sessions')->get(['id', 'name']) as $session) {
            if (preg_match('/^(\d{4}\/\d{4})\b/', $session->name, $matches)) {
                DB::table('academic_sessions')->where('id', $session->id)->update(['academic_year' => $matches[1]]);
            }
        }
    }
};
