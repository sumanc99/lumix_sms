<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The client only needs Super Admin, Admin ("School Admin") and Exam
     * Officer going forward. This backfills `users.role` for whoever holds
     * one of those (first match wins, in that priority order - covers the
     * rare case of a user with more than one role), then removes every user
     * left over (HOD-only or Lecturer-only accounts).
     *
     * Before deleting them, any CBT they authored is handed to their
     * school's Admin (falling back to the Super Admin) - cbt_tests.created_by
     * is NOT NULL + cascadeOnDelete, so leaving it pointed at a deleted user
     * would silently destroy that CBT and its attempts/results. Every other
     * actor column that references users (assessments.created_by,
     * departments.hod_id, course_registration_submissions.reviewed_by, etc.)
     * is already nullable + nullOnDelete, so those rows survive untouched
     * with that one reference cleared.
     */
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('role_user')) {
            // A fresh install with the simplified schema already in place
            // (no legacy role tables to migrate from).
            return;
        }

        $roleIdsByName = DB::table('roles')->pluck('id', 'name');

        foreach (['Super Admin', 'Admin', 'Exam Officer'] as $roleName) {
            $roleId = $roleIdsByName[$roleName] ?? null;

            if ($roleId === null) {
                continue;
            }

            $userIds = DB::table('role_user')->where('role_id', $roleId)->pluck('user_id');

            DB::table('users')->whereIn('id', $userIds)->whereNull('role')->update(['role' => $roleName]);
        }

        $doomedUserIds = DB::table('users')->whereNull('role')->pluck('id');

        if ($doomedUserIds->isNotEmpty()) {
            $adminIdBySchool = DB::table('users')->where('role', 'Admin')->whereNotNull('school_id')->pluck('id', 'school_id');
            $superAdminId = DB::table('users')->where('role', 'Super Admin')->value('id');

            $doomedCbts = DB::table('cbt_tests')
                ->join('courses', 'courses.id', '=', 'cbt_tests.course_id')
                ->whereIn('cbt_tests.created_by', $doomedUserIds)
                ->select('cbt_tests.id', 'courses.school_id')
                ->get();

            foreach ($doomedCbts as $cbt) {
                $newCreator = $adminIdBySchool[$cbt->school_id] ?? $superAdminId;

                if ($newCreator !== null) {
                    DB::table('cbt_tests')->where('id', $cbt->id)->update(['created_by' => $newCreator]);
                }
            }

            DB::table('users')->whereIn('id', $doomedUserIds)->delete();
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->nullable()->change();
        });
    }
};
