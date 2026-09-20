<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A CBT moves draft -> pending_review (submitted by the lecturer) -> live
     * (approved by the Exam Officer) -> closed. Only those values are allowed.
     */
    public function up(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->enum('status', ['draft', 'pending_review', 'live', 'closed'])->default('draft')->change();
        });
    }

    public function down(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->string('status')->default('draft')->change();
        });
    }
};
