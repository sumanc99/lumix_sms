<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The HOD role is gone, so a department no longer has a head of
     * department. By this point every hod_id either already pointed at a
     * deleted user (and is null, via nullOnDelete) or pointed at a kept
     * Admin/Super Admin/Exam Officer - either way, dropping it loses no
     * other data.
     */
    public function up(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('hod_id');
        });
    }

    public function down(): void
    {
        Schema::table('departments', function (Blueprint $table) {
            $table->foreignId('hod_id')->nullable()->constrained('users')->nullOnDelete();
        });
    }
};
