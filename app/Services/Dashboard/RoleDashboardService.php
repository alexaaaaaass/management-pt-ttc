<?php

namespace App\Services\Dashboard;

use App\Models\Absensi;
use App\Models\Customer;
use App\Models\Cuti;
use App\Models\DieMaking;
use App\Models\ErrorProduction;
use App\Models\FinishGoodItem;
use App\Models\FinishGoodStock;
use App\Models\Gaji;
use App\Models\ImrFinish;
use App\Models\IMRPrinting;
use App\Models\Invoice;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\MasterFinishing;
use App\Models\MasterSpk;
use App\Models\MasterSupplier;
use App\Models\MaterialStock;
use App\Models\MesinDieMaking;
use App\Models\NpbRequest;
use App\Models\OrderConfirmation;
use App\Models\Packaging;
use App\Models\PenerimaanBarang;
use App\Models\PengPinjaman;
use App\Models\PoBilling;
use App\Models\PracetakMaterialStock;
use App\Models\PracetakPlateArchive;
use App\Models\PracetakProcess;
use App\Models\Printing;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Models\SubcountIn;
use App\Models\SubcountOut;
use App\Models\SuratJalan;
use App\Models\User;
use App\Services\Finance\FinancialReportService;
use App\Services\HR\EmployeeSelfService;
use App\Support\AppCache;
use Illuminate\Support\Facades\Cache;

class RoleDashboardService
{
    public const ROLE_LABELS = [
        'super_admin' => 'Super Admin · Executive',
        'direktur'    => 'Direktur · Executive Overview',
        'hrd'         => 'HRD & Personalia',
        'finance'     => 'Finance & Accounting',
        'marketing'   => 'Marketing & Sales',
        'purchasing'  => 'Purchasing & Pengadaan',
        'ppic'        => 'PPIC & Perencanaan Produksi',
        'pracetak'    => 'Unit Pra Cetak',
        'printing'    => 'Unit Printing',
        'die_making'  => 'Unit Die Making',
        'finishing'   => 'Unit Finishing & Packaging',
        'warehouse'   => 'Warehouse & Dispatch',
        'karyawan'    => 'Portal Karyawan',
    ];

    public static function greetingForHour(int $hour): string
    {
        $normalized = (($hour % 24) + 24) % 24;

        return match (true) {
            $normalized >= 4 && $normalized < 11  => 'Selamat Pagi',
            $normalized >= 11 && $normalized < 15 => 'Selamat Siang',
            $normalized >= 15 && $normalized < 18 => 'Selamat Sore',
            default                               => 'Selamat Malam',
        };
    }

    public function buildForUser(User $user): array
    {
        $primaryRole = $user->getPrimaryDashboardRole();
        $essService = app(EmployeeSelfService::class);
        $karyawan = $essService->getKaryawanForUser($user);
        $essOverview = $karyawan ? $essService->getEmployeeOverview($karyawan) : null;

        $tz = config('app.timezone', 'Asia/Jakarta') ?: 'Asia/Jakarta';
        $greeting = self::greetingForHour(now($tz)->hour);

        $roleBundle = $primaryRole === 'karyawan'
            ? ['kpis' => [], 'shortcuts' => []]
            : $this->getRoleWorkspaceData($primaryRole);

        return [
            'greeting'      => $greeting,
            'user_name'     => $user->name ?: $karyawan?->nama,
            'primary_role'  => $primaryRole,
            'role_label'    => self::ROLE_LABELS[$primaryRole] ?? ucfirst($primaryRole),
            'all_roles'     => $user->getRoleNames()->all(),
            'is_ess_only'   => $primaryRole === 'karyawan',
            'karyawan'      => $karyawan,
            'ess'           => $essOverview,
            'kpis'          => $roleBundle['kpis'],
            'shortcuts'     => $roleBundle['shortcuts'],
        ];
    }

