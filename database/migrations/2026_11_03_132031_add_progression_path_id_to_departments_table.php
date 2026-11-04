<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The path a department's students follow; empty until an Admin picks
     * one. The composite key keeps it in the department's school, and a path
     * a department still uses cannot be deleted.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->unsignedBigInteger('progression_path_id')->nullable()->after('programme_type');

            $table->foreign(['progression_path_id', 'school_id'])->references(['id', 'school_id'])->on('progression_paths')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropForeign(['progression_path_id', 'school_id']);
            $table->dropColumn('progression_path_id');
        });
    }
};
