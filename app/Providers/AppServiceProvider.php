<?php

namespace App\Providers;

use App\Http\Responses\SharedLoginLogoutResponse;
use App\Models\Permission;
use Carbon\CarbonImmutable;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as FilamentLogoutResponse;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Throwable;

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
        $this->configurePanelTheme();
    }

    /**
     * Panels are light unless the user chose dark: a "system" choice left from
     * before is treated as light, and the "follow the system" button is hidden,
     * so an operating system set to dark does not change the panels.
     */
    protected function configurePanelTheme(): void
    {
        FilamentView::registerRenderHook(
            PanelsRenderHook::HEAD_START,
            fn (): HtmlString => new HtmlString(
                "<script>try{if(localStorage.getItem('theme')==='system'){localStorage.setItem('theme','light')}}catch(e){}</script>"
                .'<style>.fi-theme-switcher-btn[aria-label="'.e(__('filament-panels::layout.actions.theme_switcher.system.label')).'"]{display:none}</style>',
            ),
        );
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

        if (app()->isProduction()) {
            URL::forceHttps();
        }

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
        try {
            if (! Schema::hasTable('permissions')) {
                return;
            }

            $permissionNames = Permission::query()->pluck('name');
        } catch (Throwable) {
            // No database yet (a build server running `composer install`, or a fresh
            // machine before its first migration): there is nothing to register.
            return;
        }

        foreach ($permissionNames as $permissionName) {
            Gate::define($permissionName, fn ($user): bool => method_exists($user, 'hasPermissionTo')
                && $user->hasPermissionTo($permissionName));
        }
    }
}
