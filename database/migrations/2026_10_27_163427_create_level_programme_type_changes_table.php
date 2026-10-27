<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A permanent record of every change to a level's programme type: from
     * the console (where changed_by is whoever --by names, since there is no
     * signed-in user) or, later, from the admin screens (user_id set too).
     * The level's code is copied so the record still reads after the level
     * itself is deleted.
     */
    public function up(): void
    {
        Schema::create('level_programme_type_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('level_id')->nullable()->constrained()->nullOnDelete();
            $table->string('level_code');
            $table->string('old_programme_type')->nullable();
            $table->string('new_programme_type')->nullable();
            $table->string('source'); // console | admin
            $table->string('changed_by');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('changed_at');

            $table->index(['school_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('level_programme_type_changes');
    }
};
