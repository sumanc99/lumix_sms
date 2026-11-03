<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where a student started (level code and academic year, e.g. "2023/2024")
     * and whether they are still studying. Entry fields stay empty for
     * existing students until someone fills them in - never guessed from the
     * current level. Every existing student starts as active.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('entry_level_code')->nullable()->after('level');
            $table->string('entry_academic_year')->nullable()->after('entry_level_code');
            $table->string('academic_status')->default('active')->after('entry_academic_year'); // active | graduated | withdrawn
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['entry_level_code', 'entry_academic_year', 'academic_status']);
        });
    }
};
