<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The browser gives each event an id, so reporting the same event twice
     * (a retry after a failed request) never records or counts it twice.
     */
    public function up(): void
    {
        Schema::table('cbt_attempt_events', function (Blueprint $table) {
            $table->string('client_event_id', 36)->nullable();
            $table->unique(['cbt_attempt_id', 'client_event_id']);
        });
    }

    public function down(): void
    {
        Schema::table('cbt_attempt_events', function (Blueprint $table) {
            $table->dropUnique(['cbt_attempt_id', 'client_event_id']);
            $table->dropColumn('client_event_id');
        });
    }
};
