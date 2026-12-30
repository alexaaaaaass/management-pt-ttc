<?php

namespace App\Providers\Filament;

use App\Filament\Admin\Pages\AdaptiveDashboard;
use App\Filament\Admin\Pages\MySignaturePage;
use App\Filament\Admin\Resources\AdminResource\Widgets\ProductionMonitoringWidget;
use App\Filament\Admin\Widgets\OrderOperationsOverview;
use App\Filament\Admin\Widgets\StatistikPembelianChart;
use App\Filament\Admin\Widgets\StatistikPenjualanChart;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Filament\View\PanelsRenderHook;
use Filament\Widgets;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->path('admin')
            // GANTI NAMA HEADER
            ->brandName('Sistem ERP')

            // GANTI DENGAN LOGO PT
            ->brandLogo(asset('images/Logo PT Teknografi.png'))

            // ukuran logo
            ->brandLogoHeight('40px')
            ->sidebarCollapsibleOnDesktop()
            ->databaseNotifications()
            ->databaseNotificationsPolling('90s')
            ->spa()
            ->spaUrlExceptions([
                '*/pdf/*',
                '*/preview*',
                '*/download*',
                '*/export*',
                '*/template*',
                '*/batch*',
            ])
            ->maxContentWidth(MaxWidth::Full)
            ->font('Inter')
            ->colors([
                'primary' => Color::Blue,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                fn () => view('filament.hooks.accurate-theme')
            )
            ->renderHook(
                PanelsRenderHook::SCRIPTS_BEFORE,
                fn () => view('filament.hooks.mask-repeater-guard')
            )

            ->navigationGroups([
                NavigationGroup::make()
                    ->label('Portal Karyawan'),
                NavigationGroup::make()
                    ->label('Marketing')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Purchase')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Ppic')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Subcount')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Pra Cetak')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Printing')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Die Making')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Finishing')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Dispatch')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Warehouse')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Finance')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('HRD')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Report')
                    ->collapsed(),
                NavigationGroup::make()
                    ->label('Manajemen Akses')
                    ->collapsed(),
            ])

            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\\Filament\\Admin\\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\\Filament\\Admin\\Pages')
            ->pages([
                AdaptiveDashboard::class,
                MySignaturePage::class,
            ])
            ->plugins([
                \BezhanSalleh\FilamentShield\FilamentShieldPlugin::make(),
            ])
            // Daftarkan semua widget sebagai Livewire component (untuk Header Widgets di masing-masing modul)
            // tanpa menumpuk semuanya ke Dashboard Utama
            ->discoverLivewireComponents(in: app_path('Filament/Admin/Widgets'), for: 'App\\Filament\\Admin\\Widgets')
            ->discoverLivewireComponents(in: app_path('Filament/Admin/Resources/AdminResource/Widgets'), for: 'App\\Filament\\Admin\\Resources\\AdminResource\\Widgets')
            ->widgets([
                OrderOperationsOverview::class,
                StatistikPenjualanChart::class,
                StatistikPembelianChart::class,
                ProductionMonitoringWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
