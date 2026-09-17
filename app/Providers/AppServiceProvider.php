<?php

namespace App\Providers;

use App\Models\Permission;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Register every named Permission as its own Gate ability, so custom
     * actions/pages can check `Gate::authorize($permissionName)` (or
     * `$user->can($permissionName)`) against the role/permission system.
     *
     * This is additive: it does not affect the model policies already
     * registered for Student, Faculty, Department and User, which resolve
     * through Laravel's policy lookup rather than these plain abilities.
     */
    protected function configureAuthorization(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        foreach (Permission::query()->pluck('name') as $permissionName) {
            Gate::define($permissionName, fn ($user): bool => method_exists($user, 'hasPermissionTo')
                && $user->hasPermissionTo($permissionName));
        }
    }
}
