<?php

namespace App\Filament\Admin\Widgets;

use App\Models\Invoice;
use App\Models\MasterCOA;
use App\Models\PoBilling;
use App\Models\PoBillPay;
use App\Models\SalesOrder;
use App\Models\TransKas;
use App\Models\TransKasBank;
use App\Support\AppCache;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\DB;

class StatsOverview extends BaseWidget
{
    protected static ?int $sort = 1;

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
        $cached = AppCache::rememberWidget('stats_overview', function (): array {
            return [
                'kasBank'   => $this->calculateKasBank(),
                'penjualan' => $this->calculatePenjualanBulanIni(),
                'piutang'   => $this->calculatePiutang(),
                'hutang'    => $this->calculateHutang(),
            ];
        });

        $kasBank = $cached['kasBank'];
        $penjualan = $cached['penjualan'];
        $piutang = $cached['piutang'];
        $hutang = $cached['hutang'];

        return [
            Stat::make('Kas & Bank', 'Rp ' . number_format($kasBank, 0, ',', '.'))
                ->description('Likuiditas kas & rekening')
                ->descriptionIcon('heroicon-m-wallet')
                ->chart([30, 42, 45, 55, 62, 70, 85])
                ->color('success'),

            Stat::make('Penjualan Bulan Ini' . ($penjualan['label_extra'] ? ' ' . $penjualan['label_extra'] : ''), 'Rp ' . number_format($penjualan['nominal'], 0, ',', '.'))
                ->description($penjualan['count'] . ' faktur diterbitkan')
                ->descriptionIcon('heroicon-m-arrow-trending-up')
                ->chart([15, 25, 38, 48, 62, 75, 90])
                ->color('primary'),

            Stat::make('Piutang Usaha (AR)', 'Rp ' . number_format($piutang['nominal'], 0, ',', '.'))
                ->description($piutang['overdue_count'] > 0
                    ? $piutang['overdue_count'] . ' tagihan jatuh tempo!'
                    : $piutang['unpaid_count'] . ' tagihan belum lunas')
                ->descriptionIcon('heroicon-m-clock')
                ->chart([80, 75, 68, 60, 52, 45, 38])
                ->color($piutang['overdue_count'] > 0 ? 'danger' : 'warning'),

            Stat::make('Hutang Usaha (AP)', 'Rp ' . number_format($hutang['nominal'], 0, ',', '.'))
                ->description($hutang['count'] . ' tagihan vendor aktif')
                ->descriptionIcon('heroicon-m-credit-card')
                ->chart([60, 55, 50, 42, 38, 35, 28])
                ->color('danger'),
        ];
    }

    private function calculateKasBank(): float
    {
        try {
            if (AppCache::hasTable('master_coas')) {
                $cashCoaIds = MasterCOA::query()
                    ->where('status', 'aktif')
                    ->where('kode_akun', 'like', '1%')
                    ->where(function ($q) {
                        $q->where('kode_akun', 'like', '101.00%')
                            ->orWhere('kode_akun', 'like', '101.10%')
                            ->orWhere('kode_akun', 'like', '111%')
                            ->orWhere('kode_akun', 'like', '110%')
                            ->orWhere('account_class', 'like', '%Cash%')
                            ->orWhere('account_class', 'like', '%Bank%');
                    })
                    ->pluck('id');

                if ($cashCoaIds->isNotEmpty()) {
                    $opening = (float) MasterCOA::whereIn('id', $cashCoaIds)
                        ->sum(DB::raw('COALESCE(saldo_debit, 0) - COALESCE(saldo_kredit, 0)'));

                    $movements = AppCache::hasTable('coa_movements')
                        ? (float) DB::table('coa_movements')
                            ->whereIn('coa_id', $cashCoaIds)
                            ->sum(DB::raw('COALESCE(debit, 0) - COALESCE(kredit, 0)'))
                        : 0.0;

                    $total = $opening + $movements;
                    if ($total > 0) {
                        return round($total, 2);
                    }
                }
            }

            $totalKas = 0;
            if (AppCache::hasTable('trans_kas')) {
                $kasRow = TransKas::nonMirror()
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipe_transaksi = 'KAS_MASUK' THEN nominal ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN tipe_transaksi = 'KAS_KELUAR' THEN nominal ELSE 0 END), 0) as net")
                    ->value('net');
                $totalKas += (float) ($kasRow ?? 0);
            }

            if (AppCache::hasTable('trans_kas_banks')) {
                $bankRow = TransKasBank::nonMirror()
                    ->selectRaw("COALESCE(SUM(CASE WHEN tipe_transaksi = 'BANK_MASUK' THEN nominal ELSE 0 END), 0) - COALESCE(SUM(CASE WHEN tipe_transaksi = 'BANK_KELUAR' THEN nominal ELSE 0 END), 0) as net")
                    ->value('net');
                $totalKas += (float) ($bankRow ?? 0);
            }

            return (float) max(0, $totalKas);
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    private function calculatePenjualanBulanIni(): array
    {
        try {
            if (! AppCache::hasTable('invoices')) {
                return ['nominal' => 0, 'count' => 0, 'label_extra' => ''];
            }

            $start = now()->startOfMonth()->toDateString();
            $end = now()->endOfMonth()->toDateString();

            $row = DB::table('invoices')
                ->whereBetween('tanggal_invoice', [$start, $end])
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(grand_total), 0) as nominal')
                ->first();

            $count = (int) ($row->cnt ?? 0);
            $nominal = (float) ($row->nominal ?? 0);

            if ($count === 0) {
                $allRow = DB::table('invoices')
                    ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(grand_total), 0) as nominal')
                    ->first();
                return [
                    'nominal'     => (float) ($allRow->nominal ?? 0),
                    'count'       => (int) ($allRow->cnt ?? 0),
                    'label_extra' => '(Akumulasi)',
                ];
            }

            return [
                'nominal'     => $nominal,
                'count'       => $count,
                'label_extra' => '',
            ];
        } catch (\Throwable $e) {
            return ['nominal' => 0, 'count' => 0, 'label_extra' => ''];
        }
    }

    private function calculatePiutang(): array
    {
        try {
            if (! AppCache::hasTable('invoices')) {
                return ['nominal' => 0, 'unpaid_count' => 0, 'overdue_count' => 0];
            }

            $today = now()->toDateString();
            $row = DB::table('invoices')
                ->where('status', '!=', 'PAID')
                ->selectRaw(
                    'COALESCE(SUM(CASE WHEN sisa_tagihan > 0 OR sisa_tagihan IS NULL THEN COALESCE(sisa_tagihan, grand_total, 0) ELSE 0 END), 0) as nominal, '
                    . 'SUM(CASE WHEN sisa_tagihan > 0 OR sisa_tagihan IS NULL THEN 1 ELSE 0 END) as unpaid_cnt, '
                    . 'SUM(CASE WHEN tanggal_jatuh_tempo IS NOT NULL AND DATE(tanggal_jatuh_tempo) < ? THEN 1 ELSE 0 END) as overdue_cnt',
                    [$today]
                )
                ->first();

            return [
                'nominal'       => (float) ($row->nominal ?? 0),
                'unpaid_count'  => (int) ($row->unpaid_cnt ?? 0),
                'overdue_count' => (int) ($row->overdue_cnt ?? 0),
            ];
        } catch (\Throwable $e) {
            return ['nominal' => 0, 'unpaid_count' => 0, 'overdue_count' => 0];
        }
    }

    private function calculateHutang(): array
    {
        try {
            if (! AppCache::hasTable('po_billings')) {
                return ['nominal' => 0, 'count' => 0];
            }

            $billRow = DB::table('po_billings')
                ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(grand_total), 0) as total')
                ->first();

            $totalPaid = AppCache::hasTable('po_bill_pays')
                ? (float) DB::table('po_bill_pays')->sum('total_pembayaran')
                : 0.0;

            return [
                'nominal' => max(0.0, (float) ($billRow->total ?? 0) - $totalPaid),
                'count'   => (int) ($billRow->cnt ?? 0),
            ];
        } catch (\Throwable $e) {
            return ['nominal' => 0, 'count' => 0];
        }
    }

    private function calculatePesananAktif(): array
    {
        try {
            if (! Schema::hasTable('sales_orders')) {
                return ['count' => 0, 'total' => 0];
            }

            $total = SalesOrder::count();
            $active = SalesOrder::whereNull('deleted_at')->count();

            return [
                'count' => $active,
                'total' => $total,
            ];
        } catch (\Throwable $e) {
            return ['count' => 0, 'total' => 0];
        }
    }
}
