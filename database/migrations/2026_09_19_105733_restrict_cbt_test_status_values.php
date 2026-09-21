<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A CBT moves draft -> pending_review (submitted by the lecturer) -> live
     * (approved by the Exam Officer) -> closed. Only those values are allowed.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            // PostgreSQL cannot change a column to an enum in place: replace its CHECK constraint
            DB::statement('ALTER TABLE cbt_tests DROP CONSTRAINT IF EXISTS cbt_tests_status_check');
            DB::statement("ALTER TABLE cbt_tests ADD CONSTRAINT cbt_tests_status_check CHECK (status IN ('draft', 'pending_review', 'live', 'closed'))");
            DB::statement("ALTER TABLE cbt_tests ALTER COLUMN status SET DEFAULT 'draft'");

            return;
        }

        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->enum('status', ['draft', 'pending_review', 'live', 'closed'])->default('draft')->change();
        });
    }

    public function down(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->string('status')->default('draft')->change();
        });
    }
};
