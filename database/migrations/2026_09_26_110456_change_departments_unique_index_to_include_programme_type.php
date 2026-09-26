<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A school can now have two departments with the same name as long as
     * they teach different programmes, e.g. "Computer Science" (Degree) and
     * "Computer Science" (Diploma).
     *
     * The new index must be created before the old one is dropped: on MySQL,
     * departments_school_id_name_unique is the only index covering school_id,
     * so InnoDB relies on it to satisfy the school_id foreign key to schools.
     * Dropping it first leaves that foreign key without a covering index,
     * which MySQL refuses (error 1553) - SQLite has no such requirement,
     * which is why the original (drop-then-add) order only failed on MySQL.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->unique(['school_id', 'name', 'programme_type']);
            $table->dropUnique(['school_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->unique(['school_id', 'name']);
            $table->dropUnique(['school_id', 'name', 'programme_type']);
        });
    }
};
