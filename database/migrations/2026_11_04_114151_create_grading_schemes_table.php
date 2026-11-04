<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A school's grading scheme: how a course total becomes a grade and grade
     * point, and how a CGPA becomes a class. Rounding is explicit (how many
     * decimals, which mode) for both the course score before banding and the
     * GPA/CGPA. A scheme copied from a template starts unconfirmed; it can only
     * be used once someone confirms the school has checked every value.
     * Composite keys keep bands in the scheme's school.
     */
    public function up(): void
    {
        Schema::create('grading_schemes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('course_total_score', 6, 2)->default(100);
            $table->unsignedTinyInteger('score_precision')->default(0); // decimals the course score is rounded to before banding
            $table->string('score_rounding')->default('half_up'); // half_up | half_even | down | up
            $table->decimal('max_grade_point', 4, 2);
            $table->unsignedTinyInteger('result_decimals')->default(2); // GPA and CGPA
            $table->string('result_rounding')->default('half_up');
            $table->string('template_key')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'name']);
            $table->unique(['id', 'school_id']);
        });

        Schema::create('grading_scheme_bands', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('grading_scheme_id');
            $table->unsignedSmallInteger('position');
            $table->string('label');
            $table->decimal('min_score', 6, 2);
            $table->decimal('max_score', 6, 2);
            $table->decimal('grade_point', 4, 2);
            $table->boolean('is_pass');
            $table->string('remark')->nullable();
            $table->timestamps();

            $table->unique(['grading_scheme_id', 'label']);
            $table->foreign(['grading_scheme_id', 'school_id'])->references(['id', 'school_id'])->on('grading_schemes')->cascadeOnDelete();
        });

        Schema::create('classification_bands', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('grading_scheme_id');
            $table->string('kind'); // final (class of degree/diploma) | standing
            $table->unsignedSmallInteger('position');
            $table->string('label');
            $table->decimal('min_cgpa', 4, 2);
            $table->decimal('max_cgpa', 4, 2);
            $table->timestamps();

            $table->unique(['grading_scheme_id', 'kind', 'label']);
            $table->foreign(['grading_scheme_id', 'school_id'])->references(['id', 'school_id'])->on('grading_schemes')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('classification_bands');
        Schema::dropIfExists('grading_scheme_bands');
        Schema::dropIfExists('grading_schemes');
    }
};
