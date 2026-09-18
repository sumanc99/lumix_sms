<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One academic session row is one semester. Courses are matched to it by
     * this value (first | second).
     */
    public function up(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->string('semester')->nullable()->after('name');
        });

        DB::table('academic_sessions')->where('name', 'like', '%First%')->update(['semester' => 'first']);
        DB::table('academic_sessions')->where('name', 'like', '%Second%')->update(['semester' => 'second']);
    }

    public function down(): void
    {
        Schema::table('academic_sessions', function (Blueprint $table) {
            $table->dropColumn('semester');
        });
    }
};