    protected function getRoleWorkspaceData(string $role): array
    {
        return AppCache::rememberRoleDashboard($role, function () use ($role) {
            $fmtRp = fn (float $v) => 'Rp ' . number_format($v, 0, ',', '.');
            $monthStart = now()->startOfMonth()->format('Y-m-d 00:00:00');

            return match ($role) {
                'hrd' => $this->buildHrdData($monthStart),
                'finance' => $this->buildFinanceData($fmtRp),
                'marketing' => $this->buildMarketingData($monthStart),
                'purchasing' => $this->buildPurchasingData($monthStart),
                'ppic' => $this->buildPpicData(),
                'pracetak' => $this->buildPracetakData(),
                'printing' => $this->buildPrintingData($monthStart),
                'die_making' => $this->buildDieMakingData($monthStart),
                'finishing' => $this->buildFinishingData($monthStart),
                'warehouse' => $this->buildWarehouseData($monthStart),
                default => $this->buildExecutiveData($fmtRp),
            };
        });
    }

    protected function buildExecutiveData(callable $fmtRp): array
    {
        $cb = $this->safe(fn () => app(FinancialReportService::class)->getCashBankBalancesSummary()['total_all'] ?? 0.0, 0.0);
        $arStats = $this->safe(function () {
            $today = now()->toDateString();

            return Invoice::query()
                ->where('sisa_tagihan', '>', 0.01)
                ->selectRaw(
                    'COUNT(*) as total_count, COALESCE(SUM(sisa_tagihan), 0) as total_ar, SUM(CASE WHEN tanggal_jatuh_tempo IS NOT NULL AND DATE(tanggal_jatuh_tempo) < ? THEN 1 ELSE 0 END) as overdue_count',
                    [$today]
                )
                ->first();
        }, null);
        $openArTotal = (float) ($arStats->total_ar ?? 0);
        $openArCount = (int) ($arStats->total_count ?? 0);
        $overdueArCount = (int) ($arStats->overdue_count ?? 0);

        $arSub = $openArCount > 0
            ? ($overdueArCount > 0
                ? "{$openArCount} invoice belum lunas · {$overdueArCount} lewat jatuh tempo"
                : "{$openArCount} invoice belum lunas · belum jatuh tempo")
            : 'Seluruh invoice customer sudah lunas';

        $npbPending = $this->safe(fn () => AppCache::badgeNpbPending(), 0);
        $spkAktif = $this->safe(fn () => MasterSpk::count(), 0);

        return [
            'kpis' => [
                ['label' => 'Saldo Kas & Bank', 'value' => $fmtRp((float) $cb), 'sub' => 'Total seluruh rekening aktif (101.xxx)', 'accent' => 'emerald', 'url' => url('/admin/coa-ledgers')],
                ['label' => 'Piutang Belum Tertagih (AR)', 'value' => $fmtRp($openArTotal), 'sub' => $arSub, 'accent' => $overdueArCount > 0 ? 'rose' : 'blue', 'url' => url('/admin/laporan-hutang-piutang')],
                ['label' => 'NPB Menunggu Review', 'value' => "{$npbPending} dok", 'sub' => 'Antrean persetujuan biaya operasional', 'accent' => $npbPending > 0 ? 'amber' : 'emerald', 'url' => url('/admin/npb-approvals')],
                ['label' => 'Total SPK Produksi', 'value' => "{$spkAktif} SPK", 'sub' => 'Monitoring progres seluruh divisi', 'accent' => 'violet', 'url' => url('/admin/surat-perintah-kerjas')],
            ],
            'shortcuts' => [
                ['label' => 'Laporan Laba Rugi', 'url' => url('/admin/laporan-laba-rugi')],
                ['label' => 'Neraca Keuangan', 'url' => url('/admin/laporan-neraca')],
                ['label' => 'Dashboard HRD', 'url' => url('/admin/hrd-dashboard-page')],
                ['label' => 'Approval HRD', 'url' => url('/admin/hrd-approval-page')],
                ['label' => 'Approval NPB', 'url' => url('/admin/npb-approvals')],
                ['label' => 'Laporan Produksi Harian', 'url' => url('/admin/laporan-produksi-harian')],
            ],
        ];
    }

