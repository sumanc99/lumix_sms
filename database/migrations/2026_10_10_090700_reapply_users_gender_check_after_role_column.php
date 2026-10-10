<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adding the role column and then changing its nullability rebuilds the
     * users table on SQLite, which drops the gender CHECK constraint (the
     * same quirk documented in add_school_and_department_to_users_table). It
     * is only lost on SQLite - MySQL and PostgreSQL never rebuild the table
     * for a plain column add/change.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->enum('gender', ['male', 'female'])->nullable()->change();
        });
    }

    public function down(): void
    {
        // nothing to undo: the previous state is the same restriction
    }
};
