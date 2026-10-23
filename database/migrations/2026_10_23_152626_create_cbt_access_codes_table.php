<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per student eligible for a CBT, holding the one-time access
     * code an exam officer hands them in the hall before they may start it.
     * Only the hash is stored - the plaintext exists only in memory for the
     * one response that reveals it. Rows are deleted outright once the CBT
     * closes (CloseCbtSession), alongside its other temporary data.
     */
    public function up(): void
    {
        Schema::create('cbt_access_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cbt_test_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();

            $table->string('code_hash');
            $table->enum('status', ['issued', 'activated', 'used', 'revoked'])->default('issued');

            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('issued_at')->nullable();
            $table->timestamp('expires_at')->nullable();

            $table->foreignId('attempt_id')->nullable()->constrained('cbt_attempts')->nullOnDelete();
            $table->timestamp('activated_at')->nullable();
            $table->string('activated_ip', 45)->nullable();
            $table->string('activated_user_agent')->nullable();
            $table->timestamp('used_at')->nullable();

            $table->unsignedSmallInteger('fail_count')->default(0);

            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->string('revoke_reason')->nullable();

            $table->timestamps();

            $table->unique(['cbt_test_id', 'student_id']); // one code per student per CBT
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cbt_access_codes');
    }
};
