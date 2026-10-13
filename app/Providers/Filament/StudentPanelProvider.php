<?php

namespace App\Providers\Filament;

use App\Filament\Student\Pages\ChangePassword;
use App\Http\Controllers\Auth\RedirectToSharedLogin;
use App\Models\CbtTest;
use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Icons\Heroicon;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class StudentPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('student')
            ->path('student')
            ->defaultThemeMode(ThemeMode::Light)
            ->favicon(asset('favicon.svg'))
            ->globalSearch(false)
            ->login(RedirectToSharedLogin::class)
            ->authGuard('student')
            ->profile(ChangePassword::class)
            ->navigationItems([
                NavigationItem::make('CBT Tests')
                    ->url(fn (): string => route('student.cbt.index'))
                    ->icon(Heroicon::OutlinedComputerDesktop)
                    ->sort(3)
                    ->badge(fn (): ?int => Filament::auth()->user() ? (CbtTest::query()->availableTo(Filament::auth()->user())->count() ?: null) : null),
            ])
            ->colors([
                'primary' => Color::Gray,
            ])
            ->discoverResources(in: app_path('Filament/Student/Resources'), for: 'App\Filament\Student\Resources')
            ->discoverPages(in: app_path('Filament/Student/Pages'), for: 'App\Filament\Student\Pages')
            // No Dashboard page: the first sidebar item is the landing page,
            // both at the panel root and after login.
            ->discoverWidgets(in: app_path('Filament/Student/Widgets'), for: 'App\Filament\Student\Widgets')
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
