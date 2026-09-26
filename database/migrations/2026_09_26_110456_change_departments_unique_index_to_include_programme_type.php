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
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['school_id', 'name']);
            $table->unique(['school_id', 'name', 'programme_type']);
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropUnique(['school_id', 'name', 'programme_type']);
            $table->unique(['school_id', 'name']);
        });
    }
};
