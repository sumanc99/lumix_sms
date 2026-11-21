<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which grading scheme and promotion rules a school's results use. A
     * policy is the school's default (programme_type empty) or one programme's
     * (Degree/Diploma); scope_key makes "one policy per scope" enforceable,
     * since NULLs are never equal in a unique index. Each policy has numbered
     * versions: a draft can be edited; activating it for an academic year puts
     * it in force from that year on, after which it can't be edited (changes
     * are made on a new draft). Schemes and rule sets a version uses can't be
     * deleted. Composite keys keep everything in one school.
     */
    public function up(): void
    {
        // A first run on MySQL stopped at an index name over 64 characters, after
        // creating these tables; start again without them, but only while empty.
        foreach (['result_policy_versions', 'result_policies'] as $leftOver) {
            if (Schema::hasTable($leftOver) && DB::table($leftOver)->doesntExist()) {
                Schema::drop($leftOver);
            }
        }

        Schema::create('result_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('school_id')->constrained()->cascadeOnDelete();
            $table->string('programme_type')->nullable(); // null = the school default
            $table->string('scope_key'); // programme_type, or "default"
            $table->timestamps();

            $table->unique(['school_id', 'scope_key']);
            $table->unique(['id', 'school_id']);
        });

        Schema::create('result_policy_versions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('school_id');
            $table->unsignedBigInteger('result_policy_id');
            $table->unsignedInteger('version_number');
            $table->string('status')->default('draft'); // draft | active | retired
            $table->string('effective_from_academic_year')->nullable(); // e.g. "2026/2027", set on activation
            $table->unsignedSmallInteger('effective_from_year')->nullable(); // 2026, for ordering and lookups
            $table->unsignedBigInteger('grading_scheme_id');
            $table->unsignedBigInteger('promotion_rule_set_id');
            $table->string('repeat_policy'); // latest | highest | all_attempts
            $table->string('missing_score_policy'); // fail | incomplete
            $table->decimal('max_moderation_delta', 5, 2)->default(0);
            $table->boolean('failed_electives_outstanding')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->timestamps();

            $table->unique(['result_policy_id', 'version_number']);
            $table->index(['result_policy_id', 'status', 'effective_from_year'], 'result_policy_versions_policy_status_year_index');

            $table->foreign(['result_policy_id', 'school_id'])->references(['id', 'school_id'])->on('result_policies')->cascadeOnDelete();
            $table->foreign(['grading_scheme_id', 'school_id'])->references(['id', 'school_id'])->on('grading_schemes')->restrictOnDelete();
            $table->foreign(['promotion_rule_set_id', 'school_id'])->references(['id', 'school_id'])->on('promotion_rule_sets')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_policy_versions');
        Schema::dropIfExists('result_policies');
    }
};