    protected function buildHrdData(string $monthStart): array
    {
        $pendingCuti = $this->safe(fn () => Cuti::where('status', 'Pending')->count(), 0);
        $pendingIzin = $this->safe(fn () => Izin::where('status', 'Pending')->count(), 0);
        $pendingLembur = $this->safe(fn () => Lembur::where('status', 'Pending')->count(), 0);
        $pendingPinjam = $this->safe(fn () => PengPinjaman::where('status', 'Pending')->count(), 0);
        $totalPending = $pendingCuti + $pendingIzin + $pendingLembur + $pendingPinjam;

        $today = now()->toDateString();
        $aktif = $this->safe(fn () => Karyawan::where('status_pegawai', 'Aktif')->count(), 0);
        $hadirHariIni = $this->safe(fn () => Absensi::whereBetween('tanggal_scan', [$today . ' 00:00:00', $today . ' 23:59:59'])
            ->whereNotNull('karyawan_id')
            ->distinct('karyawan_id')
            ->count('karyawan_id'), 0);
        $cutiHariIni = $this->safe(fn () => Cuti::where('status', 'Approved')
            ->where('tanggal_mulai', '<=', $today)
            ->where('tanggal_selesai', '>=', $today)
            ->distinct('karyawan_id')
            ->count('karyawan_id'), 0);
        $izinHariIni = $this->safe(fn () => Izin::where('status', 'Approved')
            ->where('tanggal_izin', $today)
            ->distinct('karyawan_id')
            ->count('karyawan_id'), 0);
        $draftGaji = $this->safe(fn () => Gaji::where('periode', now()->format('Y-m'))->where('status', 'Draft')->count(), 0);

        return [
            'kpis' => [
                ['label' => 'Antrean Approval HRD', 'value' => "{$totalPending} pending", 'sub' => "Cuti {$pendingCuti} · Izin {$pendingIzin} · Lembur {$pendingLembur} · Kasbon {$pendingPinjam}", 'accent' => $totalPending > 0 ? 'amber' : 'emerald', 'url' => url('/admin/hrd-approval-page')],
                ['label' => 'Karyawan Aktif', 'value' => "{$aktif} orang", 'sub' => 'Seluruh departemen PT TTC', 'accent' => 'blue', 'url' => url('/admin/karyawans')],
                ['label' => 'Kehadiran Hari Ini', 'value' => "{$hadirHariIni} / {$aktif} hadir", 'sub' => "Cuti {$cutiHariIni} · Sakit/Izin {$izinHariIni} hari ini", 'accent' => $hadirHariIni > 0 ? 'emerald' : 'blue', 'url' => url('/admin/absensis')],
                ['label' => 'Slip Gaji Draft Bulan Ini', 'value' => "{$draftGaji} slip", 'sub' => 'Periode ' . now()->format('Y-m'), 'accent' => 'violet', 'url' => url('/admin/gajis')],
            ],
            'shortcuts' => [
                ['label' => 'Approval Izin, Cuti & Lembur', 'url' => url('/admin/hrd-approval-page')],
                ['label' => 'Dashboard HRD Lengkap', 'url' => url('/admin/hrd-dashboard-page')],
                ['label' => 'Master Karyawan', 'url' => url('/admin/karyawans')],
                ['label' => 'Penggajian Bulanan', 'url' => url('/admin/gajis')],
                ['label' => 'Payroll Borongan', 'url' => url('/admin/payroll-borongans')],
                ['label' => 'Absensi & Fingerprint', 'url' => url('/admin/absensis')],
            ],
        ];
    }

