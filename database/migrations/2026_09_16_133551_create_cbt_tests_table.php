<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cbt_tests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete(); // the lecturer

            $table->string('title');
            $table->unsignedInteger('duration_minutes');
            // another option for time tracking
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();

            // draft -> live for now (direct publish).
            // If exam-officer validation is confirmed later, add 'pending_review'
            // to this enum + validated_by/validated_at columns - additive, no redesign.
            $table->enum('status', ['draft', 'live', 'closed'])->default('draft');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_tests');
    }
};