<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a continuing student brings from before Lumix, instead of their
     * course-by-course history: cumulative units registered (CTCR) and earned
     * (CTCE), cumulative grade points (CTGP), the CGPA the school issued (to
     * check against CTGP / CTCR), and the failed courses not yet passed, which
     * are already inside those totals. One balance per student; it locks once
     * the student's first Lumix semester is finalized. Failed courses keep the
     * code as the school wrote it and are linked to a Lumix course when one
     * matches (normalised_code: no spaces, upper case). Every change is kept
     * in opening_balance_changes.
     */
    public function up(): void
    {
        Schema::create('opening_balance_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('file_name');
            $table->string('file_hash');
            $table->unsignedInteger('balances_count')->default(0);
            $table->unsignedInteger('courses_count')->default(0);
            $table->unsignedInteger('warnings_count')->default(0);
            $table->text('reason')->nullable(); // required when the file replaces existing balances
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('opening_balances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('student_id')->unique();
            $table->foreignId('opening_balance_import_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('ctcr');
            $table->unsignedInteger('ctce');
            $table->decimal('ctgp', 8, 2);
            $table->decimal('issued_cgpa', 4, 2)->nullable();
            $table->decimal('computed_cgpa', 4, 2)->nullable();
            $table->boolean('cgpa_matches')->nullable(); // null when no CGPA was issued
            $table->foreignId('result_policy_version_id')->nullable()->constrained()->nullOnDelete(); // the rules it was checked with
            $table->foreignId('mismatch_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('mismatch_reviewed_at')->nullable();
            $table->text('mismatch_note')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();

            $table->unique(['id', 'school_id']);
            $table->foreign(['student_id', 'school_id'])->references(['id', 'school_id'])->on('students')->cascadeOnDelete();
        });

        Schema::create('opening_balance_failed_courses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('opening_balance_id');
            $table->string('course_code'); // as the school wrote it
            $table->string('normalised_code');
            $table->unsignedSmallInteger('credit_units');
            $table->decimal('grade_point', 4, 2);
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('match_status'); // matched | linked | other_department | ambiguous | not_found | unlinked
            $table->json('candidates')->nullable(); // course ids offered for linking
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();

            // named here: the default names are over MySQL's 64 characters
            $table->unique(['opening_balance_id', 'normalised_code'], 'opening_balance_failed_courses_balance_code_unique');
            $table->foreign(['opening_balance_id', 'school_id'], 'opening_balance_failed_courses_balance_school_foreign')->references(['id', 'school_id'])->on('opening_balances')->cascadeOnDelete();
        });

        Schema::create('opening_balance_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opening_balance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opening_balance_import_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action'); // imported | replaced | edited | linked | reviewed | deleted
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->text('reason')->nullable();
            $table->string('changed_by');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('changed_at');

            $table->index(['school_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opening_balance_changes');
        Schema::dropIfExists('opening_balance_failed_courses');
        Schema::dropIfExists('opening_balances');
        Schema::dropIfExists('opening_balance_imports');
    }
};
