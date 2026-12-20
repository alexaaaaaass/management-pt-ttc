<?php

namespace App\Filament\Admin\Widgets;

use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Support\AppCache;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class OrderOperationsOverview extends BaseWidget
{
    protected static ?int $sort = 2;

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = true;

    protected int | string | array $columns = [
        'default' => 1,
        'sm' => 2,
        'lg' => 4,
        'xl' => 4,
    ];

    protected function getStats(): array
    {
        $metrics = AppCache::rememberWidget('order_operations_overview', function (): array {
            $soRow = AppCache::hasTable('sales_orders')
                ? DB::table('sales_orders')
                    ->whereNull('deleted_at')
                    ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(COALESCE(qty, 0) * COALESCE(harga_pcs, 0)), 0) as total')
                    ->first()
                : null;

            $poCount = AppCache::hasTable('purchase_orders')
                ? (int) DB::table('purchase_orders')->count()
                : 0;

            $poNominal = AppCache::hasTable('purchase_order_items')
                ? (float) DB::table('purchase_order_items')
                    ->selectRaw('COALESCE(SUM(COALESCE(total, COALESCE(qty_po, 0) * COALESCE(price, 0))), 0) as total')
                    ->value('total')
                : 0.0;

            $prRow = AppCache::hasTable('purchase_requests')
                ? DB::table('purchase_requests')
                    ->selectRaw("COUNT(*) as total_cnt, SUM(CASE WHEN status = 'deotorisasi' THEN 1 ELSE 0 END) as pending_cnt")
                    ->first()
                : null;

            return [
                'total_so'   => (int) ($soRow->cnt ?? 0),
                'so_nominal' => (float) ($soRow->total ?? 0),
                'total_po'   => $poCount,
                'po_nominal' => $poNominal,
                'total_pr'   => (int) ($prRow->total_cnt ?? 0),
                'pending_pr' => (int) ($prRow->pending_cnt ?? 0),
            ];
        });

        $totalSo = $metrics['total_so'];
        $totalPo = $metrics['total_po'];
        $pendingPr = $metrics['pending_pr'];
        $totalPr = $metrics['total_pr'];
        $soNominal = $metrics['so_nominal'];
        $poNominal = $metrics['po_nominal'];

        $soDesc = $soNominal > 0
            ? 'Total Nilai: ' . $this->formatSingkatRupiah($soNominal)
            : 'Semua sales order pelanggan';

        $poDesc = $poNominal > 0
            ? 'Total Belanja: ' . $this->formatSingkatRupiah($poNominal)
            : 'Semua purchase order supplier';

        return [
            Stat::make(
                'Total Sales Order',
                number_format($totalSo, 0, ',', '.')
            )
                ->description($soDesc)
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->chart([20, 28, 35, 42, 55, 68, 80])
                ->color('success'),

            Stat::make(
                'Total Purchase Order',
                number_format($totalPo, 0, ',', '.')
            )
                ->description($poDesc)
                ->descriptionIcon('heroicon-m-shopping-cart')
                ->chart([15, 22, 30, 45, 52, 60, 75])
                ->color('primary'),

            Stat::make(
                'Pengajuan Purchase Request',
                number_format($pendingPr, 0, ',', '.')
            )
                ->description($pendingPr > 0 ? 'Menunggu approval / otorisasi' : 'Tidak ada antrean approval')
                ->descriptionIcon('heroicon-m-clock')
                ->chart([40, 35, 30, 25, 20, 15, 10])
                ->color($pendingPr > 0 ? 'warning' : 'gray'),

            Stat::make(
                'Total Purchase Request',
                number_format($totalPr, 0, ',', '.')
            )
                ->description('Semua pengajuan PR')
                ->descriptionIcon('heroicon-m-document-text')
                ->chart([10, 18, 25, 32, 40, 50, 65])
                ->color('info'),
        ];
    }

    private function formatSingkatRupiah(float $val): string
    {
        if ($val >= 1000000000) {
            return 'Rp ' . number_format($val / 1000000000, 1, ',', '.') . ' Milyar';
        }
        if ($val >= 1000000) {
            return 'Rp ' . number_format($val / 1000000, 1, ',', '.') . ' Juta';
        }
        return 'Rp ' . number_format($val, 0, ',', '.');
    }
}