    protected function buildFinanceData(callable $fmtRp): array
    {
        $cb = $this->safe(fn () => app(FinancialReportService::class)->getCashBankBalancesSummary()['total_all'] ?? 0.0, 0.0);
        $openInv = $this->safe(fn () => Invoice::whereNotIn('status', ['Paid', 'Lunas', 'Cancelled'])->count(), 0);
        $openAp = $this->safe(fn () => PoBilling::whereNotIn('status', ['Paid', 'Lunas'])->count(), 0);
        $npbPending = $this->safe(fn () => AppCache::badgeNpbPending(), 0);

        return [
            'kpis' => [
                ['label' => 'Total Saldo Kas & Bank', 'value' => $fmtRp((float) $cb), 'sub' => 'Posisi gabungan Kas Kecil & Bank', 'accent' => 'emerald', 'url' => url('/admin/coa-ledgers')],
                ['label' => 'Invoice AR Belum Lunas', 'value' => "{$openInv} invoice", 'sub' => 'Tagihan customer berjalan', 'accent' => 'blue', 'url' => url('/admin/invoices')],
                ['label' => 'Tagihan Supplier, Jasa & Subcount', 'value' => "{$openAp} tagihan", 'sub' => 'Kewajiban ke supplier, vendor jasa & subcount', 'accent' => 'rose', 'url' => url('/admin/po-billings')],
                ['label' => 'NPB Menunggu Approval', 'value' => "{$npbPending} dok", 'sub' => 'Pengajuan & pencairan dana NPB', 'accent' => $npbPending > 0 ? 'amber' : 'emerald', 'url' => url('/admin/npb-requests')],
            ],
            'shortcuts' => [
                ['label' => 'General Ledger', 'url' => url('/admin/coa-ledgers')],
                ['label' => 'Laporan Laba Rugi', 'url' => url('/admin/laporan-laba-rugi')],
                ['label' => 'Neraca & Hutang Piutang', 'url' => url('/admin/laporan-neraca')],
                ['label' => 'Tagihan Supplier & Vendor', 'url' => url('/admin/po-billings')],
                ['label' => 'Master Supplier & Vendor', 'url' => url('/admin/master-suppliers')],
                ['label' => 'Operasional & Komisi', 'url' => url('/admin/operasional-pays')],
                ['label' => 'NPB & LPJ', 'url' => url('/admin/npb-requests')],
            ],
        ];
    }

    protected function buildMarketingData(string $monthStart): array
    {
        $soMonth = $this->safe(fn () => SalesOrder::where('created_at', '>=', $monthStart)->count(), 0);
        $ocMonth = $this->safe(fn () => OrderConfirmation::where('created_at', '>=', $monthStart)->count(), 0);
        $customers = $this->safe(fn () => Customer::count(), 0);
        $sjMonth = $this->safe(fn () => SuratJalan::where('created_at', '>=', $monthStart)->count(), 0);

        return [
            'kpis' => [
                ['label' => 'Sales Order Bulan Ini', 'value' => "{$soMonth} SO", 'sub' => 'Pesanan masuk bulan berjalan', 'accent' => 'blue', 'url' => url('/admin/sales-orders')],
                ['label' => 'Order Confirmation', 'value' => "{$ocMonth} OC", 'sub' => 'Konfirmasi order bulan ini', 'accent' => 'emerald', 'url' => url('/admin/order-confirmations')],
                ['label' => 'Database Customer', 'value' => "{$customers} klien", 'sub' => 'Total customer terdaftar', 'accent' => 'violet', 'url' => url('/admin/customers')],
                ['label' => 'Surat Jalan Bulan Ini', 'value' => "{$sjMonth} SJ", 'sub' => 'Pengiriman barang ke customer', 'accent' => 'amber', 'url' => url('/admin/surat-jalans')],
            ],
            'shortcuts' => [
                ['label' => 'Sales Order', 'url' => url('/admin/sales-orders')],
                ['label' => 'Order Confirmation', 'url' => url('/admin/order-confirmations')],
                ['label' => 'Approval Form', 'url' => url('/admin/approval-forms')],
                ['label' => 'Master Customer', 'url' => url('/admin/customers')],
                ['label' => 'Komisi Sales', 'url' => url('/admin/sales-commission-page')],
            ],
        ];
    }

