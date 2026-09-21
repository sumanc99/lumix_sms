<?php

namespace App\Providers;

use App\Http\Responses\SharedLoginLogoutResponse;
use App\Models\Permission;
use Carbon\CarbonImmutable;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as FilamentLogoutResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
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
        // signing out of any panel lands on the shared login page
        $this->app->bind(FilamentLogoutResponse::class, SharedLoginLogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureAuthorization();
        $this->configureRateLimits();
    }

    /**
     * Answer saves, heartbeats and event reports are frequent but small; starting
     * or taking over an attempt is not.
     */
    protected function configureRateLimits(): void
    {
        RateLimiter::for('cbt-sync', fn (Request $request) => Limit::perMinute(240)->by('cbt-sync:'.($request->user('student')?->id ?? $request->ip())));
        RateLimiter::for('cbt-start', fn (Request $request) => Limit::perMinute(30)->by('cbt-start:'.($request->user('student')?->id ?? $request->ip())));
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
