<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The CBT workflow drops its review hand-off (it existed to separate a
     * Lecturer-author from an Exam-Officer-reviewer, which no longer
     * applies): draft -> live -> closed, no pending_review step. Any CBT
     * currently waiting on review goes back to draft rather than being
     * silently published, so nothing goes live without a School Admin or
     * Exam Officer explicitly publishing it.
     */
    public function up(): void
    {
        DB::table('cbt_tests')->where('status', 'pending_review')->update(['status' => 'draft']);

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cbt_tests DROP CONSTRAINT IF EXISTS cbt_tests_status_check');
            DB::statement("ALTER TABLE cbt_tests ADD CONSTRAINT cbt_tests_status_check CHECK (status IN ('draft', 'live', 'closed'))");
            DB::statement("ALTER TABLE cbt_tests ALTER COLUMN status SET DEFAULT 'draft'");

            return;
        }

        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->enum('status', ['draft', 'live', 'closed'])->default('draft')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE cbt_tests DROP CONSTRAINT IF EXISTS cbt_tests_status_check');
            DB::statement("ALTER TABLE cbt_tests ADD CONSTRAINT cbt_tests_status_check CHECK (status IN ('draft', 'pending_review', 'live', 'closed'))");

            return;
        }

        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->enum('status', ['draft', 'pending_review', 'live', 'closed'])->default('draft')->change();
        });
    }
};
