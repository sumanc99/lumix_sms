<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adds the columns the CBT rework needs on top of the existing lifecycle
     * columns - no new tables, since the existing cascade/null-on-delete FK
     * graph on cbt_questions/cbt_options/cbt_attempts/cbt_answers/
     * cbt_attempt_events already makes cleanup safe without one.
     */
    public function up(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->string('pin', 6)->nullable()->after('status');
            $table->timestamp('pin_last_generated_at')->nullable()->after('pin');
            $table->string('report_path')->nullable()->after('reopened_by');
            $table->timestamp('report_generated_at')->nullable()->after('report_path');
            $table->timestamp('data_purged_at')->nullable()->after('report_generated_at');
        });

        Schema::table('cbt_attempts', function (Blueprint $table) {
            $table->unsignedSmallInteger('attempt_number')->default(1)->after('seed');
        });
    }

    public function down(): void
    {
        Schema::table('cbt_attempts', function (Blueprint $table) {
            $table->dropColumn('attempt_number');
        });

        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->dropColumn(['pin', 'pin_last_generated_at', 'report_path', 'report_generated_at', 'data_purged_at']);
        });
    }
};
