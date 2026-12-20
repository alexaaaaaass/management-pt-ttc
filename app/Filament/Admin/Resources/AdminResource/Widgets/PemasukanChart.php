<?php

namespace App\Filament\Admin\Resources\AdminResource\Widgets;

use App\Models\InvPayment;
use App\Models\TransKas;
use App\Support\AppCache;
use Filament\Widgets\ChartWidget;

class PemasukanChart extends ChartWidget
{
    protected static ?string $heading = 'Grafik Arus Kas Masuk (Pemasukan)';

    protected static ?int $sort = 5;

    protected static ?string $pollingInterval = null;

    protected static bool $isLazy = true;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'md' => 1,
    ];

    protected function getData(): array
    {
        $currentYear = now()->year;

        $data = AppCache::rememberWidget("chart_pemasukan:{$currentYear}", function () use ($currentYear): array {
            $start = "{$currentYear}-01-01";
            $end = "{$currentYear}-12-31";

            $invPayments = [];
            if (AppCache::hasTable('inv_payments')) {
                $invPayments = InvPayment::query()
                    ->selectRaw('MONTH(tanggal_bayar) as bulan, SUM(nominal_bayar) as total')
                    ->whereBetween('tanggal_bayar', [$start, $end])
                    ->groupByRaw('MONTH(tanggal_bayar)')
                    ->pluck('total', 'bulan')
                    ->all();
            }

            $kasMasuks = [];
            if (AppCache::hasTable('trans_kas')) {
                $kasMasuks = TransKas::query()
                    ->nonMirror()
                    ->selectRaw('MONTH(tanggal_transaksi) as bulan, SUM(nominal) as total')
                    ->where('tipe_transaksi', 'KAS_MASUK')
                    ->whereBetween('tanggal_transaksi', [$start, $end])
                    ->groupByRaw('MONTH(tanggal_transaksi)')
                    ->pluck('total', 'bulan')
                    ->all();
            }

            $series = [];
            for ($bulan = 1; $bulan <= 12; $bulan++) {
                $series[] = (float) (($invPayments[$bulan] ?? 0) + ($kasMasuks[$bulan] ?? 0));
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
                    'label' => 'Total Pemasukan (IDR)',
                    'data' => $data,
                    'fill' => true,
                    'borderColor' => '#2563eb',
                    'backgroundColor' => 'rgba(37, 99, 235, 0.15)',
                    'borderWidth' => 3,
                    'tension' => 0.45,
                    'pointBackgroundColor' => '#2563eb',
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
