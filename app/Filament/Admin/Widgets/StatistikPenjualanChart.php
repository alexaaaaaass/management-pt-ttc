<?php

namespace App\Filament\Admin\Widgets;

use App\Support\AppCache;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\DB;

class StatistikPenjualanChart extends ChartWidget
{
    protected static ?string $heading = 'Statistik Penjualan (IDR)';

    protected static ?int $sort = 3;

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

        $monthlySales = AppCache::rememberWidget("chart_sales:{$year}", function () use ($year): array {
            $series = array_fill(1, 12, 0.0);
            $start = "{$year}-01-01";
            $end = "{$year}-12-31";

            try {
                if (AppCache::hasTable('sales_orders')) {
                    $records = DB::table('sales_orders')
                        ->whereNull('deleted_at')
                        ->where(function ($q) use ($start, $end) {
                            $q->whereBetween('tanggal_po', [$start, $end])
                                ->orWhere(function ($q2) use ($start, $end) {
                                    $q2->whereNull('tanggal_po')
                                        ->whereBetween('created_at', ["{$start} 00:00:00", "{$end} 23:59:59"]);
                                });
                        })
                        ->selectRaw('
                            CASE
                                WHEN tanggal_po IS NOT NULL THEN MONTH(tanggal_po)
                                ELSE MONTH(created_at)
                            END as bulan,
                            SUM(COALESCE(qty, 0) * COALESCE(harga_pcs, 0)) as total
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
            $data[] = $monthlySales[$m];
        }

        return [
            'datasets' => [
                [
                    'label' => 'Penjualan (IDR)',
                    'data' => $data,
                    'backgroundColor' => '#4f46e5',
                    'hoverBackgroundColor' => '#4338ca',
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
