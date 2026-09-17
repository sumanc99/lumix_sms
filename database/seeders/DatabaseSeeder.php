<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Permissions
        |--------------------------------------------------------------------------
        */

        $permissions = [
            // 'manage_users',
            // 'manage_roles',
            // 'manage_permissions',

            'manage_schools',
            // 'manage_faculties',
            // 'manage_departments',

            'manage_students',
            // 'manage_lecturers',

            'view_courses',
            // 'manage_courses',
            // 'assign_courses',

            // 'manage_cbt_tests',
            // 'manage_cbt_questions',
            // 'manage_cbt_attempts',
            // 'view_results',
        ];

        foreach ($permissions as $permission) {
            DB::table('permissions')->insert([
                'name' => $permission,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Roles
        |--------------------------------------------------------------------------
        */

        $roles = [
            'Super Admin',
            'Admin',
            'HOD',
            'Lecturer',
            'Exam Officer',
            'Student',
        ];

        foreach ($roles as $role) {
            DB::table('roles')->insert([
                'name' => $role,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Users
        |--------------------------------------------------------------------------
        */

        $superAdmin = User::create([
            'name' => 'Super Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Get Role IDs
        |--------------------------------------------------------------------------
        */

        $superAdminRole = DB::table('roles')
            ->where('name', 'Super Admin')
            ->first();

        /*
        |--------------------------------------------------------------------------
        | Assign Roles To Users
        |--------------------------------------------------------------------------
        */

        DB::table('role_user')->insert([
            [
                'user_id' => $superAdmin->id,
                'role_id' => $superAdminRole->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],

        ]);

        /*
        |--------------------------------------------------------------------------
        | Super Admin Permissions
        |--------------------------------------------------------------------------
        */

        $superAdminPermissions = DB::table('permissions')
            ->pluck('id');

        foreach ($superAdminPermissions as $permissionId) {
            DB::table('permission_role')->insert([
                'role_id' => $superAdminRole->id,
                'permission_id' => $permissionId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

    }
}
