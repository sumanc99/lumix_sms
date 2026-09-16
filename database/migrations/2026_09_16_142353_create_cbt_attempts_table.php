<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbt_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();

            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->enum('status', ['in_progress', 'submitted', 'auto_submitted'])->default('in_progress');

            $table->decimal('score', 8, 2)->nullable(); // filled after auto-grading (+ manual for essays)

            $table->timestamps();

            $table->unique(['cbt_test_id', 'student_id']); // one attempt per student per test
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_attempts');
    }
};