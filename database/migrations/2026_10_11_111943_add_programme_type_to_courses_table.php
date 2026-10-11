<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A course belongs to one programme section (Degree or Diploma): a
     * department course or faculty elective takes it from its department or
     * faculty, a school-wide elective (which has neither) has it picked
     * directly. Nullable so existing courses keep working until re-saved.
     */
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->string('programme_type')->nullable()->after('faculty_id');
        });
    }

    public function down(): void
    {
        Schema::table('courses', function (Blueprint $table) {
            $table->dropColumn('programme_type');
        });
    }
};
