<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FinishGoodStock;
use App\Models\Invoice;
use App\Models\InvPayment;
use App\Models\MasterSpk;
use App\Models\MaterialStock;
use App\Models\PoBilling;
use App\Models\PoBillPay;
use App\Models\SalesOrder;
use App\Models\User;
use App\Support\AppCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * Ringkasan KPI Dashboard Utama ERP TTC untuk Frontend Next.js.
     * - Hasil agregasi di-cache melalui AppCache (auto-invalidasi saat transaksi berubah).
     * - Mendukung filter opsional ?period=YYYY-MM.
     * - KPI finansial hanya dikirim ke role Finance / Direktur / Super Admin (atau pemegang izin invoice/po::billing).
     */
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(
            $user && ($user->hasAnyRole(User::DIVISION_ROLES) || (! $user->isEmployeeOnly() && $user->getAllPermissions()->isNotEmpty())),
            403,
            'Anda tidak memiliki izin mengakses ringkasan dashboard ERP.'
        );

        $period = trim((string) $request->input('period', ''));
        if ($period !== '' && ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            $period = '';
        }

        $canViewFinance = $user->hasAnyRole(['super_admin', 'direktur', 'finance'])
            || $user->can('view_any_invoice')
            || $user->can('view_any_po::billing');

        $canViewOperations = $user->hasAnyRole(['super_admin', 'direktur', 'marketing', 'ppic', 'warehouse', 'purchasing', 'pracetak', 'printing', 'die_making', 'finishing'])
            || $user->can('view_any_sales::order')
            || $user->can('view_any_finish::good::stock')
            || $user->can('view_any_material::stock')
            || $user->can('view_any_surat::perintah::kerja');

        $cacheKey = 'api_dashboard_summary_' . ($period !== '' ? $period : 'all');
        $cached = AppCache::rememberWidget($cacheKey, function () use ($period): array {
            $invoiceQuery = Invoice::query();
            $paymentQuery = InvPayment::where('status', 'SUCCESS');
            $poBillingQuery = PoBilling::query();
            $poBillPayQuery = PoBillPay::query();
            $soQuery = SalesOrder::query();

            if ($period !== '') {
                [$year, $month] = array_map('intval', explode('-', $period));
                $invoiceQuery->whereYear('created_at', $year)->whereMonth('created_at', $month);
                $paymentQuery->whereYear('created_at', $year)->whereMonth('created_at', $month);
                $poBillingQuery->whereYear('tanggal_transaksi', $year)->whereMonth('tanggal_transaksi', $month);
                $poBillPayQuery->whereYear('tanggal_pembayaran', $year)->whereMonth('tanggal_pembayaran', $month);
                $soQuery->whereYear('tanggal_po', $year)->whereMonth('tanggal_po', $month);
            }

            $totalTagihanPo = (float) $poBillingQuery->sum('grand_total');
            $totalPembayaranPo = (float) $poBillPayQuery->sum('total_pembayaran');

            $recentSpks = MasterSpk::with(['salesOrder.customer', 'salesOrder.itemable'])
                ->latest('id')
                ->limit(10)
                ->get()
                ->map(function (MasterSpk $spk) {
                    return [
                        'id'                => $spk->id,
                        'no_spk'            => $spk->no_spk,
                        'no_sales_order'    => $spk->salesOrder?->no_sales_order,
                        'customer'          => $spk->salesOrder?->customer?->nama_customer,
                        'product_name'      => $spk->salesOrder?->product_name,
                        'target_qty'        => (float) ($spk->salesOrder?->qty ?? 0),
                        'total_good_packed' => (float) $spk->total_good_packed,
                        'on_hand_stock'     => (float) $spk->on_hand_stock,
                        'status'            => $spk->status ?? 'In Progress',
                    ];
                })
                ->values()
                ->all();

            return [
                'finance' => [
                    'total_tagihan_invoice'    => (float) $invoiceQuery->sum('grand_total'),
                    'total_penerimaan_invoice' => (float) $paymentQuery->sum('nominal_bayar'),
                    'total_piutang_customer'   => (float) $invoiceQuery->sum('sisa_tagihan'),
                    'total_hutang_supplier'    => max(0.0, $totalTagihanPo - $totalPembayaranPo),
                    'total_pembayaran_po'      => $totalPembayaranPo,
                ],
                'operations' => [
                    'total_sales_orders'       => (int) $soQuery->count(),
                    'total_finish_good_stock'  => (float) FinishGoodStock::sum('on_hand'),
                    'low_material_stock_count' => (int) MaterialStock::whereHas('item', function ($q) {
                        $q->whereColumn('material_stocks.on_hand', '<', 'master_items.min_stock');
                    })->count(),
                ],
                'recent_spks' => $recentSpks,
            ];
        });

        $kpis = [];
        if ($canViewFinance) {
            $kpis = array_merge($kpis, $cached['finance']);
        }
        if ($canViewOperations) {
            $kpis = array_merge($kpis, $cached['operations']);
        }

        return $this->ok([
            'period'      => $period !== '' ? $period : 'all',
            'kpis'        => $kpis,
            'recent_spks' => $canViewOperations ? $cached['recent_spks'] : [],
        ]);
    }
}
