<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // this seeder creates a well-known Super Admin and then wipes every school
        if (app()->isProduction()) {
            throw new RuntimeException('DatabaseSeeder creates test data and deletes schools, so it will not run in production. Use "php artisan lumix:install" to set up roles and the Super Admin.');
        }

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
            'assign_courses',

            // 'manage_cbt_tests',
            // 'manage_cbt_questions',
            // 'manage_cbt_attempts',
            // 'view_results',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission]);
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
            Role::firstOrCreate(['name' => $role]);
        }

        /*
        |--------------------------------------------------------------------------
        | Users
        |--------------------------------------------------------------------------
        */

        $superAdmin = User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('password'),
                'is_active' => true,
            ],
        );

        /*
        |--------------------------------------------------------------------------
        | Assign Roles To Users
        |--------------------------------------------------------------------------
        */

        $superAdminRole = Role::where('name', 'Super Admin')->first();

        $superAdmin->roles()->syncWithoutDetaching([$superAdminRole->id]);

        /*
        |--------------------------------------------------------------------------
        | Super Admin Permissions
        |--------------------------------------------------------------------------
        */

        $superAdminRole->permissions()->syncWithoutDetaching(
            Permission::pluck('id'),
        );

        /*
        |--------------------------------------------------------------------------
        | What each role may do (permissions)
        |--------------------------------------------------------------------------
        */

        $this->call(RolePermissionSeeder::class);

        /*
        |--------------------------------------------------------------------------
        | The single test school (replaces any existing schools and their data)
        |--------------------------------------------------------------------------
        */

        $this->call(LumixCollegeSeeder::class);
    }
}
