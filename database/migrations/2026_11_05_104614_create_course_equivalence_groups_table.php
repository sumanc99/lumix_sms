<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Courses that count as the same course when deciding whether a student
     * repeated one (e.g. each department's own GST101). A group belongs to one
     * school and programme, holds at least two courses, and a course is in at
     * most one group (unique school + course). Every change, with its reason,
     * is kept in course_equivalence_changes; codes and names are copied there
     * so the history still reads after a course or group is gone.
     */
    public function up(): void
    {
        Schema::create('course_equivalence_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('programme_type');
            $table->string('name');
            $table->text('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['school_id', 'name']);
            $table->unique(['id', 'school_id']);
        });

        Schema::create('course_equivalence_group_members', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('course_equivalence_group_id');
            $table->unsignedBigInteger('course_id');
            $table->timestamps();

            $table->unique(['school_id', 'course_id']);
            $table->foreign(['course_equivalence_group_id', 'school_id'], 'equivalence_members_group_foreign')->references(['id', 'school_id'])->on('course_equivalence_groups')->cascadeOnDelete();
            $table->foreign(['course_id', 'school_id'], 'equivalence_members_course_foreign')->references(['id', 'school_id'])->on('courses')->cascadeOnDelete();
        });

        Schema::create('course_equivalence_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_equivalence_group_id')->nullable()->constrained()->nullOnDelete();
            $table->string('group_name');
            $table->string('action'); // created | added | removed | renamed | deleted
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->string('course_code')->nullable();
            $table->string('detail')->nullable(); // e.g. the old name on a rename
            $table->text('reason');
            $table->string('changed_by');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('changed_at');

            $table->index(['school_id', 'changed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('course_equivalence_changes');
        Schema::dropIfExists('course_equivalence_group_members');
        Schema::dropIfExists('course_equivalence_groups');
    }
};
