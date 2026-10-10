<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The permission-based authorization system is replaced by the plain
     * `users.role` column (see the two preceding migrations). Nothing reads
     * these tables any more.
     */
    public function up(): void
    {
        Schema::dropIfExists('permission_student');
        Schema::dropIfExists('permission_user');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('role_student');
        Schema::dropIfExists('role_user');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }

    public function down(): void
    {
        // Irreversible: the role/permission system is not coming back.
    }
};
