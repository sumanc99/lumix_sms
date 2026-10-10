<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserRole;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // this seeder creates a well-known Super Admin and then wipes every school
        if (app()->isProduction()) {
            throw new RuntimeException('DatabaseSeeder creates test data and deletes schools, so it will not run in production. Use "php artisan lumix:install" to set up the Super Admin.');
        }

        /*
        |--------------------------------------------------------------------------
        | Super Admin
        |--------------------------------------------------------------------------
        */

        User::firstOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Super Admin',
                'password' => Hash::make('password'),
                'role' => UserRole::SuperAdmin,
                'is_active' => true,
            ],
        );

        /*
        |--------------------------------------------------------------------------
        | The single test school (replaces any existing schools and their data)
        |--------------------------------------------------------------------------
        */

        $this->call(LumixCollegeSeeder::class);
    }
}
