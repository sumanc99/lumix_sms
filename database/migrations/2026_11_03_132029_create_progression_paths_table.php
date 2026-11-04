<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A progression path is the ordered list of levels a department's
     * students move through (e.g. 100L -> 500L, or D1 -> D3), built by hand,
     * never guessed from the levels. Its levels must all be of the path's
     * programme type, at continuous positions from 1, with exactly one final
     * level (the last). Levels are referenced by code within the school, like
     * students and courses; the composite keys keep everything in one school
     * and stop a level used by a path from being deleted.
     */
    public function up(): void
    {
        Schema::create('progression_paths', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('programme_type'); // degree | diploma
            $table->unsignedTinyInteger('semesters_per_year')->default(2);
            $table->timestamps();

            $table->unique(['school_id', 'name']);
            $table->unique(['id', 'school_id']);
        });

        Schema::create('progression_path_levels', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('progression_path_id');
            $table->string('level_code');
            $table->unsignedSmallInteger('position');
            $table->boolean('is_final')->default(false);
            $table->timestamps();

            $table->unique(['progression_path_id', 'level_code']);
            $table->unique(['progression_path_id', 'position']);

            $table->foreign(['progression_path_id', 'school_id'])->references(['id', 'school_id'])->on('progression_paths')->cascadeOnDelete();
            $table->foreign(['school_id', 'level_code'])->references(['school_id', 'code'])->on('levels')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('progression_path_levels');
        Schema::dropIfExists('progression_paths');
    }
};
