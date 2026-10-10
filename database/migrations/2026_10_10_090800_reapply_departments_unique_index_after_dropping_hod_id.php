<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dropping the hod_id foreign key rebuilds the departments table on
     * SQLite, which drops the (school_id, name, programme_type) unique index
     * along with it. It is only lost on SQLite - MySQL and PostgreSQL drop a
     * foreign key in place and keep every other index.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        // Whether the rebuild actually drops the index seems to depend on the
        // database's own history, not just the driver - so check first rather
        // than assume it needs reapplying.
        $hasIndex = collect(Schema::getIndexes('departments'))
            ->contains(fn (array $index): bool => $index['columns'] === ['school_id', 'name', 'programme_type']);

        if ($hasIndex) {
            return;
        }

        Schema::table('departments', function (Blueprint $table) {
            $table->unique(['school_id', 'name', 'programme_type']);
        });
    }

    public function down(): void
    {
        // nothing to undo: the previous state is the same restriction
    }
};
