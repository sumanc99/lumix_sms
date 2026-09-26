<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A department teaches one programme (Diploma or Degree), never both.
     * Nullable so existing departments keep working until an Admin tags them.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->string('programme_type')->nullable()->after('code');
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn('programme_type');
        });
    }
};
