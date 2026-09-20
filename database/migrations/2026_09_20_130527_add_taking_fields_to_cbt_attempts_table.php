<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * What a student taking a CBT needs the server to remember: when the
     * attempt expires (the authoritative clock), which browser session owns it,
     * how many violations it has, and why it ended.
     */
    public function up(): void
    {
        Schema::table('cbt_attempts', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->after('submitted_at');
            $table->string('session_token', 64)->nullable();
            $table->timestamp('session_claimed_at')->nullable();
            $table->unsignedSmallInteger('claim_count')->default(0);
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->unsignedSmallInteger('violation_count')->default(0);
            $table->string('finalized_reason')->nullable(); // student | time_expired | violation | cbt_closed
            $table->string('started_ip', 45)->nullable();
            $table->string('started_user_agent')->nullable();
            $table->unsignedInteger('seed')->nullable(); // per-attempt shuffle seed

            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('cbt_attempts', function (Blueprint $table) {
            $table->dropIndex(['status', 'expires_at']);
            $table->dropColumn([
                'expires_at', 'session_token', 'session_claimed_at', 'claim_count', 'last_heartbeat_at',
                'violation_count', 'finalized_reason', 'started_ip', 'started_user_agent', 'seed',
            ]);
        });
    }
};
