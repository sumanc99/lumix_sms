<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A school cannot have two levels with the same display name; different
     * schools can.
     */
    public function up(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->unique(['school_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->dropUnique(['school_id', 'name']);
        });
    }
};
