<?php

namespace App\Providers\Filament;

use App\Http\Controllers\Auth\RedirectToSharedLogin;
use Filament\Enums\ThemeMode;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class LumixPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('lumix')
            ->path('lumix')
            ->defaultThemeMode(ThemeMode::Light)
            ->favicon(asset('favicon.svg'))
            ->globalSearch(false)
            ->login(RedirectToSharedLogin::class)
            ->colors([
                'primary' => Color::Gray,
            ])
            ->discoverResources(in: app_path('Filament/Lumix/Resources'), for: 'App\Filament\Lumix\Resources')
            ->discoverPages(in: app_path('Filament/Lumix/Pages'), for: 'App\Filament\Lumix\Pages')
            // No Dashboard page: Schools (the first sidebar item) is what a
            // Super Admin lands on, both at the panel root and after login.
            // No widgets either, since they only ever render on a Dashboard.
            ->discoverWidgets(in: app_path('Filament/Lumix/Widgets'), for: 'App\Filament\Lumix\Widgets')
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
