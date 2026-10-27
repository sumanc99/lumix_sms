<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A level's programme section (degree | diploma), so Degree and Diploma
     * levels are never ranked against each other. Nullable for now: existing
     * levels are filled in explicitly with lumix:set-level-programme-types,
     * and a later migration makes it required once none is left empty.
     */
    public function up(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->string('programme_type')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->dropColumn('programme_type');
        });
    }
};
