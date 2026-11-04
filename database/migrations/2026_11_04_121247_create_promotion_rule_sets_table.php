<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How a school decides a student's outcome at the end of an academic
     * year: an ordered list of rules, the first whose criteria all hold wins,
     * and the last has no criteria (everyone else). Each criterion is one row
     * (one kind per rule). A set copied from a template starts unconfirmed.
     * Composite keys keep rules and criteria in the set's school.
     */
    public function up(): void
    {
        Schema::create('promotion_rule_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('template_key')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['school_id', 'name']);
            $table->unique(['id', 'school_id']);
        });

        Schema::create('promotion_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('promotion_rule_set_id');
            $table->unsignedSmallInteger('position');
            $table->string('outcome'); // promote | probation | repeat | withdraw
            $table->string('level_movement'); // next | stay | none
            $table->string('sets_academic_status')->nullable(); // withdrawn, or null to keep it
            $table->timestamps();

            $table->unique(['promotion_rule_set_id', 'position']);
            $table->unique(['id', 'school_id']);
            $table->foreign(['promotion_rule_set_id', 'school_id'])->references(['id', 'school_id'])->on('promotion_rule_sets')->cascadeOnDelete();
        });

        Schema::create('promotion_rule_criteria', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('promotion_rule_id');
            $table->string('criterion');
            $table->string('value');
            $table->timestamps();

            $table->unique(['promotion_rule_id', 'criterion']);
            $table->foreign(['promotion_rule_id', 'school_id'])->references(['id', 'school_id'])->on('promotion_rules')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('promotion_rule_criteria');
        Schema::dropIfExists('promotion_rules');
        Schema::dropIfExists('promotion_rule_sets');
    }
};
