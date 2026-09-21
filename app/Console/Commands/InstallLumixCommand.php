<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Sets up a fresh installation: creates the roles and their permissions, and the
 * platform's Super Admin. It creates no school and no test data, and it is safe
 * to run again (an existing Super Admin is left alone).
 */
#[Signature('lumix:install {--name= : The Super Admin\'s name} {--email= : The Super Admin\'s email address} {--password= : The Super Admin\'s password (asked for when omitted)}')]
#[Description('Create the roles, permissions and the platform Super Admin')]
class InstallLumixCommand extends Command
{
    public function handle(): int
    {
        $this->call(RolePermissionSeeder::class);
        Role::firstOrCreate(['name' => 'Super Admin']);

        if (User::query()->whereHas('roles', fn ($roles) => $roles->where('name', 'Super Admin'))->exists()) {
            $this->info('Roles and permissions are in place. A Super Admin already exists, so none was created.');

            return self::SUCCESS;
        }

        $interactive = $this->input->isInteractive();

        $name = $this->option('name') ?: ($interactive ? text('Super Admin name', default: 'Super Admin', required: true) : 'Super Admin');
        $email = $this->option('email') ?: ($interactive ? text('Super Admin email address', required: true) : null);
        $secret = $this->option('password') ?: ($interactive ? password('Password', required: true) : null);

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $secret],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', Password::default()],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User(['name' => $name, 'email' => $email, 'password' => $secret, 'is_active' => true]);
        $user->email_verified_at = now();
        $user->save();
        $user->roles()->attach(Role::where('name', 'Super Admin')->firstOrFail());

        $this->info("Created the Super Admin {$email}. Sign in at /login.");

        return self::SUCCESS;
    }
}