    protected function buildPurchasingData(string $monthStart): array
    {
        $prMonth = $this->safe(fn () => PurchaseRequest::where('created_at', '>=', $monthStart)->count(), 0);
        $poMonth = $this->safe(fn () => PurchaseOrder::where('created_at', '>=', $monthStart)->count(), 0);
        $suppliers = $this->safe(fn () => MasterSupplier::active()->count(), 0);
        $materialSuppliers = $this->safe(fn () => MasterSupplier::forPurchasing()->count(), 0);
        $lpbMonth = $this->safe(fn () => PenerimaanBarang::where('created_at', '>=', $monthStart)->count(), 0);

        return [
            'kpis' => [
                ['label' => 'Purchase Request Bulan Ini', 'value' => "{$prMonth} PR", 'sub' => 'Permintaan pembelian bahan baku', 'accent' => 'amber', 'url' => url('/admin/purchase-requests')],
                ['label' => 'Purchase Order Bulan Ini', 'value' => "{$poMonth} PO", 'sub' => 'Order ke supplier bulan ini', 'accent' => 'blue', 'url' => url('/admin/purchase-orders')],
                ['label' => 'Master Supplier & Vendor', 'value' => "{$materialSuppliers} material", 'sub' => "Total {$suppliers} supplier & vendor aktif", 'accent' => 'violet', 'url' => url('/admin/master-suppliers')],
                ['label' => 'Penerimaan Barang (LPB)', 'value' => "{$lpbMonth} LPB", 'sub' => 'Kedatangan barang bulan ini', 'accent' => 'emerald', 'url' => url('/admin/penerimaan-barangs')],
            ],
            'shortcuts' => [
                ['label' => 'Purchase Request', 'url' => url('/admin/purchase-requests')],
                ['label' => 'Purchase Order', 'url' => url('/admin/purchase-orders')],
                ['label' => 'Report PO vs PB', 'url' => url('/admin/report-po-vs-pbs')],
                ['label' => 'Master Supplier & Vendor', 'url' => url('/admin/master-suppliers')],
            ],
        ];
    }

    protected function buildPpicData(): array
    {
        $spkTotal = $this->safe(fn () => MasterSpk::count(), 0);
        $subOut = $this->safe(fn () => SubcountOut::count(), 0);
        $subIn = $this->safe(fn () => SubcountIn::count(), 0);
        $fgItems = $this->safe(fn () => FinishGoodItem::count(), 0);

        return [
            'kpis' => [
                ['label' => 'Master SPK', 'value' => "{$spkTotal} SPK", 'sub' => 'Surat perintah kerja produksi', 'accent' => 'blue', 'url' => url('/admin/surat-perintah-kerjas')],
                ['label' => 'Subcount Out', 'value' => "{$subOut} dok", 'sub' => 'Pengiriman maklon ke vendor', 'accent' => 'amber', 'url' => url('/admin/subcount-outs')],
                ['label' => 'Subcount In', 'value' => "{$subIn} dok", 'sub' => 'Penerimaan hasil maklon', 'accent' => 'emerald', 'url' => url('/admin/subcount-ins')],
                ['label' => 'Finish Good Items', 'value' => "{$fgItems} SKU", 'sub' => 'Katalog produk jadi PPIC', 'accent' => 'violet', 'url' => url('/admin/finish-good-items')],
            ],
            'shortcuts' => [
                ['label' => 'Surat Perintah Kerja (SPK)', 'url' => url('/admin/surat-perintah-kerjas')],
                ['label' => 'Finish Good Items', 'url' => url('/admin/finish-good-items')],
                ['label' => 'Subcount Out', 'url' => url('/admin/subcount-outs')],
                ['label' => 'Subcount In', 'url' => url('/admin/subcount-ins')],
                ['label' => 'Laporan Produksi Harian', 'url' => url('/admin/laporan-produksi-harian')],
            ],
        ];
    }

    protected function buildPracetakData(): array
    {
        $procTotal = $this->safe(fn () => PracetakProcess::count(), 0);
        $plates = $this->safe(fn () => PracetakPlateArchive::count(), 0);
        $matStock = $this->safe(fn () => PracetakMaterialStock::count(), 0);
        $spkTotal = $this->safe(fn () => MasterSpk::count(), 0);

        return [
            'kpis' => [
                ['label' => 'Proses Pra Cetak', 'value' => "{$procTotal} job", 'sub' => 'Antrean & riwayat pracetak', 'accent' => 'blue', 'url' => url('/admin/pracetak-processes')],
                ['label' => 'Arsip Plate Aktif', 'value' => "{$plates} plate", 'sub' => 'Penyimpanan plate flexo/offset', 'accent' => 'emerald', 'url' => url('/admin/pracetak-plate-archives')],
                ['label' => 'Stok Material Pracetak', 'value' => "{$matStock} item", 'sub' => 'Material plate & chemical', 'accent' => 'amber', 'url' => url('/admin/pracetak-material-stocks')],
                ['label' => 'SPK Tersedia', 'value' => "{$spkTotal} SPK", 'sub' => 'Referensi order produksi', 'accent' => 'violet', 'url' => url('/admin/surat-perintah-kerjas')],
            ],
            'shortcuts' => [
                ['label' => 'Proses Pra Cetak', 'url' => url('/admin/pracetak-processes')],
                ['label' => 'Arsip Plate', 'url' => url('/admin/pracetak-plate-archives')],
                ['label' => 'Stok Material Pracetak', 'url' => url('/admin/pracetak-material-stocks')],
                ['label' => 'Penerimaan Pracetak', 'url' => url('/admin/pracetak-penerimaans')],
            ],
        ];
    }

