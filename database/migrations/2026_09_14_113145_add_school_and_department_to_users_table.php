<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Runs after schools and departments exist - these columns can't live
        // in the base users migration since it is timestamped before those
        // tables are created (and users/departments have a circular FK: a
        // department's hod_id points at users, a user's department_id points
        // at departments).
        //
        // On SQLite, adding a foreign key to an existing table forces a full
        // table rebuild that only carries over plain columns - not CHECK
        // constraints - so staff_id/gender/is_active are added here too
        // rather than in the base migration, to avoid silently dropping the
        // gender enum's CHECK constraint.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('school_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->after('school_id')
                ->constrained()->nullOnDelete();

            $table->string('staff_id')->nullable()->unique();
            $table->enum('gender', ['male', 'female'])->nullable();
            $table->boolean('is_active')->default(true);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['staff_id', 'gender', 'is_active']);
            $table->dropConstrainedForeignId('department_id');
            $table->dropConstrainedForeignId('school_id');
        });
    }
};
