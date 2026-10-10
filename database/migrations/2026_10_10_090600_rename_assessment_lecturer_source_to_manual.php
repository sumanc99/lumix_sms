<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * `source` always meant "manually entered" vs "generated from a CBT," not
     * literally the Lecturer role - but it was stored as the string
     * 'lecturer'. Now that Exam Officer (not Lecturer) is the one entering
     * CA/test marks by hand, keeping that stored value would be exactly the
     * kind of stale role reference the client asked to remove.
     */
    public function up(): void
    {
        DB::table('assessments')->where('source', 'lecturer')->update(['source' => 'manual']);
        DB::table('assessment_result_changes')->where('source', 'lecturer')->update(['source' => 'manual']);
    }

    public function down(): void
    {
        DB::table('assessments')->where('source', 'manual')->update(['source' => 'lecturer']);
        DB::table('assessment_result_changes')->where('source', 'manual')->update(['source' => 'lecturer']);
    }
};
