<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A faculty now teaches one programme section (Degree or Diploma), never
     * both - its departments inherit the programme from it instead of being
     * tagged individually. Nullable so existing faculties keep working until
     * an Admin splits/tags them.
     *
     * The new unique index must be created before the old one is dropped: on
     * MySQL, faculties_school_id_name_unique is the only index covering
     * school_id, so InnoDB relies on it to satisfy the school_id foreign key
     * to schools. Dropping it first leaves that foreign key without a
     * covering index, which MySQL refuses (error 1553).
     */
    public function up(): void
    {
        Schema::table('faculties', function (Blueprint $table) {
            $table->string('programme_type')->nullable()->after('name');
        });

        Schema::table('faculties', function (Blueprint $table) {
            $table->unique(['school_id', 'name', 'programme_type']);
            $table->dropUnique(['school_id', 'name']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('faculties', function (Blueprint $table) {
            $table->unique(['school_id', 'name']);
            $table->dropUnique(['school_id', 'name', 'programme_type']);
        });

        Schema::table('faculties', function (Blueprint $table) {
            $table->dropColumn('programme_type');
        });
    }
};
