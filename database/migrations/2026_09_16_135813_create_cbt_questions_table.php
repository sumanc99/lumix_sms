<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbt_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_test_id')->constrained()->cascadeOnDelete();

            $table->text('question_text');
            $table->enum('type', ['mcq', 'true_false', 'essay'])->default('mcq'); // essay = manually graded
            $table->unsignedInteger('marks')->default(1);
            $table->unsignedInteger('order')->default(0);

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_questions');
    }
};