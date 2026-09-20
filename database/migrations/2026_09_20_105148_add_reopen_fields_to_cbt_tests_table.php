<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A closed CBT can be reopened by the Exam Officer; these record that it
     * happened, how often, and by whom. The full detail is in cbt_test_events.
     */
    public function up(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->unsignedSmallInteger('reopen_count')->default(0);
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cbt_tests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reopened_by');
            $table->dropColumn(['reopen_count', 'reopened_at']);
        });
    }
};