    protected function buildPrintingData(string $monthStart): array
    {
        $printMonth = $this->safe(fn () => Printing::where('created_at', '>=', $monthStart)->count(), 0);
        $imrPrint = $this->safe(fn () => IMRPrinting::where('created_at', '>=', $monthStart)->count(), 0);
        $errMonth = $this->safe(fn () => ErrorProduction::where('created_at', '>=', $monthStart)->count(), 0);
        $spkTotal = $this->safe(fn () => MasterSpk::count(), 0);

        return [
            'kpis' => [
                ['label' => 'Job Printing Bulan Ini', 'value' => "{$printMonth} job", 'sub' => 'Catatan cetak mesin printing', 'accent' => 'blue', 'url' => url('/admin/printings')],
                ['label' => 'IMR Printing Bulan Ini', 'value' => "{$imrPrint} IMR", 'sub' => 'Permintaan bahan tinta/kertas', 'accent' => 'emerald', 'url' => url('/admin/i-m-r-printings')],
                ['label' => 'Error / Waste Bulan Ini', 'value' => "{$errMonth} catatan", 'sub' => 'Laporan kendala produksi', 'accent' => $errMonth > 0 ? 'rose' : 'emerald', 'url' => url('/admin/error-productions')],
                ['label' => 'Master SPK', 'value' => "{$spkTotal} SPK", 'sub' => 'Referensi jadwal cetak', 'accent' => 'violet', 'url' => url('/admin/surat-perintah-kerjas')],
            ],
            'shortcuts' => [
                ['label' => 'Input Proses Printing', 'url' => url('/admin/printings')],
                ['label' => 'IMR Printing', 'url' => url('/admin/i-m-r-printings')],
                ['label' => 'Error Production', 'url' => url('/admin/error-productions')],
                ['label' => 'Laporan Produksi Harian', 'url' => url('/admin/laporan-produksi-harian')],
                ['label' => 'Report Produksi', 'url' => url('/admin/report-produksis')],
            ],
        ];
    }

    protected function buildDieMakingData(string $monthStart): array
    {
        $dmMonth = $this->safe(fn () => DieMaking::where('created_at', '>=', $monthStart)->count(), 0);
        $mesinCnt = $this->safe(fn () => MesinDieMaking::count(), 0);
        $errMonth = $this->safe(fn () => ErrorProduction::where('created_at', '>=', $monthStart)->count(), 0);
        $spkTotal = $this->safe(fn () => MasterSpk::count(), 0);

        return [
            'kpis' => [
                ['label' => 'Job Die Making Bulan Ini', 'value' => "{$dmMonth} job", 'sub' => 'Proses pond & pisau bulan ini', 'accent' => 'blue', 'url' => url('/admin/die-makings')],
                ['label' => 'Mesin Die Making', 'value' => "{$mesinCnt} unit", 'sub' => 'Unit mesin terdaftar', 'accent' => 'emerald', 'url' => url('/admin/mesin-die-makings')],
                ['label' => 'Error / Waste Bulan Ini', 'value' => "{$errMonth} catatan", 'sub' => 'Catatan kendala & waste', 'accent' => $errMonth > 0 ? 'rose' : 'emerald', 'url' => url('/admin/error-productions')],
                ['label' => 'Master SPK', 'value' => "{$spkTotal} SPK", 'sub' => 'Referensi jadwal pond', 'accent' => 'violet', 'url' => url('/admin/surat-perintah-kerjas')],
            ],
            'shortcuts' => [
                ['label' => 'Input Die Making', 'url' => url('/admin/die-makings')],
                ['label' => 'IMR Die Making', 'url' => url('/admin/i-m-r-die-makings')],
                ['label' => 'Error Production', 'url' => url('/admin/error-productions')],
                ['label' => 'Laporan Produksi Harian', 'url' => url('/admin/laporan-produksi-harian')],
            ],
        ];
    }

