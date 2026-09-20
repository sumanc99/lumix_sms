<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-CBT rules for taking it. A NULL violation limit uses the default for
     * the CBT's type (3 for a test, 2 for an exam).
     */
    public function up(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->unsignedTinyInteger('violation_limit')->nullable();
            $table->unsignedSmallInteger('sync_grace_seconds')->default(90);
            $table->boolean('shuffle_questions')->default(false);
            $table->boolean('shuffle_options')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->dropColumn(['violation_limit', 'sync_grace_seconds', 'shuffle_questions', 'shuffle_options']);
        });
    }
};
