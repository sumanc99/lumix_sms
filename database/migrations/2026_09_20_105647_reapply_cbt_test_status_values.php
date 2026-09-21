<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adding a foreign key column to cbt_tests rebuilds the table on SQLite and
     * drops the status restriction, so it is applied again here.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            return; // only SQLite drops the restriction when it rebuilds the table
        }

        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->enum('status', ['draft', 'pending_review', 'live', 'closed'])->default('draft')->change();
        });
    }

    public function down(): void
    {
        // nothing to undo: the previous state is the same restriction
    }
};
