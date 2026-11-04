<?php

use App\Actions\FindLevelsWithoutProgrammeType;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Every level must now say whether it is Degree or Diploma. Refuses to
     * run, changing nothing, while any school still has a level without one
     * (the error lists them); fill those in with lumix:set-level-programme-types.
     */
    public function up(): void
    {
        app(FindLevelsWithoutProgrammeType::class)->ensureNone();

        Schema::table('levels', function (Blueprint $table) {
            $table->string('programme_type')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->string('programme_type')->nullable()->change();
        });
    }
};
