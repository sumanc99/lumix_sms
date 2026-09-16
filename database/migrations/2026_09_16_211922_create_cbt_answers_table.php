<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbt_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cbt_question_id')->constrained()->cascadeOnDelete();

            $table->foreignId('cbt_option_id')->nullable()->constrained()->nullOnDelete(); // mcq/true_false
            $table->text('answer_text')->nullable(); // essay type

            $table->boolean('is_correct')->nullable(); // null until auto-graded, or for essay type
            $table->decimal('marks_awarded', 8, 2)->nullable();

            $table->timestamps();

            // Critical for offline sync: every sync call is an UPSERT against this
            // constraint, so retried/duplicate syncs never create duplicate answer rows.
            $table->unique(['cbt_attempt_id', 'cbt_question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_answers');
    }
};