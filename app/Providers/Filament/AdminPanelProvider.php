<?php

namespace App\Providers\Filament;

use App\Filament\Auth\EditProfile;
use App\Filament\Auth\Login;
use App\Filament\Support\InitialsAvatar;
use App\Filament\Widgets\AudienceBreakdown;
use App\Filament\Widgets\LatestLeads;
use App\Filament\Widgets\StatsOverview;
use App\Filament\Widgets\TrafficChart;
use App\Support\Brand;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->brandName('WAFA CMS')
            ->brandLogo(asset('images/brand/wafa-logo.svg').'?v='.Brand::ASSET_VERSION)
            ->brandLogoHeight('2.1rem')
            ->favicon(asset('images/brand/favicon-32.png').'?v='.Brand::ASSET_VERSION)
            ->login(Login::class)
            ->passwordReset()
            ->profile(EditProfile::class, isSimple: false)
            ->colors([
                // Approved WAFA logo teal family, pinned so buttons use #0A7A84 (white text passes WCAG AA).
                'primary' => [50 => '#effafb', 100 => '#d6f1f3', 200 => '#ade2e6', 300 => '#76cdd3', 400 => '#0da7b2', 500 => '#0a8089',
                    600 => '#0a7a84', 700 => '#08646d', 800 => '#075475', 900 => '#06435d', 950 => '#032a3c'],
                'gray' => Color::Slate,
            ])
            ->defaultAvatarProvider(InitialsAvatar::class)
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications()
            ->databaseNotificationsPolling('60s')
            ->maxContentWidth('7xl')
            ->navigationGroups([
                NavigationGroup::make('Content'),
                NavigationGroup::make('Services'),
                NavigationGroup::make('Training'),
                NavigationGroup::make('Insights'),
                NavigationGroup::make('Leads'),
                NavigationGroup::make('Site'),
                NavigationGroup::make('Administration'),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([Dashboard::class])
            ->widgets([AccountWidget::class, StatsOverview::class, TrafficChart::class, AudienceBreakdown::class, LatestLeads::class])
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
