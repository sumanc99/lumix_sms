<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Levels become per-school. The existing global levels are copied to
     * every school, then removed.
     */
    public function up(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->foreignId('school_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        $globalLevels = DB::table('levels')->whereNull('school_id')->get();
        $now = now();

        foreach (DB::table('schools')->pluck('id') as $schoolId) {
            DB::table('levels')->insert($globalLevels->map(fn (object $level): array => [
                'school_id' => $schoolId,
                'code' => $level->code,
                'name' => $level->name,
                'sort_order' => $level->sort_order,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all());
        }

        DB::table('levels')->whereNull('school_id')->delete();

        Schema::table('levels', function (Blueprint $table) {
            $table->foreignId('school_id')->nullable(false)->change();
            $table->unique(['school_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::table('levels', function (Blueprint $table) {
            $table->dropUnique(['school_id', 'code']);
            $table->dropConstrainedForeignId('school_id');
        });
    }
};
