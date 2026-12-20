<?php

namespace App\Filament\Admin\Widgets;

use App\Support\AppCache;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class StatistikPembelianChart extends ChartWidget
{
    protected static ?string $heading = 'Statistik Pembelian (IDR)';

    protected static ?int $sort = 4;

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = true;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'md' => 1,
    ];

    protected static ?string $maxHeight = '280px';

    protected function getFilters(): ?array
    {
        $currentYear = (int) now()->year;

        return [
            (string) $currentYear => "Tahun $currentYear",
            (string) ($currentYear - 1) => "Tahun " . ($currentYear - 1),
        ];
    }

    protected function getData(): array
    {
        $year = (int) ($this->filter ?: now()->year);

        $monthlyPurchase = AppCache::rememberWidget("chart_purchase:{$year}", function () use ($year): array {
            $series = array_fill(1, 12, 0.0);
            $start = "{$year}-01-01";
            $end = "{$year}-12-31";

            try {
                if (AppCache::hasTable('purchase_orders') && AppCache::hasTable('purchase_order_items')) {
                    $records = DB::table('purchase_order_items')
                        ->join('purchase_orders', 'purchase_order_items.purchase_order_id', '=', 'purchase_orders.id')
                        ->where(function ($q) use ($start, $end) {
                            $q->whereBetween('purchase_orders.po_date', [$start, $end])
                                ->orWhere(function ($q2) use ($start, $end) {
                                    $q2->whereNull('purchase_orders.po_date')
                                        ->whereBetween('purchase_orders.created_at', ["{$start} 00:00:00", "{$end} 23:59:59"]);
                                });
                        })
                        ->selectRaw('
                            CASE
                                WHEN purchase_orders.po_date IS NOT NULL THEN MONTH(purchase_orders.po_date)
                                ELSE MONTH(purchase_orders.created_at)
                            END as bulan,
                            SUM(COALESCE(purchase_order_items.total, COALESCE(purchase_order_items.qty_po, 0) * COALESCE(purchase_order_items.price, 0))) as total
                        ')
                        ->groupBy('bulan')
                        ->pluck('total', 'bulan');

                    foreach ($records as $bulan => $total) {
                        $b = (int) $bulan;
                        if ($b >= 1 && $b <= 12) {
                            $series[$b] = (float) $total;
                        }
                    }
                }
            } catch (\Throwable $e) {
            }

            return $series;
        });

        $labels = [];
        $data = [];
        for ($m = 1; $m <= 12; $m++) {
            $labels[] = date('M', mktime(0, 0, 0, $m, 1));
            $data[] = $monthlyPurchase[$m];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Pembelian (IDR)',
                    'data' => $data,
                    'backgroundColor' => '#f43f5e',
                    'hoverBackgroundColor' => '#e11d48',
                    'borderRadius' => 6,
                    'borderSkipped' => false,
                    'maxBarThickness' => 36,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }
}
