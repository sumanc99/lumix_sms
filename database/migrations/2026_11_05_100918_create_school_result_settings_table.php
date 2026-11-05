<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How results move through a school: who may finalize and reopen them
     * (the Admin always; the Exam Officer unless the school says not), whether
     * one person doing consecutive steps is warned about, and whether a single
     * person may approve their own fail-to-pass adjustment. One row per
     * school, created on first save; until then the defaults apply. Every
     * change is kept in school_result_setting_changes.
     */
    public function up(): void
    {
        Schema::create('school_result_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('finalize_roles');
            $table->json('reopen_roles');
            $table->boolean('warn_same_person')->default(true);
            $table->boolean('allow_self_approved_fail_to_pass')->default(false);
            $table->timestamps();
        });

        Schema::create('school_result_setting_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('setting');
            $table->text('old_value')->nullable(); // JSON
            $table->text('new_value'); // JSON
            $table->string('changed_by');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('changed_at');

            $table->index(['school_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('school_result_setting_changes');
        Schema::dropIfExists('school_result_settings');
    }
};