    protected function buildFinishingData(string $monthStart): array
    {
        $finMonth = $this->safe(fn () => MasterFinishing::where('created_at', '>=', $monthStart)->count(), 0);
        $imrFin = $this->safe(fn () => ImrFinish::where('created_at', '>=', $monthStart)->count(), 0);
        $pkgMonth = $this->safe(fn () => Packaging::where('created_at', '>=', $monthStart)->count(), 0);
        $spkTotal = $this->safe(fn () => MasterSpk::count(), 0);

        return [
            'kpis' => [
                ['label' => 'Finishing Bulan Ini', 'value' => "{$finMonth} job", 'sub' => 'Output unit finishing', 'accent' => 'blue', 'url' => url('/admin/master-finishings')],
                ['label' => 'IMR Finishing', 'value' => "{$imrFin} IMR", 'sub' => 'Permintaan bahan finishing', 'accent' => 'amber', 'url' => url('/admin/imr-finishes')],
                ['label' => 'Packaging Bulan Ini', 'value' => "{$pkgMonth} batch", 'sub' => 'Pengemasan barang jadi', 'accent' => 'emerald', 'url' => url('/admin/packagings')],
                ['label' => 'Master SPK', 'value' => "{$spkTotal} SPK", 'sub' => 'Antrean order produksi', 'accent' => 'violet', 'url' => url('/admin/surat-perintah-kerjas')],
            ],
            'shortcuts' => [
                ['label' => 'Proses Finishing', 'url' => url('/admin/master-finishings')],
                ['label' => 'IMR Finishing', 'url' => url('/admin/imr-finishes')],
                ['label' => 'Packaging', 'url' => url('/admin/packagings')],
                ['label' => 'Laporan Produksi Harian', 'url' => url('/admin/laporan-produksi-harian')],
            ],
        ];
    }

    protected function buildWarehouseData(string $monthStart): array
    {
        $matCount = $this->safe(fn () => MaterialStock::count(), 0);
        $lpbMonth = $this->safe(fn () => PenerimaanBarang::where('created_at', '>=', $monthStart)->count(), 0);
        $fgCount = $this->safe(fn () => FinishGoodStock::count(), 0);
        $sjMonth = $this->safe(fn () => SuratJalan::where('created_at', '>=', $monthStart)->count(), 0);

        return [
            'kpis' => [
                ['label' => 'Stok Bahan Baku', 'value' => "{$matCount} item", 'sub' => 'Kartu stok material gudang', 'accent' => 'blue', 'url' => url('/admin/material-stocks')],
                ['label' => 'Penerimaan Barang (LPB)', 'value' => "{$lpbMonth} LPB", 'sub' => 'Masuk gudang bulan ini', 'accent' => 'emerald', 'url' => url('/admin/penerimaan-barangs')],
                ['label' => 'Finish Good Stock', 'value' => "{$fgCount} SKU", 'sub' => 'Produk jadi siap kirim', 'accent' => 'violet', 'url' => url('/admin/finish-good-stocks')],
                ['label' => 'Surat Jalan Bulan Ini', 'value' => "{$sjMonth} SJ", 'sub' => 'Pengiriman dispatch bulan ini', 'accent' => 'amber', 'url' => url('/admin/surat-jalans')],
            ],
            'shortcuts' => [
                ['label' => 'Material Stock', 'url' => url('/admin/material-stocks')],
                ['label' => 'Issue Material', 'url' => url('/admin/issue-materials')],
                ['label' => 'Penerimaan Barang', 'url' => url('/admin/penerimaan-barangs')],
                ['label' => 'Finish Good Stock', 'url' => url('/admin/finish-good-stocks')],
                ['label' => 'Surat Jalan', 'url' => url('/admin/surat-jalans')],
            ],
        ];
    }

    protected function safe(callable $fn, mixed $fallback): mixed
    {
        try {
            return $fn();
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
