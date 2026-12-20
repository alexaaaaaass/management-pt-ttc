<?php

namespace App\Filament\Admin\Resources\AdminResource\Widgets;

use App\Models\OperasionalPay;
use App\Models\PoBillPay;
use App\Models\TransKas;
use App\Support\AppCache;
use Filament\Widgets\ChartWidget;

class PengeluaranChart extends ChartWidget
{
    protected static ?string $heading = 'Grafik Arus Kas Keluar (Pengeluaran)';

    protected static ?int $sort = 6;

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = true;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'md' => 1,
    ];

    protected function getData(): array
    {
        $currentYear = now()->year;

        $data = AppCache::rememberWidget("chart_pengeluaran:{$currentYear}", function () use ($currentYear): array {
            $start = "{$currentYear}-01-01";
            $end = "{$currentYear}-12-31";

            $poBills = [];
            if (AppCache::hasTable('po_bill_pays')) {
                $poBills = PoBillPay::query()
                    ->selectRaw('MONTH(tanggal_pembayaran) as bulan, SUM(total_pembayaran) as total')
                    ->whereBetween('tanggal_pembayaran', [$start, $end])
                    ->groupByRaw('MONTH(tanggal_pembayaran)')
                    ->pluck('total', 'bulan')
                    ->all();
            }

            $operasionals = [];
            if (AppCache::hasTable('operasional_pays')) {
                $operasionals = OperasionalPay::query()
                    ->approved()
                    ->where('status', 'ACTIVE')
                    ->selectRaw('MONTH(tanggal_transaksi) as bulan, SUM(nominal) as total')
                    ->whereBetween('tanggal_transaksi', [$start, $end])
                    ->groupByRaw('MONTH(tanggal_transaksi)')
                    ->pluck('total', 'bulan')
                    ->all();
            }

            $kasKeluars = [];
            if (AppCache::hasTable('trans_kas')) {
                $kasKeluars = TransKas::query()
                    ->nonMirror()
                    ->selectRaw('MONTH(tanggal_transaksi) as bulan, SUM(nominal) as total')
                    ->where('tipe_transaksi', 'KAS_KELUAR')
                    ->whereBetween('tanggal_transaksi', [$start, $end])
                    ->groupByRaw('MONTH(tanggal_transaksi)')
                    ->pluck('total', 'bulan')
                    ->all();
            }

            $series = [];
            for ($bulan = 1; $bulan <= 12; $bulan++) {
                $series[] = (float) (($poBills[$bulan] ?? 0) + ($operasionals[$bulan] ?? 0) + ($kasKeluars[$bulan] ?? 0));
            }

            return $series;
        });

        $labels = [];
        for ($bulan = 1; $bulan <= 12; $bulan++) {
            $labels[] = date('M', mktime(0, 0, 0, $bulan, 1));
        }

        return [
            'datasets' => [
                [
                    'label' => 'Total Pengeluaran (IDR)',
                    'data' => $data,
                    'fill' => true,
                    'borderColor' => '#f43f5e',
                    'backgroundColor' => 'rgba(244, 63, 94, 0.15)',
                    'borderWidth' => 3,
                    'tension' => 0.45,
                    'pointBackgroundColor' => '#f43f5e',
                    'pointBorderColor' => '#ffffff',
                    'pointBorderWidth' => 2,
                    'pointRadius' => 4,
                    'pointHoverRadius' => 7,
                ],
            ],
            'labels' => $labels,
        ];
    }

    protected function getOptions(): array
    {
        return [
            'animation' => [
                'duration' => 450,
                'easing' => 'easeOutQuart',
            ],
            'elements' => [
                'line' => [
                    'tension' => 0.45,
                ],
            ],
            'plugins' => [
                'legend' => [
                    'display' => true,
                    'position' => 'top',
                ],
            ],
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                    'grid' => [
                        'color' => 'rgba(148, 163, 184, 0.15)',
                    ],
                ],
                'x' => [
                    'grid' => [
                        'display' => false,
                    ],
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }
}
