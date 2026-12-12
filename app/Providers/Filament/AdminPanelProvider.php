<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\InscriptionsChartWidget;
use App\Filament\Widgets\MetierStatsWidget;
use App\Filament\Widgets\RendusChartWidget;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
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
            ->login()
            ->brandName('Meriz, administration')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2rem')
            ->favicon(asset('meriz-admin/favicon.svg'))
            // Outfit, servie par l'API : aucun appel à un service de polices.
            ->font('Outfit', url: asset('meriz-admin/meriz-admin.css'), provider: LocalFontProvider::class)
            ->maxContentWidth('full')
            ->sidebarCollapsibleOnDesktop()
            ->navigationGroups(['Pilotage', 'Supervision', 'Communauté', 'Enseignement', 'Travaux'])
            ->colors([
                // Le violet de Meriz. 600 pour les boutons en clair, 500 en
                // sombre, 400 pour les liens en sombre : contrastes AA vérifiés.
                'primary' => [
                    50 => '#eef0fe',
                    100 => '#e0e3fd',
                    200 => '#c6cbfb',
                    300 => '#a3a8f7',
                    400 => '#8187f3',
                    500 => '#5b52ec',
                    600 => '#4338ca',
                    700 => '#3730a3',
                    800 => '#312e81',
                    900 => '#2a2766',
                    950 => '#1b1844',
                ],
                // Les gris du site : chauds en clair, nuit violette en sombre.
                'gray' => [
                    50 => '#fbf8f2',
                    100 => '#f7f3ec',
                    200 => '#e8e0d4',
                    300 => '#c8c2ba',
                    400 => '#9d948b',
                    500 => '#6b5f55',
                    600 => '#574c44',
                    700 => '#322c4d',
                    800 => '#2a2543',
                    900 => '#221d38',
                    950 => '#171428',
                ],
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                MetierStatsWidget::class,
                InscriptionsChartWidget::class,
                RendusChartWidget::class,
            ])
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
