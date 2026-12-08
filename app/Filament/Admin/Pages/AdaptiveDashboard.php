<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\AdminResource\Widgets\ProductionMonitoringWidget;
use App\Filament\Admin\Widgets\OrderOperationsOverview;
use App\Filament\Admin\Widgets\PiutangJatuhTempoWidget;
use App\Filament\Admin\Widgets\PracetakOverviewWidget;
use App\Filament\Admin\Widgets\PracetakStageChart;
use App\Filament\Admin\Widgets\StatistikPembelianChart;
use App\Filament\Admin\Widgets\StatistikPenjualanChart;
use App\Filament\Admin\Widgets\StockMinimumAlertWidget;
use App\Services\Dashboard\RoleDashboardService;
use Filament\Pages\Dashboard as BaseDashboard;

class AdaptiveDashboard extends BaseDashboard
{
    protected static string $view = 'filament.admin.pages.adaptive-dashboard';

    public bool $showSalary = false;

    public function getTitle(): string
    {
        $user = auth()->user();
        if (! $user) {
            return 'Dashboard';
        }

        $role = $user->getPrimaryDashboardRole();

        return match ($role) {
            'karyawan' => 'Dashboard Saya',
            default    => 'Dashboard · ' . (RoleDashboardService::ROLE_LABELS[$role] ?? 'ERP'),
        };
    }

    public function toggleSalary(): void
    {
        $this->showSalary = ! $this->showSalary;
    }

    public function getDashboardContextProperty(): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        return app(RoleDashboardService::class)->buildForUser($user);
    }

    /**
     * Routing widget grafik/tabel secara adaptif berdasarkan peran pengguna.
     * Karyawan (ESS-only) TIDAK memuat widget operasional ERP agar tetap bersih dan personal.
     */
    public function getWidgets(): array
    {
        $user = auth()->user();
        if (! $user) {
            return [];
        }

        return match ($user->getPrimaryDashboardRole()) {
            'karyawan', 'hrd' => [],
            'finance'         => [
                PiutangJatuhTempoWidget::class,
                StatistikPenjualanChart::class,
                StatistikPembelianChart::class,
            ],
            'marketing'       => [
                OrderOperationsOverview::class,
                StatistikPenjualanChart::class,
            ],
            'purchasing'      => [
                StatistikPembelianChart::class,
                StockMinimumAlertWidget::class,
            ],
            'ppic'            => [
                OrderOperationsOverview::class,
                ProductionMonitoringWidget::class,
            ],
            'pracetak'        => [
                PracetakOverviewWidget::class,
                PracetakStageChart::class,
            ],
            'printing', 'die_making', 'finishing' => [
                ProductionMonitoringWidget::class,
            ],
            'warehouse'       => [
                StockMinimumAlertWidget::class,
            ],
            default           => [
                OrderOperationsOverview::class,
                StatistikPenjualanChart::class,
                StatistikPembelianChart::class,
                ProductionMonitoringWidget::class,
            ],
        };
    }
}
