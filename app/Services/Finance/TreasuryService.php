<?php

namespace App\Services\Finance;

use App\Models\CoaClass;
use App\Models\CoaMovement;
use App\Models\Gaji;
use App\Models\HrPayrollSetting;
use App\Models\Invoice;
use App\Models\InvPayment;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\Karyawan;
use App\Models\MasterCOA;
use App\Models\NpbFundPosition;
use App\Models\NpbItem;
use App\Models\NpbRequest;
use App\Models\NpbSettlementItem;
use App\Models\OperasionalPay;
use App\Models\PayrollBorongan;
use App\Models\PembPinjaman;
use App\Models\PengPinjaman;
use App\Models\PoBilling;
use App\Models\PoBillPay;
use App\Models\PoBillPayItem;
use App\Models\TransKas;
use App\Models\TransKasBank;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TreasuryService
{
    /*
    |--------------------------------------------------------------------------
    | DEFAULT COA RESOLVER (INTEGRASI AKUNTANSI DOUBLE-ENTRY TTC)
    |--------------------------------------------------------------------------
    */

    /**
     * Cari akun MasterCOA berdasarkan prioritas kode_akun atau nama_akun,
     * dengan fallback pembuatan akun otomatis bila database masih kosong.
     */
    public function resolveCoa(array $codes, array $nameKeywords = [], array $fallbackAttributes = []): ?MasterCOA
    {
        foreach ($codes as $code) {
            $found = MasterCOA::where(function ($q) use ($code) {
                $q->where('kode_akun', $code)
                    ->orWhere('kode_akun', 'like', $code . '%');
            })
                ->orderByRaw("CASE WHEN status = 'aktif' THEN 0 ELSE 1 END")
                ->orderByRaw('CASE WHEN kode_akun = ? THEN 0 ELSE 1 END', [$code])
                ->first();
            if ($found) {
                return $found;
            }
        }

        foreach ($nameKeywords as $keyword) {
            $found = MasterCOA::where('nama_akun', 'like', '%' . $keyword . '%')
                ->orderByRaw("CASE WHEN status = 'aktif' THEN 0 ELSE 1 END")
                ->first();
            if ($found) {
                return $found;
            }
        }

        if (! empty($fallbackAttributes)) {
            $karyawanId = Karyawan::value('id');
            $coaClassId = CoaClass::value('id');
            if ($karyawanId && $coaClassId) {
                return MasterCOA::firstOrCreate(
                    ['kode_akun' => $fallbackAttributes['kode_akun']],
                    array_merge([
                        'karyawan_id'         => $karyawanId,
                        'coa_class_id'        => $coaClassId,
                        'periode'             => now()->format('Y-m'),
                        'gudang'              => 'TTC',
                        'saldo_debit'         => 0,
                        'saldo_kredit'        => 0,
                        'nominal_default'     => 0,
                        'status'              => 'aktif',
                        'level'               => 3,
                        'posting'             => 'Yes',
                    ], $fallbackAttributes)
                );
            }
        }

        return null;
    }

    public function resolvePiutangCoa(?int $excludeCoaId = null): ?MasterCOA
    {
        $coa = $this->resolveCoa(
            ['101.201', '1121', '112.001', '1120'],
            ['PIUTANG USAHA (IDR)', 'Piutang - Barang Jadi IDR', 'Piutang Usaha'],
            [
                'kode_akun'           => '101.201',
                'nama_akun'           => 'PIUTANG USAHA (IDR)',
                'account_type'        => 'Asset',
                'account_class'       => 'Current - AR',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Debit',
            ]
        );

        if ($coa && $excludeCoaId && (int) $coa->id === (int) $excludeCoaId) {
            return MasterCOA::where('id', '!=', $excludeCoaId)
                ->where(function ($q) {
                    $q->where('kode_akun', 'like', '101.2%')
                        ->orWhere('kode_akun', 'like', '112%')
                        ->orWhere('nama_akun', 'like', '%Piutang%');
                })
                ->first();
        }

        return $coa;
    }

    public function resolvePendapatanPenjualanCoa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['401.001', '4101', '4100', '4000'],
            ['PENJUALAN PRODUK', 'Penjualan Barang Jadi - IDR', 'Pendapatan Usaha'],
            [
                'kode_akun'           => '401.001',
                'nama_akun'           => 'PENJUALAN PRODUK',
                'account_type'        => 'Revenue',
                'account_class'       => 'Operating Revenue',
                'financial_statement' => 'Income Statement',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolvePpnKeluaranCoa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['201.202', '2121', '214.001', '2120'],
            ['HUTANG PPN KELUARAN', 'PPN Terutang', 'PPN Keluaran', 'Hutang Pajak'],
            [
                'kode_akun'           => '201.202',
                'nama_akun'           => 'HUTANG PPN KELUARAN',
                'account_type'        => 'Liability',
                'account_class'       => 'Current - Tax',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolveUangMukaPenjualanCoa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['201.501', '2151', '2150'],
            ['UANG MUKA PENJUALAN (IDR)', 'Uang Muka Penjualan - IDR', 'Uang Muka Penjualan'],
            [
                'kode_akun'           => '201.501',
                'nama_akun'           => 'UANG MUKA PENJUALAN (IDR)',
                'account_type'        => 'Liability',
                'account_class'       => 'Current - Deposit',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolveUangMukaPembelianCoa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['101.601', '101.602', '1151'],
            ['UANG MUKA PEMBELIAN BAHAN', 'UANG MUKA PEMBELIAN BAHAN LAIN', 'Uang Muka Pembelian'],
            [
                'kode_akun'           => '101.601',
                'nama_akun'           => 'UANG MUKA PEMBELIAN BAHAN',
                'account_type'        => 'Asset',
                'account_class'       => 'Current - Advance',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Debit',
            ]
        );
    }

    public function resolvePersediaanBahanCoa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['101.301', '1141', '502.001', '5101', '1140'],
            ['PERSEDIAAN BAHAN BAKU', 'Persediaan Bahan Baku', 'Pemakaian Bahan Baku - Produksi'],
            [
                'kode_akun'           => '101.301',
                'nama_akun'           => 'PERSEDIAAN BAHAN BAKU',
                'account_type'        => 'Asset',
                'account_class'       => 'Current - Inventory',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Debit',
            ]
        );
    }

    public function resolveBiayaSubcountCoa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['502.301', '502.302', '5203', '5105'],
            ['BIAYA OVERHEAD PABRIK', 'BIAYA SUBCONT PRODUKSI', 'Biaya Subcount', 'Biaya Maklon'],
            [
                'kode_akun'           => '502.301',
                'nama_akun'           => 'BIAYA OVERHEAD PABRIK',
                'account_type'        => 'Expense',
                'account_class'       => 'Cost of Goods Sold - Overhead',
                'financial_statement' => 'Income Statement',
                'normal_balance'      => 'Debit',
            ]
        );
    }

    public function resolvePpnMasukanCoa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['101.501', '201.201', '1171', '1170'],
            ['PAJAK MASUKAN', 'HUTANG PPN MASUKAN', 'PPN Masukan', 'Pajak Dibayar di Muka'],
            [
                'kode_akun'           => '101.501',
                'nama_akun'           => 'PAJAK MASUKAN',
                'account_type'        => 'Asset',
                'account_class'       => 'Current - Tax',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Debit',
            ]
        );
    }

    public function resolveHutangPph23Coa(): ?MasterCOA
    {
        return $this->resolveCoa(
            ['201.303', '2123'],
            ['HUTANG PPH 23', 'Utang PPh 23', 'Hutang PPh 23'],
            [
                'kode_akun'           => '201.303',
                'nama_akun'           => 'HUTANG PPH 23',
                'account_type'        => 'Liability',
                'account_class'       => 'Current - Tax',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolveHutangUsahaCoa(?int $excludeCoaId = null): ?MasterCOA
    {
        $coa = $this->resolveCoa(
            ['201.101', '201.103', '2111', '211.001', '2110'],
            ['HUTANG USAHA (IDR)', 'Utang Usaha - Bahan Baku IDR', 'HUTANG USAHA', 'Hutang Dagang'],
            [
                'kode_akun'           => '201.101',
                'nama_akun'           => 'HUTANG USAHA (IDR)',
                'account_type'        => 'Liability',
                'account_class'       => 'Current - AP',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );

        if ($coa && $excludeCoaId && (int) $coa->id === (int) $excludeCoaId) {
            return MasterCOA::where('id', '!=', $excludeCoaId)
                ->where('nama_akun', 'not like', '%PIUTANG%')
                ->where(function ($q) {
                    $q->where('kode_akun', 'like', '201.1%')
                        ->orWhere('kode_akun', 'like', '211%')
                        ->orWhere('nama_akun', 'like', '%HUTANG USAHA%');
                })
                ->first();
        }

        return $coa;
    }

    public function resolveBebanGajiCoa(?Gaji $gaji = null): ?MasterCOA
    {
        if ($gaji && ! empty($gaji->coa_beban_id)) {
            $explicit = MasterCOA::find((int) $gaji->coa_beban_id);
            if ($explicit) {
                return $explicit;
            }
        }

        $setting = HrPayrollSetting::first();
        $deptCode = strtoupper(trim((string) ($gaji?->karyawan?->departemen?->kode ?? '')));
        $deptName = strtolower(trim((string) ($gaji?->karyawan?->departemen?->nama_departemen ?? '')));
        $jabatan = strtolower(trim((string) ($gaji?->karyawan?->jabatan ?? '')));

        // 1. Cost Center Produksi (HPP / COGS — 5201)
        $isProduction = in_array($deptCode, ['PRNT', 'PRT', 'SPOTUV', 'SPOTHL', 'PROD', 'FIN', 'FNSH', 'DIEM'], true)
            || preg_match('/printing|produksi|finishing|die\s*making|spot\s*uv|spot\s*holo|operator|borongan/i', $deptName . ' ' . $jabatan)
            || ($gaji && in_array($gaji->tipe_payroll, ['Borongan'], true));

        if ($isProduction) {
            if ($setting?->coa_beban_gaji_produksi_id) {
                $cfg = MasterCOA::find((int) $setting->coa_beban_gaji_produksi_id);
                if ($cfg) {
                    return $cfg;
                }
            }
            $prodCoa = $this->resolveCoa(
                ['502.201', '602.002', '5201', '5200'],
                ['BIAYA TENAGA KERJA LANGSUNG', 'GAJI KARYAWAN BORONGAN', 'Gaji Produksi', 'Tenaga Kerja Langsung']
            );
            if ($prodCoa) {
                return $prodCoa;
            }
        }

        // 2. Cost Center Penjualan / Marketing (601.xxx / 602.001)
        $isSales = in_array($deptCode, ['SLS', 'MKT', 'SALES'], true)
            || preg_match('/sales|marketing|penjualan/i', $deptName . ' ' . $jabatan);

        if ($isSales) {
            if ($setting?->coa_beban_gaji_sales_id) {
                $cfg = MasterCOA::find((int) $setting->coa_beban_gaji_sales_id);
                if ($cfg) {
                    return $cfg;
                }
            }
            $salesCoa = $this->resolveCoa(
                ['602.001', '601.001', '6101'],
                ['GAJI KARYAWAN KONTRAK', 'Gaji Bagian Penjualan']
            );
            if ($salesCoa) {
                return $salesCoa;
            }
        }

        // 3. Cost Center Administrasi / Purchasing / Finance (602.001)
        $isAdmin = in_array($deptCode, ['PRCHS', 'ADM', 'FINANCE', 'ACC', 'KEU'], true)
            || preg_match('/purchasing|administrasi|keuangan|finance|accounting/i', $deptName . ' ' . $jabatan);

        if ($isAdmin) {
            if ($setting?->coa_beban_gaji_admin_id) {
                $cfg = MasterCOA::find((int) $setting->coa_beban_gaji_admin_id);
                if ($cfg) {
                    return $cfg;
                }
            }
            $adminCoa = $this->resolveCoa(
                ['602.001', '6201'],
                ['GAJI KARYAWAN KONTRAK', 'Gaji Administrasi']
            );
            if ($adminCoa) {
                return $adminCoa;
            }
        }

        // 4. Cost Center Umum / HRD / PPIC (602.001)
        if ($setting?->coa_beban_gaji_umum_id) {
            $cfg = MasterCOA::find((int) $setting->coa_beban_gaji_umum_id);
            if ($cfg) {
                return $cfg;
            }
        }

        return $this->resolveCoa(
            ['602.001', '6301', '6201', '502.201', '5201'],
            ['GAJI KARYAWAN KONTRAK', 'Gaji Karyawan Umum', 'Beban Gaji'],
            [
                'kode_akun'           => '602.001',
                'nama_akun'           => 'GAJI KARYAWAN KONTRAK',
                'account_type'        => 'Expense',
                'account_class'       => 'Operating Expense - Payroll',
                'financial_statement' => 'Income Statement',
                'normal_balance'      => 'Debit',
            ]
        );
    }

    public function resolveBebanBpjsCoa(): ?MasterCOA
    {
        $setting = HrPayrollSetting::first();
        if ($setting?->coa_beban_bpjs_id) {
            $cfg = MasterCOA::find((int) $setting->coa_beban_bpjs_id);
            if ($cfg) {
                return $cfg;
            }
        }

        return $this->resolveCoa(
            ['602.006', '6502', '6501'],
            ['BIAYA BPJS KETENAGAKERJAAN', 'Kontribusi BPJS Ketenagakerjaan', 'BPJS'],
            [
                'kode_akun'           => '602.006',
                'nama_akun'           => 'BIAYA BPJS KETENAGAKERJAAN',
                'account_type'        => 'Expense',
                'account_class'       => 'Operating Expense - Payroll',
                'financial_statement' => 'Income Statement',
                'normal_balance'      => 'Debit',
            ]
        );
    }

    public function resolvePiutangKaryawanCoa(): ?MasterCOA
    {
        $setting = HrPayrollSetting::first();
        if ($setting?->coa_piutang_karyawan_id) {
            $cfg = MasterCOA::find((int) $setting->coa_piutang_karyawan_id);
            if ($cfg) {
                return $cfg;
            }
        }

        return $this->resolveCoa(
            ['602.101', '1131'],
            ['KASBON KARYAWAN', 'Piutang Karyawan', 'Kasbon Karyawan'],
            [
                'kode_akun'           => '602.101',
                'nama_akun'           => 'KASBON KARYAWAN',
                'account_type'        => 'Asset',
                'account_class'       => 'Current - Employee Receivable',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Debit',
            ]
        );
    }

    public function resolveHutangGajiCoa(): ?MasterCOA
    {
        $setting = HrPayrollSetting::first();
        if ($setting?->coa_hutang_gaji_id) {
            $cfg = MasterCOA::find((int) $setting->coa_hutang_gaji_id);
            if ($cfg) {
                return $cfg;
            }
        }

        return $this->resolveCoa(
            ['201.401', '2131'],
            ['HUTANG GAJI DAN UPAH', 'Gaji Terutang', 'Hutang Gaji dan Upah'],
            [
                'kode_akun'           => '201.401',
                'nama_akun'           => 'HUTANG GAJI DAN UPAH',
                'account_type'        => 'Liability',
                'account_class'       => 'Current - Payroll',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolveHutangBpjsCoa(): ?MasterCOA
    {
        $setting = HrPayrollSetting::first();
        if ($setting?->coa_hutang_bpjs_id) {
            $cfg = MasterCOA::find((int) $setting->coa_hutang_bpjs_id);
            if ($cfg) {
                return $cfg;
            }
        }

        return $this->resolveCoa(
            ['201.404', '2133', '2134'],
            ['HUTANG BIAYA LAIN', 'Biaya Lainnya Terutang', 'Hutang BPJS'],
            [
                'kode_akun'           => '201.404',
                'nama_akun'           => 'HUTANG BIAYA LAIN',
                'account_type'        => 'Liability',
                'account_class'       => 'Current Liability',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolveHutangPph21Coa(): ?MasterCOA
    {
        $setting = HrPayrollSetting::first();
        if ($setting?->coa_hutang_pph21_id) {
            $cfg = MasterCOA::find((int) $setting->coa_hutang_pph21_id);
            if ($cfg) {
                return $cfg;
            }
        }

        return $this->resolveCoa(
            ['201.301', '2122'],
            ['HUTANG PPH 21', 'PPh 21 Terutang', 'Hutang PPh 21'],
            [
                'kode_akun'           => '201.301',
                'nama_akun'           => 'HUTANG PPH 21',
                'account_type'        => 'Liability',
                'account_class'       => 'Current - Tax',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolveHutangKaryawanLainCoa(): ?MasterCOA
    {
        $setting = HrPayrollSetting::first();
        if ($setting?->coa_hutang_karyawan_lain_id) {
            $cfg = MasterCOA::find((int) $setting->coa_hutang_karyawan_lain_id);
            if ($cfg) {
                return $cfg;
            }
        }

        return $this->resolveCoa(
            ['201.404', '201.401', '2134', '2133'],
            ['HUTANG BIAYA LAIN', 'Hutang kepada Karyawan', 'Biaya Lainnya Terutang'],
            [
                'kode_akun'           => '201.404',
                'nama_akun'           => 'HUTANG BIAYA LAIN',
                'account_type'        => 'Liability',
                'account_class'       => 'Current Liability',
                'financial_statement' => 'Balance Sheet',
                'normal_balance'      => 'Credit',
            ]
        );
    }

    public function resolveDefaultLawanKasCoa(string $tipeTransaksi, ?int $excludeCoaId = null): ?MasterCOA
    {
        if ($tipeTransaksi === 'KAS_MASUK') {
            return $this->resolveCoa(
                ['403.201', '301.001', '101.101', '4540', '3100'],
                ['PENDAPATAN JASA LAIN', 'MODAL SAHAM', 'Pendapatan Lain-lain'],
                [
                    'kode_akun'           => '403.201',
                    'nama_akun'           => 'PENDAPATAN JASA LAIN',
                    'account_type'        => 'Revenue',
                    'account_class'       => 'Other Revenue',
                    'financial_statement' => 'Income Statement',
                    'normal_balance'      => 'Credit',
                ]
            );
        }

        return $this->resolveCoa(
            ['602.502', '602.211', '6610', '6206'],
            ['BEBAN ADM UMUM DAN LAINNYA', 'BIAYA ALAT TULIS KANTOR', 'Beban Lain-lain'],
            [
                'kode_akun'           => '602.502',
                'nama_akun'           => 'BEBAN ADM UMUM DAN LAINNYA',
                'account_type'        => 'Expense',
                'account_class'       => 'Operating Expense - General',
                'financial_statement' => 'Income Statement',
                'normal_balance'      => 'Debit',
            ]
        );
    }
    /*
    |--------------------------------------------------------------------------
    | RUNNING BALANCE & MOVEMENT ENGINE
    |--------------------------------------------------------------------------
    */

    /**
     * Dapatkan saldo berjalan terkini untuk akun COA
     */
    public function getCurrentBalance(int $coaId): float
    {
        $last = CoaMovement::where('coa_id', $coaId)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();

        if ($last) {
            return (float) $last->balance_after;
        }

        $coa = MasterCOA::find($coaId);
        return $coa ? ((float) $coa->saldo_debit - (float) $coa->saldo_kredit) : 0.0;
    }

    /**
     * Posting satu baris pergerakan ke buku kas/bank (coa_movements)
     */
    public function postMovement(array $data): CoaMovement
    {
        $coaId = $data['coa_id'] ?? null;
        if (!$coaId) {
            throw ValidationException::withMessages([
                'coa_id' => 'Akun COA wajib ditentukan.',
            ]);
        }

        $nominal = round((float) ($data['nominal'] ?? 0), 2);
        if ($nominal <= 0) {
            throw ValidationException::withMessages([
                'nominal' => 'Nominal mutasi kas/bank harus lebih besar dari 0.',
            ]);
        }

        $movementType = strtoupper($data['movement_type'] ?? 'DEBIT');
        if (!in_array($movementType, ['DEBIT', 'KREDIT'])) {
            throw ValidationException::withMessages([
                'movement_type' => 'Tipe mutasi harus DEBIT atau KREDIT.',
            ]);
        }

        // Lock row MasterCOA untuk memastikan konsistensi urutan saldo berjalan
        $coa = MasterCOA::lockForUpdate()->find($coaId);

        $tanggalRaw = $data['tanggal'] ?? now()->toDateString();
        $tanggal = $tanggalRaw instanceof \DateTimeInterface
            ? Carbon::instance($tanggalRaw)->toDateString()
            : Carbon::parse((string) $tanggalRaw)->toDateString();

        $latestMovement = CoaMovement::where('coa_id', $coaId)
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();

        $latestDate = $latestMovement?->tanggal?->toDateString();
        $isBackdated = $latestDate !== null && $tanggal < $latestDate;

        $currentBalance = $latestMovement
            ? (float) $latestMovement->balance_after
            : ($coa ? ((float) $coa->saldo_debit - (float) $coa->saldo_kredit) : 0.0);

        if ($movementType === 'DEBIT') {
            $debit = $nominal;
            $kredit = 0.0;
            $balanceAfter = round($currentBalance + $nominal, 2);
        } else {
            $debit = 0.0;
            $kredit = $nominal;
            $balanceAfter = round($currentBalance - $nominal, 2);
        }

        $movement = CoaMovement::create([
            'coa_id'         => $coaId,
            'tanggal'        => $tanggal,
            'reference_type' => $data['reference_type'],
            'reference_id'   => $data['reference_id'] ?? null,
            'reference_no'   => $data['reference_no'] ?? null,
            'movement_type'  => $movementType,
            'nominal'        => $nominal,
            'debit'          => $debit,
            'kredit'         => $kredit,
            'balance_before' => round($currentBalance, 2),
            'balance_after'  => $balanceAfter,
            'remarks'        => $data['remarks'] ?? null,
            'created_by'     => $data['created_by'] ?? auth()->id(),
        ]);

        // Bila transaksi bertanggal mundur (backdate) dibanding mutasi terakhir pada COA ini,
        // hitung ulang saldo berjalan secara kronologis agar balance_before/balance_after selalu akurat.
        if ($isBackdated) {
            $this->recalculateRunningBalances((int) $coaId);
            $movement->refresh();
        }

        return $movement;
    }

    /**
     * Hitung ulang saldo berjalan untuk satu akun COA secara berurutan
     */
    public function recalculateRunningBalances(int $coaId): void
    {
        $coa = MasterCOA::lockForUpdate()->find($coaId);
        if (!$coa) {
            return;
        }

        $runningBalance = (float) $coa->saldo_debit - (float) $coa->saldo_kredit;

        $movements = CoaMovement::where('coa_id', $coaId)
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        foreach ($movements as $m) {
            $before = round($runningBalance, 2);
            if ($m->movement_type === 'DEBIT') {
                $runningBalance += (float) $m->nominal;
            } else {
                $runningBalance -= (float) $m->nominal;
            }
            $after = round($runningBalance, 2);

            if (
                abs((float) ($m->balance_before ?? 0) - $before) > 0.001
                || abs((float) ($m->balance_after ?? 0) - $after) > 0.001
            ) {
                $m->updateQuietly([
                    'balance_before' => $before,
                    'balance_after'  => $after,
                ]);
            }
        }
    }

    /**
     * Hapus semua mutasi terkait dokumen referensi tertentu lalu hitung ulang
     */
    public function deleteMovementsFor(string $referenceType, int $referenceId): void
    {
        $movements = CoaMovement::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->get();

        $affectedCoaIds = $movements->pluck('coa_id')->unique()->toArray();
        $affectedBuckets = $movements
            ->filter(fn (CoaMovement $m) => $m->coa_id && $m->tanggal)
            ->map(fn (CoaMovement $m) => [(int) $m->coa_id, $m->tanggal->format('Y-m')])
            ->unique(fn (array $pair) => $pair[0] . ':' . $pair[1])
            ->values();

        CoaMovement::where('reference_type', $referenceType)
            ->where('reference_id', $referenceId)
            ->delete();

        $monthlyService = app(CoaMonthlyBalanceService::class);
        foreach ($affectedBuckets as [$coaId, $periode]) {
            $monthlyService->refreshBucket($coaId, $periode);
        }

        foreach ($affectedCoaIds as $coaId) {
            $this->recalculateRunningBalances($coaId);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | KODE TRANSAKSI GENERATORS
    |--------------------------------------------------------------------------
    */

    /**
     * Generate Kode Transaksi Kas: TRK-Ym-0001
     */
    public function generateKodeKas(?Carbon $date = null): string
    {
        $date = $date ?? now();
        $prefix = 'TRK-' . $date->format('Ym') . '-';

        $last = TransKas::where('kode_transaksi', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->first();

        $nextNumber = 1;
        if ($last && preg_match('/-(\d+)$/', $last->kode_transaksi, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $count = TransKas::where('kode_transaksi', 'like', "{$prefix}%")->count();
            $nextNumber = $count + 1;
        }

        $code = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
        while (TransKas::where('kode_transaksi', $code)->exists()) {
            $nextNumber++;
            $code = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * Generate Kode Transaksi Bank: BANK-00001
     */
    public function generateKodeBank(?Carbon $date = null): string
    {
        $last = TransKasBank::orderByDesc('id')->first();
        $nextId = $last ? ($last->id + 1) : 1;
        $code = 'BANK-' . str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);

        while (TransKasBank::where('kode_transaksi', $code)->exists()) {
            $nextId++;
            $code = 'BANK-' . str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);
        }

        return $code;
    }

    /**
     * Generate Kode Transaksi Operasional: OPR-00001
     */
    public function generateKodeOperasional(?Carbon $date = null): string
    {
        $last = OperasionalPay::orderByDesc('id')->first();
        $nextId = $last ? ($last->id + 1) : 1;
        return 'OPR-' . str_pad((string) $nextId, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Generate Kode Jurnal Memorial: JRN-Ym-0001
     */
    public function generateKodeJurnal(?Carbon $date = null): string
    {
        $date = $date ?? now();
        $prefix = 'JRN-' . $date->format('Ym') . '-';

        if (! \App\Support\AppCache::hasTable('journal_entries')) {
            return $prefix . '0001';
        }

        $last = JournalEntry::where('kode_jurnal', 'like', "{$prefix}%")
            ->orderByDesc('id')
            ->first();

        $nextNumber = 1;
        if ($last && preg_match('/-(\d+)$/', $last->kode_jurnal, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $count = JournalEntry::where('kode_jurnal', 'like', "{$prefix}%")->count();
            $nextNumber = $count + 1;
        }

        return $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    /*
    |--------------------------------------------------------------------------
    | TRANSAKSI KAS (TransKas)
    |--------------------------------------------------------------------------
    */

    public function recordKas(array $data): TransKas
    {
        return DB::transaction(function () use ($data) {
            $tipe = $data['tipe_transaksi'] ?? 'KAS_MASUK';
            if (!in_array($tipe, ['KAS_MASUK', 'KAS_KELUAR'])) {
                throw ValidationException::withMessages([
                    'tipe_transaksi' => 'Tipe transaksi harus KAS_MASUK atau KAS_KELUAR.',
                ]);
            }

            $nominal = (float) ($data['nominal'] ?? 0);
            if ($nominal <= 0) {
                throw ValidationException::withMessages([
                    'nominal' => 'Nominal transaksi kas harus lebih besar dari 0.',
                ]);
            }

            $kasId = $data['account_kas_id'] ?? null;
            if (!$kasId) {
                throw ValidationException::withMessages([
                    'account_kas_id' => 'Akun Kas wajib dipilih.',
                ]);
            }

            if (empty($data['account_bank_id']) || (int) $data['account_bank_id'] === (int) $kasId) {
                $defaultLawan = $this->resolveDefaultLawanKasCoa($tipe, (int) $kasId);
                if ($defaultLawan) {
                    $data['account_bank_id'] = $defaultLawan->id;
                }
            }

            if (empty($data['kode_transaksi']) || $data['kode_transaksi'] === 'AUTO') {
                $data['kode_transaksi'] = $this->generateKodeKas(
                    isset($data['tanggal_transaksi']) ? Carbon::parse($data['tanggal_transaksi']) : null
                );
            }

            if (empty($data['status'])) {
                $data['status'] = 'ACTIVE';
            }

            /** @var TransKas $kas */
            $kas = TransKas::create($data);

            $this->syncKasMovements($kas);
            $this->syncMirrorForKas($kas);

            return $kas;
        });
    }

    public function updateKas(TransKas $kas, array $data): TransKas
    {
        return DB::transaction(function () use ($kas, $data) {
            $kas = TransKas::lockForUpdate()->findOrFail($kas->id);

            if ($kas->isMirror()) {
                throw ValidationException::withMessages([
                    'kode_transaksi' => "Transaksi kas ini dibuat otomatis dari {$kas->mirror_source_code}. Silakan ubah dari transaksi asalnya.",
                ]);
            }

            if (isset($data['nominal'])) {
                $nominal = (float) $data['nominal'];
                if ($nominal <= 0) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Nominal transaksi kas harus lebih besar dari 0.',
                    ]);
                }
            }

            $kas->update($data);

            $this->syncKasMovements($kas);
            $this->syncMirrorForKas($kas);

            return $kas;
        });
    }

    public function deleteKas(TransKas $kas): bool
    {
        return DB::transaction(function () use ($kas) {
            if ($kas->isMirror()) {
                throw ValidationException::withMessages([
                    'kode_transaksi' => "Transaksi kas ini dibuat otomatis dari {$kas->mirror_source_code}. Hapus dari transaksi asalnya.",
                ]);
            }

            $id = $kas->id;
            $this->deleteMirrorsFor('TRANS_KAS', $id);
            $deleted = $kas->delete();
            $this->deleteMovementsFor('TRANS_KAS', $id);
            return (bool) $deleted;
        });
    }

    protected function appendVendorToRemarks(string $remarks, ?string $vendorName): string
    {
        $vendor = trim((string) $vendorName);
        if ($vendor === '') {
            return $remarks;
        }

        if (stripos($remarks, $vendor) !== false) {
            return $remarks;
        }

        return trim($remarks) . " [{$vendor}]";
    }

    protected function syncKasMovements(TransKas $kas): void
    {
        // Hapus mutasi lama bila ada
        $this->deleteMovementsFor('TRANS_KAS', $kas->id);

        // Baris mirror otomatis tidak boleh memposting jurnal ganda
        if ($kas->isMirror()) {
            return;
        }

        $kas->loadMissing('supplier');
        $nominal = (float) $kas->nominal;
        $tanggal = $kas->tanggal_transaksi ? Carbon::parse($kas->tanggal_transaksi)->toDateString() : now()->toDateString();
        $refNo = $kas->kode_transaksi;
        $desc = $this->appendVendorToRemarks(
            $kas->keterangan ?: "Transaksi {$kas->tipe_transaksi} {$refNo}",
            $kas->supplier?->nama_supplier
        );

        $lawanCoaId = $kas->account_bank_id;
        if (! $lawanCoaId || (int) $lawanCoaId === (int) $kas->account_kas_id) {
            $lawanCoaId = $this->resolveDefaultLawanKasCoa($kas->tipe_transaksi, (int) $kas->account_kas_id)?->id;
        }

        if ($kas->tipe_transaksi === 'KAS_MASUK') {
            // Kas bertambah (DEBIT)
            $this->postMovement([
                'coa_id'         => $kas->account_kas_id,
                'tanggal'        => $tanggal,
                'reference_type' => 'TRANS_KAS',
                'reference_id'   => $kas->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $nominal,
                'remarks'        => $desc,
            ]);

            // Lawan (Bank/Sumber) bila berbeda akun (KREDIT)
            if ($lawanCoaId && (int) $lawanCoaId !== (int) $kas->account_kas_id) {
                $this->postMovement([
                    'coa_id'         => $lawanCoaId,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'TRANS_KAS',
                    'reference_id'   => $kas->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $nominal,
                    'remarks'        => "Sumber dana {$desc}",
                ]);
            }
        } else {
            // KAS_KELUAR: Kas berkurang (KREDIT)
            $this->postMovement([
                'coa_id'         => $kas->account_kas_id,
                'tanggal'        => $tanggal,
                'reference_type' => 'TRANS_KAS',
                'reference_id'   => $kas->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $nominal,
                'remarks'        => $desc,
            ]);

            // Tujuan (Bank/Tujuan/Beban) bila berbeda akun (DEBIT)
            if ($lawanCoaId && (int) $lawanCoaId !== (int) $kas->account_kas_id) {
                $this->postMovement([
                    'coa_id'         => $lawanCoaId,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'TRANS_KAS',
                    'reference_id'   => $kas->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'DEBIT',
                    'nominal'        => $nominal,
                    'remarks'        => "Setoran/Pengeluaran ke {$desc}",
                ]);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | TRANSAKSI BANK (TransKasBank)
    |--------------------------------------------------------------------------
    */

    public function recordBank(array $data): TransKasBank
    {
        return DB::transaction(function () use ($data) {
            $tipe = $data['tipe_transaksi'] ?? 'BANK_MASUK';
            if (!in_array($tipe, ['BANK_MASUK', 'BANK_KELUAR'])) {
                throw ValidationException::withMessages([
                    'tipe_transaksi' => 'Tipe transaksi harus BANK_MASUK atau BANK_KELUAR.',
                ]);
            }

            $nominal = (float) ($data['nominal'] ?? 0);
            if ($nominal <= 0) {
                throw ValidationException::withMessages([
                    'nominal' => 'Nominal transaksi bank harus lebih besar dari 0.',
                ]);
            }

            if (empty($data['account_bank_id'])) {
                throw ValidationException::withMessages([
                    'account_bank_id' => 'Akun Bank wajib dipilih.',
                ]);
            }

            if (empty($data['account_lawan_id'])) {
                throw ValidationException::withMessages([
                    'account_lawan_id' => 'Akun Lawan wajib dipilih.',
                ]);
            }

            if (empty($data['kode_transaksi']) || $data['kode_transaksi'] === 'AUTO') {
                $data['kode_transaksi'] = $this->generateKodeBank(
                    isset($data['tanggal_transaksi']) ? Carbon::parse($data['tanggal_transaksi']) : null
                );
            }

            if (empty($data['status'])) {
                $data['status'] = 'ACTIVE';
            }

            /** @var TransKasBank $bank */
            $bank = TransKasBank::create($data);

            $this->syncBankMovements($bank);
            $this->syncMirrorForBank($bank);

            return $bank;
        });
    }

    public function updateBank(TransKasBank $bank, array $data): TransKasBank
    {
        return DB::transaction(function () use ($bank, $data) {
            $bank = TransKasBank::lockForUpdate()->findOrFail($bank->id);

            if ($bank->isMirror()) {
                throw ValidationException::withMessages([
                    'kode_transaksi' => "Transaksi bank ini dibuat otomatis dari {$bank->mirror_source_code}. Silakan ubah dari transaksi asalnya.",
                ]);
            }

            if (isset($data['nominal'])) {
                $nominal = (float) $data['nominal'];
                if ($nominal <= 0) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Nominal transaksi bank harus lebih besar dari 0.',
                    ]);
                }
            }

            $bank->update($data);

            $this->syncBankMovements($bank);
            $this->syncMirrorForBank($bank);

            return $bank;
        });
    }

    public function deleteBank(TransKasBank $bank): bool
    {
        return DB::transaction(function () use ($bank) {
            if ($bank->isMirror()) {
                throw ValidationException::withMessages([
                    'kode_transaksi' => "Transaksi bank ini dibuat otomatis dari {$bank->mirror_source_code}. Hapus dari transaksi asalnya.",
                ]);
            }

            $id = $bank->id;
            $this->deleteMirrorsFor('TRANS_BANK', $id);
            $deleted = $bank->delete();
            $this->deleteMovementsFor('TRANS_BANK', $id);
            return (bool) $deleted;
        });
    }

    protected function syncBankMovements(TransKasBank $bank): void
    {
        $this->deleteMovementsFor('TRANS_BANK', $bank->id);

        // Baris mirror otomatis tidak boleh memposting jurnal ganda
        if ($bank->isMirror()) {
            return;
        }

        $bank->loadMissing('supplier');
        $nominal = (float) $bank->nominal;
        $tanggal = $bank->tanggal_transaksi ? Carbon::parse($bank->tanggal_transaksi)->toDateString() : now()->toDateString();
        $refNo = $bank->kode_transaksi;
        $desc = $this->appendVendorToRemarks(
            $bank->keterangan ?: "Transaksi {$bank->tipe_transaksi} {$refNo}",
            $bank->supplier?->nama_supplier
        );

        if ($bank->tipe_transaksi === 'BANK_MASUK') {
            // Rekening Bank bertambah (DEBIT)
            $this->postMovement([
                'coa_id'         => $bank->account_bank_id,
                'tanggal'        => $tanggal,
                'reference_type' => 'TRANS_BANK',
                'reference_id'   => $bank->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $nominal,
                'remarks'        => $desc,
            ]);

            // Rekening Lawan berkurang/sumber (KREDIT)
            if ($bank->account_lawan_id && $bank->account_lawan_id != $bank->account_bank_id) {
                $this->postMovement([
                    'coa_id'         => $bank->account_lawan_id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'TRANS_BANK',
                    'reference_id'   => $bank->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $nominal,
                    'remarks'        => "Lawan penerimaan {$desc}",
                ]);
            }
        } else {
            // BANK_KELUAR: Rekening Bank berkurang (KREDIT)
            $this->postMovement([
                'coa_id'         => $bank->account_bank_id,
                'tanggal'        => $tanggal,
                'reference_type' => 'TRANS_BANK',
                'reference_id'   => $bank->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $nominal,
                'remarks'        => $desc,
            ]);

            // Rekening Lawan pengeluaran/beban (DEBIT)
            if ($bank->account_lawan_id && $bank->account_lawan_id != $bank->account_bank_id) {
                $this->postMovement([
                    'coa_id'         => $bank->account_lawan_id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'TRANS_BANK',
                    'reference_id'   => $bank->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'DEBIT',
                    'nominal'        => $nominal,
                    'remarks'        => "Lawan pengeluaran {$desc}",
                ]);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | AUTO-MIRROR 2 ARAH KAS <-> BANK & ANTAR BANK (TANPA DOUBLE-POSTING JURNAL)
    |--------------------------------------------------------------------------
    */

    public function isBankAccountCoa(?MasterCOA $coa): bool
    {
        if (! $coa) {
            return false;
        }

        $kode = trim((string) $coa->kode_akun);
        $class = strtolower(trim((string) $coa->account_class));

        return str_starts_with($kode, '1') && (
            str_contains($class, 'bank')
            || str_starts_with($kode, '101.1')
            || in_array($kode, ['101.002', '101.003'], true)
        );
    }

    public function isCashAccountCoa(?MasterCOA $coa): bool
    {
        if (! $coa || $this->isBankAccountCoa($coa)) {
            return false;
        }

        $kode = trim((string) $coa->kode_akun);
        $class = strtolower(trim((string) $coa->account_class));

        return str_starts_with($kode, '1') && (
            str_contains($class, 'cash')
            || in_array($kode, ['101.001', '1116'], true)
        );
    }

    protected function extractBankShortName(?MasterCOA $coa): ?string
    {
        if (! $coa) {
            return null;
        }

        $name = trim((string) $coa->nama_akun);
        if (preg_match('/\(([^)]+)\)/', $name, $matches)) {
            return trim($matches[1]);
        }

        return $name !== '' ? $name : null;
    }

    protected function buildMirrorNote(string $sourceLabel, string $sourceCode, ?string $originalNote): string
    {
        $prefix = "[Otomatis dari {$sourceLabel} {$sourceCode}]";
        $clean = trim((string) $originalNote);

        return $clean !== '' ? "{$prefix} {$clean}" : $prefix;
    }

    protected function mirrorColumnsAvailable(): bool
    {
        return \App\Support\AppCache::hasColumn('trans_kas', 'mirror_source_type')
            && \App\Support\AppCache::hasColumn('trans_kas_banks', 'mirror_source_type');
    }

    protected function deleteMirrorsFor(string $sourceType, int $sourceId): void
    {
        if (! $this->mirrorColumnsAvailable()) {
            return;
        }

        TransKas::where('mirror_source_type', $sourceType)
            ->where('mirror_source_id', $sourceId)
            ->delete();

        TransKasBank::where('mirror_source_type', $sourceType)
            ->where('mirror_source_id', $sourceId)
            ->delete();
    }

    public function syncMirrorForKas(TransKas $kas): void
    {
        if ($kas->isMirror() || ! $this->mirrorColumnsAvailable()) {
            return;
        }

        $lawanCoa = $kas->account_bank_id ? MasterCOA::find($kas->account_bank_id) : null;
        $existing = TransKasBank::where('mirror_source_type', 'TRANS_KAS')
            ->where('mirror_source_id', $kas->id)
            ->first();

        if (! $lawanCoa || ! $this->isBankAccountCoa($lawanCoa) || (int) $lawanCoa->id === (int) $kas->account_kas_id) {
            $existing?->delete();

            return;
        }

        $sourceLabel = $kas->tipe_transaksi === 'KAS_MASUK' ? 'Kas Masuk' : 'Kas Keluar';
        $mirrorType = $kas->tipe_transaksi === 'KAS_MASUK' ? 'BANK_KELUAR' : 'BANK_MASUK';
        $tanggal = $kas->tanggal_transaksi ? Carbon::parse($kas->tanggal_transaksi)->toDateString() : now()->toDateString();

        $payload = [
            'tipe_transaksi'     => $mirrorType,
            'gudang'             => $kas->gudang ?: 'TTC',
            'tanggal_transaksi'  => $tanggal,
            'periode'            => $kas->periode ?: Carbon::parse($tanggal)->format('F Y'),
            'account_bank_id'    => $lawanCoa->id,
            'account_lawan_id'   => $kas->account_kas_id,
            'nominal'            => (float) $kas->nominal,
            'bank'               => $this->extractBankShortName($lawanCoa),
            'keterangan'         => $this->buildMirrorNote($sourceLabel, (string) $kas->kode_transaksi, $kas->keterangan),
            'status'             => $kas->status ?: 'ACTIVE',
            'mirror_source_type' => 'TRANS_KAS',
            'mirror_source_id'   => $kas->id,
            'mirror_source_code' => $kas->kode_transaksi,
        ];

        if ($existing) {
            $existing->fill($payload)->saveQuietly();
        } else {
            $payload['kode_transaksi'] = $this->generateKodeBank(Carbon::parse($tanggal));
            TransKasBank::create($payload);
        }
    }

    public function syncMirrorForBank(TransKasBank $bank): void
    {
        if ($bank->isMirror() || ! $this->mirrorColumnsAvailable()) {
            return;
        }

        $lawanCoa = $bank->account_lawan_id ? MasterCOA::find($bank->account_lawan_id) : null;
        $existingKas = TransKas::where('mirror_source_type', 'TRANS_BANK')
            ->where('mirror_source_id', $bank->id)
            ->first();
        $existingBank = TransKasBank::where('mirror_source_type', 'TRANS_BANK')
            ->where('mirror_source_id', $bank->id)
            ->first();

        if (! $lawanCoa || (int) $lawanCoa->id === (int) $bank->account_bank_id) {
            $existingKas?->delete();
            $existingBank?->delete();

            return;
        }

        $sourceLabel = $bank->tipe_transaksi === 'BANK_KELUAR' ? 'Bank Keluar' : 'Bank Masuk';
        $tanggal = $bank->tanggal_transaksi ? Carbon::parse($bank->tanggal_transaksi)->toDateString() : now()->toDateString();
        $periode = $bank->periode ?: Carbon::parse($tanggal)->format('F Y');
        $note = $this->buildMirrorNote($sourceLabel, (string) $bank->kode_transaksi, $bank->keterangan);

        // Kasus A: Lawan adalah akun Kas (Bank Keluar -> Kas Masuk, Bank Masuk -> Kas Keluar)
        if ($this->isCashAccountCoa($lawanCoa)) {
            $existingBank?->delete();

            $payload = [
                'tipe_transaksi'     => $bank->tipe_transaksi === 'BANK_KELUAR' ? 'KAS_MASUK' : 'KAS_KELUAR',
                'gudang'             => $bank->gudang ?: 'TTC',
                'tanggal_transaksi'  => $tanggal,
                'periode'            => $periode,
                'account_kas_id'     => $lawanCoa->id,
                'account_bank_id'    => $bank->account_bank_id,
                'nominal'            => (float) $bank->nominal,
                'keterangan'         => $note,
                'status'             => $bank->status ?: 'ACTIVE',
                'mirror_source_type' => 'TRANS_BANK',
                'mirror_source_id'   => $bank->id,
                'mirror_source_code' => $bank->kode_transaksi,
            ];

            if ($existingKas) {
                $existingKas->fill($payload)->saveQuietly();
            } else {
                $payload['kode_transaksi'] = $this->generateKodeKas(Carbon::parse($tanggal));
                TransKas::create($payload);
            }

            return;
        }

        // Kasus B: Transfer Antar Bank (Bank Keluar BCA -> Bank Masuk BRI, atau sebaliknya)
        if ($this->isBankAccountCoa($lawanCoa)) {
            $existingKas?->delete();

            $payload = [
                'tipe_transaksi'     => $bank->tipe_transaksi === 'BANK_KELUAR' ? 'BANK_MASUK' : 'BANK_KELUAR',
                'gudang'             => $bank->gudang ?: 'TTC',
                'tanggal_transaksi'  => $tanggal,
                'periode'            => $periode,
                'account_bank_id'    => $lawanCoa->id,
                'account_lawan_id'   => $bank->account_bank_id,
                'nominal'            => (float) $bank->nominal,
                'bank'               => $this->extractBankShortName($lawanCoa),
                'keterangan'         => $note,
                'status'             => $bank->status ?: 'ACTIVE',
                'mirror_source_type' => 'TRANS_BANK',
                'mirror_source_id'   => $bank->id,
                'mirror_source_code' => $bank->kode_transaksi,
            ];

            if ($existingBank) {
                $existingBank->fill($payload)->saveQuietly();
            } else {
                $payload['kode_transaksi'] = $this->generateKodeBank(Carbon::parse($tanggal));
                TransKasBank::create($payload);
            }

            return;
        }

        // Kasus C: Akun lawan bukan Kas maupun Bank -> bersihkan mirror lama jika sebelumnya sempat di-link
        $existingKas?->delete();
        $existingBank?->delete();
    }

    /**
     * Backfill mirror secara aman untuk transaksi Kas & Bank historis yang belum memiliki pasangan mirror
     * (tidak menyentuh coa_movements dan melewati transaksi yang sudah memiliki pasangan manual identik).
     *
     * @return array{kas_mirrored: int, bank_mirrored: int}
     */
    public function backfillMissingMirrors(): array
    {
        if (! $this->mirrorColumnsAvailable()) {
            return ['kas_mirrored' => 0, 'bank_mirrored' => 0];
        }

        $kasMirrored = 0;
        $bankMirrored = 0;

        $kasRows = TransKas::nonMirror()->orderBy('id')->get();
        foreach ($kasRows as $kas) {
            $lawan = $kas->account_bank_id ? MasterCOA::find($kas->account_bank_id) : null;
            if (! $this->isBankAccountCoa($lawan)) {
                continue;
            }

            $alreadyMirrored = TransKasBank::where('mirror_source_type', 'TRANS_KAS')
                ->where('mirror_source_id', $kas->id)
                ->exists();
            if ($alreadyMirrored) {
                continue;
            }

            $oppositeType = $kas->tipe_transaksi === 'KAS_MASUK' ? 'BANK_KELUAR' : 'BANK_MASUK';
            $manualExists = TransKasBank::nonMirror()
                ->where('tipe_transaksi', $oppositeType)
                ->where('account_bank_id', $kas->account_bank_id)
                ->where('account_lawan_id', $kas->account_kas_id)
                ->whereDate('tanggal_transaksi', $kas->tanggal_transaksi)
                ->where('nominal', $kas->nominal)
                ->exists();
            if ($manualExists) {
                continue;
            }

            $this->syncMirrorForKas($kas);
            $kasMirrored++;
        }

        $bankRows = TransKasBank::nonMirror()->orderBy('id')->get();
        foreach ($bankRows as $bank) {
            $lawan = $bank->account_lawan_id ? MasterCOA::find($bank->account_lawan_id) : null;
            if (! $this->isCashAccountCoa($lawan) && ! $this->isBankAccountCoa($lawan)) {
                continue;
            }

            $alreadyMirrored = TransKas::where('mirror_source_type', 'TRANS_BANK')->where('mirror_source_id', $bank->id)->exists()
                || TransKasBank::where('mirror_source_type', 'TRANS_BANK')->where('mirror_source_id', $bank->id)->exists();
            if ($alreadyMirrored) {
                continue;
            }

            if ($this->isCashAccountCoa($lawan)) {
                $oppositeType = $bank->tipe_transaksi === 'BANK_KELUAR' ? 'KAS_MASUK' : 'KAS_KELUAR';
                $manualExists = TransKas::nonMirror()
                    ->where('tipe_transaksi', $oppositeType)
                    ->where('account_kas_id', $bank->account_lawan_id)
                    ->where('account_bank_id', $bank->account_bank_id)
                    ->whereDate('tanggal_transaksi', $bank->tanggal_transaksi)
                    ->where('nominal', $bank->nominal)
                    ->exists();
                if ($manualExists) {
                    continue;
                }
            } else {
                $oppositeType = $bank->tipe_transaksi === 'BANK_KELUAR' ? 'BANK_MASUK' : 'BANK_KELUAR';
                $manualExists = TransKasBank::nonMirror()
                    ->where('tipe_transaksi', $oppositeType)
                    ->where('account_bank_id', $bank->account_lawan_id)
                    ->where('account_lawan_id', $bank->account_bank_id)
                    ->whereDate('tanggal_transaksi', $bank->tanggal_transaksi)
                    ->where('nominal', $bank->nominal)
                    ->exists();
                if ($manualExists) {
                    continue;
                }
            }

            $this->syncMirrorForBank($bank);
            $bankMirrored++;
        }

        return ['kas_mirrored' => $kasMirrored, 'bank_mirrored' => $bankMirrored];
    }

    /*
    |--------------------------------------------------------------------------
    | TRANSAKSI OPERASIONAL & PENGAJUAN DIVISI (OperasionalPay)
    |--------------------------------------------------------------------------
    */

    /**
     * Pengajuan operasional oleh divisi (tanpa COA akuntansi, status PENDING, 0 mutasi jurnal).
     */
    public function submitOperasionalRequest(array $data, bool $sendNotification = true): OperasionalPay
    {
        return DB::transaction(function () use ($data, $sendNotification) {
            $itemsInput = $data['items'] ?? null;
            unset($data['items']);

            $tanggal = isset($data['tanggal_transaksi'])
                ? Carbon::parse($data['tanggal_transaksi'])
                : now();

            $data['tanggal_transaksi'] = $tanggal->toDateString();
            $data['periode'] = $tanggal->format('Y-m');
            $data['gudang'] = $data['gudang'] ?? 'TTC';
            $data['status'] = 'ACTIVE';
            $data['approval_status'] = OperasionalPay::APPROVAL_PENDING;
            $data['requested_by'] = $data['requested_by'] ?? auth()->id();
            $data['account_kas_id'] = null;
            $data['account_beban_id'] = null;

            if (empty($data['kode_transaksi']) || $data['kode_transaksi'] === 'AUTO') {
                $data['kode_transaksi'] = $this->generateKodeOperasional($tanggal);
            }

            if (is_array($itemsInput) && count($itemsInput) > 0) {
                $computedTotal = 0.0;
                foreach ($itemsInput as $row) {
                    $qty = max(0.0, (float) ($row['qty'] ?? 0));
                    $harga = max(0.0, (float) ($row['harga_satuan'] ?? 0));
                    $computedTotal += round($qty * $harga, 2);
                }
                if ($computedTotal > 0) {
                    $data['nominal'] = round($computedTotal, 2);
                }
            }

            /** @var OperasionalPay $op */
            $op = OperasionalPay::create($data);

            if (is_array($itemsInput) && count($itemsInput) > 0) {
                foreach ($itemsInput as $row) {
                    if (blank($row['nama_item'] ?? null)) {
                        continue;
                    }
                    $qty = max(0.0, (float) ($row['qty'] ?? 1));
                    $harga = max(0.0, (float) ($row['harga_satuan'] ?? 0));
                    $op->items()->create([
                        'nama_item'    => trim((string) $row['nama_item']),
                        'qty'          => $qty,
                        'satuan'       => trim((string) ($row['satuan'] ?? 'pcs')) ?: 'pcs',
                        'harga_satuan' => $harga,
                        'subtotal'     => round($qty * $harga, 2),
                        'catatan'      => $row['catatan'] ?? null,
                    ]);
                }
                $this->recalculateOperasionalTotalFromItems($op, false);
            }

            // Pastikan tidak ada mutasi jurnal saat masih PENDING
            $this->deleteMovementsFor('OPERASIONAL_PAY', $op->id);

            if ($sendNotification) {
                $this->notifyFinanceOperasionalRequest($op);
            }

            return $op->fresh(['items', 'departemen', 'karyawan']);
        });
    }

    /**
     * Sinkronisasi nominal header OperasionalPay dari jumlah subtotal item child (bila ada item).
     */
    public function recalculateOperasionalTotalFromItems(OperasionalPay $op, bool $resyncJournal = true): OperasionalPay
    {
        $op->load('items');
        if ($op->items->isNotEmpty()) {
            $sum = round((float) $op->items->sum(fn ($it) => round((float) $it->qty * (float) $it->harga_satuan, 2)), 2);
            if ($sum > 0 && abs($sum - (float) $op->nominal) >= 0.01) {
                $op->updateQuietly(['nominal' => $sum]);
                $op->nominal = $sum;
            }
        }

        if ($resyncJournal && $op->isApproved()) {
            $this->syncOperasionalMovements($op);
        }

        return $op;
    }

    /**
     * ACC Pengajuan Operasional oleh Finance sambil menetapkan COA Kas/Bank & COA Beban/Aset.
     * Seketika memposting jurnal Double-Entry ke coa_movements.
     */
    public function approveOperasional(OperasionalPay $op, array $data): OperasionalPay
    {
        return DB::transaction(function () use ($op, $data) {
            $op = OperasionalPay::lockForUpdate()->findOrFail($op->id);

            if (! $op->isPendingApproval()) {
                throw ValidationException::withMessages([
                    'approval_status' => 'Pengajuan ini sudah diproses sebelumnya.',
                ]);
            }

            $kasId = $data['account_kas_id'] ?? null;
            $bebanId = $data['account_beban_id'] ?? null;
            $nominal = round((float) ($data['nominal'] ?? $op->nominal), 2);

            if (empty($kasId)) {
                throw ValidationException::withMessages([
                    'account_kas_id' => 'Akun COA Kas / Bank pembayar wajib dipilih saat ACC.',
                ]);
            }

            if (empty($bebanId)) {
                throw ValidationException::withMessages([
                    'account_beban_id' => 'Akun COA Beban / Aset wajib dipilih saat ACC.',
                ]);
            }

            if ((int) $kasId === (int) $bebanId) {
                throw ValidationException::withMessages([
                    'account_beban_id' => 'Akun COA Beban / Aset tidak boleh sama dengan Akun Kas / Bank pembayar.',
                ]);
            }

            if ($nominal <= 0) {
                throw ValidationException::withMessages([
                    'nominal' => 'Nominal yang disetujui harus lebih besar dari 0.',
                ]);
            }

            $tanggal = ! empty($data['tanggal_transaksi'])
                ? Carbon::parse($data['tanggal_transaksi'])
                : ($op->tanggal_transaksi ? Carbon::parse($op->tanggal_transaksi) : now());

            $updatePayload = [
                'tanggal_transaksi' => $tanggal->toDateString(),
                'periode'           => $tanggal->format('Y-m'),
                'account_kas_id'    => $kasId,
                'account_beban_id'  => $bebanId,
                'nominal'           => $nominal,
                'approval_status'   => OperasionalPay::APPROVAL_APPROVED,
                'status'            => 'ACTIVE',
                'approved_by'       => auth()->id(),
                'approved_at'       => now(),
                'approval_notes'    => $data['approval_notes'] ?? null,
                'rejected_by'       => null,
                'rejected_at'       => null,
                'rejected_reason'   => null,
            ];

            if (array_key_exists('supplier_id', $data)) {
                $updatePayload['supplier_id'] = $data['supplier_id'];
            }
            if (! empty($data['bukti_struk'])) {
                $updatePayload['bukti_struk'] = $data['bukti_struk'];
            }

            $op->update($updatePayload);

            $this->syncOperasionalMovements($op);

            $this->notifyRequesterDecision($op, true);

            return $op->fresh(['items', 'accountKas', 'accountBeban', 'departemen', 'karyawan']);
        });
    }

    /**
     * Tolak Pengajuan Operasional oleh Finance (wajib alasan, 0 mutasi jurnal).
     */
    public function rejectOperasional(OperasionalPay $op, string $reason): OperasionalPay
    {
        return DB::transaction(function () use ($op, $reason) {
            $op = OperasionalPay::lockForUpdate()->findOrFail($op->id);

            if (! $op->isPendingApproval()) {
                throw ValidationException::withMessages([
                    'approval_status' => 'Pengajuan ini sudah diproses sebelumnya.',
                ]);
            }

            $reason = trim($reason);
            if ($reason === '') {
                throw ValidationException::withMessages([
                    'rejected_reason' => 'Alasan penolakan wajib diisi.',
                ]);
            }

            $op->update([
                'approval_status' => OperasionalPay::APPROVAL_REJECTED,
                'status'          => 'INACTIVE',
                'rejected_by'     => auth()->id(),
                'rejected_at'     => now(),
                'rejected_reason' => $reason,
            ]);

            $this->deleteMovementsFor('OPERASIONAL_PAY', $op->id);

            $this->notifyRequesterDecision($op, false);

            return $op->fresh();
        });
    }

    public function recordOperasional(array $data): OperasionalPay
    {
        return DB::transaction(function () use ($data) {
            $itemsInput = $data['items'] ?? null;
            unset($data['items']);

            $nominal = round((float) ($data['nominal'] ?? 0), 2);
            if (is_array($itemsInput) && count($itemsInput) > 0 && $nominal <= 0) {
                foreach ($itemsInput as $row) {
                    $nominal += round(max(0.0, (float) ($row['qty'] ?? 0)) * max(0.0, (float) ($row['harga_satuan'] ?? 0)), 2);
                }
                $data['nominal'] = round($nominal, 2);
            }

            if ($nominal <= 0) {
                throw ValidationException::withMessages([
                    'nominal' => 'Nominal biaya operasional harus lebih besar dari 0.',
                ]);
            }

            if (empty($data['account_kas_id'])) {
                throw ValidationException::withMessages([
                    'account_kas_id' => 'Akun Kas / Bank pembayaran wajib dipilih.',
                ]);
            }

            if (empty($data['account_beban_id'])) {
                throw ValidationException::withMessages([
                    'account_beban_id' => 'Akun Beban operasional wajib dipilih.',
                ]);
            }

            if ((int) $data['account_kas_id'] === (int) $data['account_beban_id']) {
                throw ValidationException::withMessages([
                    'account_beban_id' => 'Akun Beban / Aset tidak boleh sama dengan Akun Kas / Bank pembayar.',
                ]);
            }

            $tanggal = isset($data['tanggal_transaksi'])
                ? Carbon::parse($data['tanggal_transaksi'])
                : now();

            $data['tanggal_transaksi'] = $tanggal->toDateString();
            $data['periode'] = ! empty($data['periode'])
                ? mb_substr((string) $data['periode'], 0, 30)
                : $tanggal->format('Y-m');

            if (empty($data['kode_transaksi']) || $data['kode_transaksi'] === 'AUTO') {
                $data['kode_transaksi'] = $this->generateKodeOperasional($tanggal);
            }

            if (empty($data['status'])) {
                $data['status'] = 'ACTIVE';
            }

            $data['approval_status'] = OperasionalPay::APPROVAL_APPROVED;
            $data['requested_by'] = $data['requested_by'] ?? auth()->id();
            $data['approved_by'] = $data['approved_by'] ?? auth()->id();
            $data['approved_at'] = $data['approved_at'] ?? now();

            /** @var OperasionalPay $op */
            $op = OperasionalPay::create($data);

            if (is_array($itemsInput) && count($itemsInput) > 0) {
                foreach ($itemsInput as $row) {
                    if (blank($row['nama_item'] ?? null)) {
                        continue;
                    }
                    $qty = max(0.0, (float) ($row['qty'] ?? 1));
                    $harga = max(0.0, (float) ($row['harga_satuan'] ?? 0));
                    $op->items()->create([
                        'nama_item'    => trim((string) $row['nama_item']),
                        'qty'          => $qty,
                        'satuan'       => trim((string) ($row['satuan'] ?? 'pcs')) ?: 'pcs',
                        'harga_satuan' => $harga,
                        'subtotal'     => round($qty * $harga, 2),
                        'catatan'      => $row['catatan'] ?? null,
                    ]);
                }
            }

            $this->syncOperasionalMovements($op);

            return $op;
        });
    }

    public function updateOperasional(OperasionalPay $op, array $data): OperasionalPay
    {
        return DB::transaction(function () use ($op, $data) {
            $op = OperasionalPay::lockForUpdate()->findOrFail($op->id);
            unset($data['items']);

            if (isset($data['nominal'])) {
                $nominal = round((float) $data['nominal'], 2);
                if ($nominal <= 0 && ! $op->isPendingApproval()) {
                    throw ValidationException::withMessages([
                        'nominal' => 'Nominal biaya operasional harus lebih besar dari 0.',
                    ]);
                }
                $data['nominal'] = $nominal;
            }

            if (! empty($data['tanggal_transaksi']) && empty($data['periode'])) {
                $data['periode'] = Carbon::parse($data['tanggal_transaksi'])->format('Y-m');
            } elseif (! empty($data['periode'])) {
                $data['periode'] = mb_substr((string) $data['periode'], 0, 30);
            }

            $op->update($data);

            $this->syncOperasionalMovements($op);

            return $op;
        });
    }

    public function deleteOperasional(OperasionalPay $op): bool
    {
        return DB::transaction(function () use ($op) {
            $id = $op->id;
            $deleted = $op->delete();
            $this->deleteMovementsFor('OPERASIONAL_PAY', $id);
            return (bool) $deleted;
        });
    }

    protected function syncOperasionalMovements(OperasionalPay $op): void
    {
        $this->deleteMovementsFor('OPERASIONAL_PAY', $op->id);

        // Hanya transaksi yang sudah APPROVED (dan ACTIVE) dengan COA lengkap yang diposting ke Buku Besar
        if (
            ! $op->isApproved()
            || strtoupper((string) $op->status) === 'INACTIVE'
            || empty($op->account_kas_id)
            || empty($op->account_beban_id)
            || (float) $op->nominal <= 0
        ) {
            return;
        }

        $op->loadMissing(['supplier', 'departemen']);
        $nominal = round((float) $op->nominal, 2);
        $tanggal = $op->tanggal_transaksi ? Carbon::parse($op->tanggal_transaksi)->toDateString() : now()->toDateString();
        $refNo = $op->kode_transaksi;

        $baseDesc = trim((string) ($op->keterangan ?: "Biaya Operasional {$refNo}"));
        $metaTags = array_filter([
            $op->departemen?->nama_departemen ? 'Divisi: ' . $op->departemen->nama_departemen : null,
            filled($op->penerima_nama) ? $op->penerima_nama : null,
        ]);
        if (! empty($metaTags)) {
            $tagText = '[' . implode(' | ', $metaTags) . ']';
            if (! str_contains($baseDesc, $tagText)) {
                $baseDesc .= ' ' . $tagText;
            }
        }

        $desc = $this->appendVendorToRemarks($baseDesc, $op->supplier?->nama_supplier);

        // Kas/Bank berkurang (KREDIT)
        $this->postMovement([
            'coa_id'         => $op->account_kas_id,
            'tanggal'        => $tanggal,
            'reference_type' => 'OPERASIONAL_PAY',
            'reference_id'   => $op->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'KREDIT',
            'nominal'        => $nominal,
            'remarks'        => "Pengeluaran Kas: {$desc}",
        ]);

        // Beban/Aset bertambah (DEBIT)
        if ($op->account_beban_id && (int) $op->account_beban_id !== (int) $op->account_kas_id) {
            $this->postMovement([
                'coa_id'         => $op->account_beban_id,
                'tanggal'        => $tanggal,
                'reference_type' => 'OPERASIONAL_PAY',
                'reference_id'   => $op->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $nominal,
                'remarks'        => "Beban: {$desc}",
            ]);
        }
    }

    public function notifyFinanceOperasionalRequest(OperasionalPay $op): void
    {
        try {
            if (! \App\Support\AppCache::hasTable('notifications')) {
                return;
            }

            $op->loadMissing(['departemen', 'karyawan']);
            $divisi = $op->departemen?->nama_departemen ?? 'Umum';
            $pemohon = $op->karyawan?->nama ?? (auth()->user()?->name ?? 'Karyawan');
            $totalFmt = 'Rp ' . number_format((float) $op->nominal, 0, ',', '.');

            $recipients = \App\Models\User::role(['finance', 'super_admin'])
                ->where('id', '!=', (int) ($op->requested_by ?? 0))
                ->get();

            foreach ($recipients as $recipient) {
                \Filament\Notifications\Notification::make()
                    ->title('Pengajuan Operasional Baru')
                    ->body("{$op->kode_transaksi} dari {$pemohon} ({$divisi}) — {$totalFmt}. Menunggu ACC Finance.")
                    ->warning()
                    ->sendToDatabase($recipient);
            }
        } catch (\Throwable $e) {
            // Jangan gagalkan simpan transaksi bila notifikasi database tidak tersedia
        }
    }

    protected function notifyRequesterDecision(OperasionalPay $op, bool $approved): void
    {
        try {
            if (! \App\Support\AppCache::hasTable('notifications') || ! $op->requested_by) {
                return;
            }

            $recipient = \App\Models\User::find($op->requested_by);
            if (! $recipient || (int) $recipient->id === (int) auth()->id()) {
                return;
            }

            $totalFmt = 'Rp ' . number_format((float) $op->nominal, 0, ',', '.');
            if ($approved) {
                \Filament\Notifications\Notification::make()
                    ->title('Pengajuan Operasional Disetujui')
                    ->body("{$op->kode_transaksi} ({$totalFmt}) telah di-ACC Finance dan dicatat ke pembukuan.")
                    ->success()
                    ->sendToDatabase($recipient);
            } else {
                \Filament\Notifications\Notification::make()
                    ->title('Pengajuan Operasional Ditolak')
                    ->body("{$op->kode_transaksi} ditolak Finance. Alasan: {$op->rejected_reason}")
                    ->danger()
                    ->sendToDatabase($recipient);
            }
        } catch (\Throwable $e) {
            // Abaikan error notifikasi agar transaksi akuntansi tetap aman
        }
    }

    /*
    |--------------------------------------------------------------------------
    | AR INVOICE ACCRUAL HOOKS (Invoice)
    |--------------------------------------------------------------------------
    */

    public function postInvoice(Invoice $invoice): void
    {
        if (in_array($invoice->status, ['Draft', 'Cancelled'], true)) {
            return;
        }

        $grandTotal = round((float) ($invoice->grand_total ?? 0), 2);
        if ($grandTotal <= 0) {
            return;
        }

        $refNo = $invoice->kode_invoice ?? 'INV-' . $invoice->id;
        $tanggal = $invoice->tanggal_invoice
            ? Carbon::parse($invoice->tanggal_invoice)->toDateString()
            : now()->toDateString();
        $namaCustomer = $invoice->customer?->nama_customer ?? 'Customer';

        $subtotal = (float) ($invoice->subtotal ?? 0);
        $ppnPersen = max(0.0, (float) ($invoice->ppn ?? 0));
        $ppnNominal = round(($subtotal * $ppnPersen) / 100, 2);
        if ($ppnNominal >= $grandTotal) {
            $ppnNominal = 0.0;
        }
        $pendapatanNominal = round($grandTotal - $ppnNominal, 2);

        $piutangCoa = $this->resolvePiutangCoa();
        $pendapatanCoa = $this->resolvePendapatanPenjualanCoa();
        $ppnKeluaranCoa = $ppnNominal > 0 ? $this->resolvePpnKeluaranCoa() : null;

        if (! $piutangCoa || ! $pendapatanCoa) {
            return;
        }

        // 1. DEBIT: Piutang Usaha bertambah sebesar Grand Total Tagihan
        $this->postMovement([
            'coa_id'         => $piutangCoa->id,
            'tanggal'        => $tanggal,
            'reference_type' => 'INVOICE',
            'reference_id'   => $invoice->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'DEBIT',
            'nominal'        => $grandTotal,
            'remarks'        => "Pengakuan Piutang Penjualan Invoice {$refNo} ({$namaCustomer})",
        ]);

        // 2. KREDIT: Pendapatan Penjualan (DPP + Ongkir - Diskon)
        if ($ppnKeluaranCoa && $ppnNominal > 0 && $pendapatanNominal > 0) {
            $this->postMovement([
                'coa_id'         => $pendapatanCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'INVOICE',
                'reference_id'   => $invoice->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $pendapatanNominal,
                'remarks'        => "Pendapatan Penjualan Invoice {$refNo} ({$namaCustomer})",
            ]);

            $this->postMovement([
                'coa_id'         => $ppnKeluaranCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'INVOICE',
                'reference_id'   => $invoice->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $ppnNominal,
                'remarks'        => "PPN Keluaran Invoice {$refNo} ({$namaCustomer})",
            ]);
        } else {
            $this->postMovement([
                'coa_id'         => $pendapatanCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'INVOICE',
                'reference_id'   => $invoice->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $grandTotal,
                'remarks'        => "Pendapatan Penjualan Invoice {$refNo} ({$namaCustomer})",
            ]);
        }
    }

    public function syncInvoice(Invoice $invoice): void
    {
        $this->deleteMovementsFor('INVOICE', $invoice->id);
        $this->postInvoice($invoice);
    }

    public function deleteInvoice(Invoice $invoice): void
    {
        $this->deleteMovementsFor('INVOICE', $invoice->id);
    }

    /*
    |--------------------------------------------------------------------------
    | AR INVOICE PAYMENT HOOKS (InvPayment)
    |--------------------------------------------------------------------------
    */

    public function postInvPayment(InvPayment $payment): void
    {
        // Hanya pembayaran berhasil yang boleh menambah mutasi kas/bank.
        if (strtoupper((string) $payment->status) !== 'SUCCESS') {
            return;
        }
        if (empty($payment->coa_id)) {
            return;
        }

        $nominal = (float) $payment->nominal_bayar;
        if ($nominal <= 0) {
            return;
        }

        $invoice = $payment->invoice;
        $refNo = $invoice?->kode_invoice ?? 'INV-' . $payment->invoice_id;
        $tanggal = $payment->tanggal_bayar ? Carbon::parse($payment->tanggal_bayar)->toDateString() : now()->toDateString();
        $desc = "Penerimaan Pembayaran Customer Invoice {$refNo}";

        // 1. DEBIT: Kas/Bank bertambah
        $this->postMovement([
            'coa_id'         => $payment->coa_id,
            'tanggal'        => $tanggal,
            'reference_type' => 'INV_PAYMENT',
            'reference_id'   => $payment->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'DEBIT',
            'nominal'        => $nominal,
            'remarks'        => $desc,
        ]);

        // 2. KREDIT: Piutang Usaha berkurang (Prinsip Double-Entry)
        $piutangCoa = $this->resolvePiutangCoa((int) $payment->coa_id);

        if ($piutangCoa && (int) $piutangCoa->id !== (int) $payment->coa_id) {
            $this->postMovement([
                'coa_id'         => $piutangCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'INV_PAYMENT',
                'reference_id'   => $payment->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $nominal,
                'remarks'        => "Pelunasan Piutang Invoice {$refNo}",
            ]);
        }
    }

    public function syncInvPayment(InvPayment $payment): void
    {
        $this->deleteMovementsFor('INV_PAYMENT', $payment->id);
        $this->postInvPayment($payment);
    }

    public function deleteInvPayment(InvPayment $payment): void
    {
        $this->deleteMovementsFor('INV_PAYMENT', $payment->id);
    }

    /*
    |--------------------------------------------------------------------------
    | AP SUPPLIER BILLING ACCRUAL HOOKS (PoBilling)
    |--------------------------------------------------------------------------
    */

    public function postPoBilling(PoBilling $billing): void
    {
        $billing->loadMissing(['supplier.defaultCoaBeban', 'coaBeban', 'coaDp', 'subcountIn', 'purchaseOrder']);

        $grandTotal = max(0.0, round((float) ($billing->grand_total ?? 0), 2));
        $pph23Nominal = max(0.0, round((float) ($billing->pph23 ?? 0), 2));
        $hutangPph23Coa = $pph23Nominal > 0 ? $this->resolveHutangPph23Coa() : null;
        $effectivePph23 = $hutangPph23Coa ? $pph23Nominal : 0.0;

        $dpNominal = max(0.0, round((float) ($billing->dp ?? 0), 2));
        $dpCoa = $dpNominal > 0 ? ($billing->coaDp ?? $this->resolveUangMukaPembelianCoa()) : null;
        $effectiveDp = $dpCoa ? $dpNominal : 0.0;

        $totalGross = round($grandTotal + $effectivePph23 + $effectiveDp, 2);

        if ($totalGross <= 0) {
            return;
        }

        $isSubcount = $billing->isSubcount();
        $isVendorJasa = $billing->isVendorJasa();
        $refNo = $billing->kode_tagihan ?? 'BILL-' . $billing->id;
        $tanggal = $billing->tanggal_transaksi
            ? Carbon::parse($billing->tanggal_transaksi)->toDateString()
            : now()->toDateString();
        $namaSupplier = $billing->supplier?->nama_supplier
            ?? ($isVendorJasa ? 'Vendor Jasa' : ($isSubcount ? 'Vendor Subcount' : 'Supplier'));
        $docSuffix = $isSubcount && $billing->subcountIn?->no_subcount
            ? " [{$billing->subcountIn->no_subcount}]"
            : ($isVendorJasa && filled($billing->invoice_vendor) ? " [{$billing->invoice_vendor}]" : '');

        $ppnNominal = max(0.0, round((float) ($billing->ppn ?? 0), 2));
        if ($ppnNominal >= $totalGross) {
            $ppnNominal = 0.0;
        }
        $dppNominal = round($totalGross - $ppnNominal, 2);

        $debitBaseCoa = $isVendorJasa
            ? ($billing->coaBeban ?? $billing->supplier?->defaultCoaBeban ?? $this->resolveBiayaSubcountCoa())
            : ($isSubcount
                ? $this->resolveBiayaSubcountCoa()
                : $this->resolvePersediaanBahanCoa());
        $ppnMasukanCoa = $ppnNominal > 0 ? $this->resolvePpnMasukanCoa() : null;
        $hutangCoa = $this->resolveHutangUsahaCoa();

        if (! $debitBaseCoa || ! $hutangCoa) {
            return;
        }

        $debitLabel = $isVendorJasa
            ? "Beban Jasa Vendor Tagihan {$refNo}{$docSuffix} ({$namaSupplier})"
            : ($isSubcount
                ? "Beban Jasa Subcount / Maklon Tagihan {$refNo}{$docSuffix} ({$namaSupplier})"
                : "Pembelian / Persediaan Tagihan {$refNo} ({$namaSupplier})");

        // 1. DEBIT: Biaya Subcount Produksi (502.302) / Persediaan Bahan Baku (101.301) (+ PPN Masukan bila ada)
        if ($ppnMasukanCoa && $ppnNominal > 0 && $dppNominal > 0) {
            $this->postMovement([
                'coa_id'         => $debitBaseCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PO_BILLING',
                'reference_id'   => $billing->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $dppNominal,
                'remarks'        => $debitLabel,
            ]);

            $this->postMovement([
                'coa_id'         => $ppnMasukanCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PO_BILLING',
                'reference_id'   => $billing->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $ppnNominal,
                'remarks'        => "PPN Masukan Tagihan {$refNo}{$docSuffix} ({$namaSupplier})",
            ]);
        } else {
            $this->postMovement([
                'coa_id'         => $debitBaseCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PO_BILLING',
                'reference_id'   => $billing->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $totalGross,
                'remarks'        => $debitLabel,
            ]);
        }

        // 2. KREDIT: Hutang Usaha bertambah sebesar tagihan netto ke vendor
        if ($grandTotal > 0) {
            $this->postMovement([
                'coa_id'         => $hutangCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PO_BILLING',
                'reference_id'   => $billing->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $grandTotal,
                'remarks'        => $isVendorJasa
                    ? "Pengakuan Hutang Jasa Vendor Tagihan {$refNo}{$docSuffix} ({$namaSupplier})"
                    : ($isSubcount
                        ? "Pengakuan Hutang Jasa Subcount Tagihan {$refNo}{$docSuffix} ({$namaSupplier})"
                        : "Pengakuan Hutang Usaha Tagihan {$refNo} ({$namaSupplier})"),
            ]);
        }

        // 3. KREDIT: Hutang PPh 23 (201.303) bila ada pemotongan PPh 23 jasa maklon / vendor jasa
        if ($hutangPph23Coa && $effectivePph23 > 0) {
            $this->postMovement([
                'coa_id'         => $hutangPph23Coa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PO_BILLING',
                'reference_id'   => $billing->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $effectivePph23,
                'remarks'        => "Potongan Hutang PPh 23 Tagihan {$refNo}{$docSuffix} ({$namaSupplier})",
            ]);
        }

        // 4. KREDIT: Uang Muka Pembelian (101.601/101.602) atau Kas/Bank bila ada Uang Muka / DP
        if ($dpCoa && $effectiveDp > 0) {
            $isDirectCashBank = $this->isCashAccountCoa($dpCoa) || $this->isBankAccountCoa($dpCoa);
            $dpRemarks = $isDirectCashBank
                ? "Pembayaran Uang Muka (DP) Tagihan {$refNo}{$docSuffix} ({$namaSupplier})"
                : "Pengurangan / Offset Uang Muka (DP) Tagihan {$refNo}{$docSuffix} ({$namaSupplier})";

            $this->postMovement([
                'coa_id'         => $dpCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PO_BILLING',
                'reference_id'   => $billing->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $effectiveDp,
                'remarks'        => $dpRemarks,
            ]);
        }
    }

    public function syncMirrorForPoBillingDp(PoBilling $billing): void
    {
        if (! $this->mirrorColumnsAvailable()) {
            return;
        }

        $billing->load(['coaDp', 'coaBeban', 'supplier.defaultCoaBeban', 'subcountIn']);

        $existingKas = TransKas::where('mirror_source_type', 'PO_BILLING_DP')
            ->where('mirror_source_id', $billing->id)
            ->first();
        $existingBank = TransKasBank::where('mirror_source_type', 'PO_BILLING_DP')
            ->where('mirror_source_id', $billing->id)
            ->first();

        $dp = max(0.0, round((float) ($billing->dp ?? 0), 2));
        $dpCoa = $dp > 0 ? $billing->coaDp : null;

        // Hanya mirror bila DP > 0 dan sumber DP memotong Kas/Bank langsung (bukan offset 101.601/602)
        if ($dp <= 0 || ! $dpCoa || (! $this->isBankAccountCoa($dpCoa) && ! $this->isCashAccountCoa($dpCoa))) {
            $existingKas?->delete();
            $existingBank?->delete();

            return;
        }

        $refNo = $billing->kode_tagihan ?: ('BILL-' . $billing->id);
        $tanggal = $billing->tanggal_transaksi
            ? Carbon::parse($billing->tanggal_transaksi)->toDateString()
            : now()->toDateString();
        $periode = Carbon::parse($tanggal)->format('F Y');
        $vendorName = $billing->supplier?->nama_supplier;
        $detailNote = $billing->keterangan
            ?: ($vendorName ? "Uang Muka (DP) ke {$vendorName}" : "Uang Muka (DP) Tagihan {$refNo}");
        $note = $this->buildMirrorNote('DP Tagihan', $refNo, $detailNote);

        $debitBaseCoa = $billing->isVendorJasa()
            ? ($billing->coaBeban ?? $billing->supplier?->defaultCoaBeban ?? $this->resolveBiayaSubcountCoa())
            : ($billing->isSubcount()
                ? $this->resolveBiayaSubcountCoa()
                : $this->resolvePersediaanBahanCoa());

        if ($this->isBankAccountCoa($dpCoa)) {
            $existingKas?->delete();

            $payload = [
                'tipe_transaksi'     => 'BANK_KELUAR',
                'gudang'             => 'TTC',
                'tanggal_transaksi'  => $tanggal,
                'periode'            => $periode,
                'account_bank_id'    => $dpCoa->id,
                'account_lawan_id'   => $debitBaseCoa?->id,
                'supplier_id'        => $billing->supplier_id,
                'nominal'            => $dp,
                'bank'               => $this->extractBankShortName($dpCoa),
                'atas_nama'          => $billing->supplier?->atas_nama_rekening,
                'no_rekening'        => $billing->supplier?->no_rekening,
                'keterangan'         => $note,
                'status'             => 'ACTIVE',
                'mirror_source_type' => 'PO_BILLING_DP',
                'mirror_source_id'   => $billing->id,
                'mirror_source_code' => $refNo,
            ];

            if ($existingBank) {
                $existingBank->fill($payload)->saveQuietly();
            } else {
                $payload['kode_transaksi'] = $this->generateKodeBank(Carbon::parse($tanggal));
                TransKasBank::create($payload);
            }

            return;
        }

        // Sumber DP adalah Kas Tunai (Petty Cash)
        $existingBank?->delete();

        $payload = [
            'tipe_transaksi'     => 'KAS_KELUAR',
            'gudang'             => 'TTC',
            'tanggal_transaksi'  => $tanggal,
            'periode'            => $periode,
            'account_kas_id'     => $dpCoa->id,
            'account_bank_id'    => $debitBaseCoa?->id,
            'supplier_id'        => $billing->supplier_id,
            'nominal'            => $dp,
            'keterangan'         => $note,
            'status'             => 'ACTIVE',
            'mirror_source_type' => 'PO_BILLING_DP',
            'mirror_source_id'   => $billing->id,
            'mirror_source_code' => $refNo,
        ];

        if ($existingKas) {
            $existingKas->fill($payload)->saveQuietly();
        } else {
            $payload['kode_transaksi'] = $this->generateKodeKas(Carbon::parse($tanggal));
            TransKas::create($payload);
        }
    }

    public function syncPoBilling(PoBilling $billing): void
    {
        $this->deleteMovementsFor('PO_BILLING', $billing->id);
        $this->postPoBilling($billing);
        $this->syncMirrorForPoBillingDp($billing);
    }

    public function deletePoBilling(PoBilling $billing): void
    {
        $this->deleteMirrorsFor('PO_BILLING_DP', $billing->id);
        $this->deleteMovementsFor('PO_BILLING', $billing->id);
    }

    /*
    |--------------------------------------------------------------------------
    | AP SUPPLIER PAYMENT HOOKS (PoBillPay)
    |--------------------------------------------------------------------------
    */

    public function postPoBillPay(PoBillPay $payment): void
    {
        $payment->loadMissing('poBilling.supplier');
        $refNo = $payment->kode_pembayaran;
        $tanggal = $payment->tanggal_pembayaran ? Carbon::parse($payment->tanggal_pembayaran)->toDateString() : now()->toDateString();
        $billing = $payment->poBilling;
        $billNo = $billing?->kode_tagihan ?? 'BILL-' . $payment->po_billing_id;
        $vendorName = $billing?->supplier?->nama_supplier;
        $payLabel = $billing?->isVendorJasa() ? 'Tagihan Vendor Jasa' : 'Tagihan Supplier';
        $debtLabel = $billing?->isVendorJasa() ? 'Hutang Vendor Jasa' : 'Hutang Supplier';

        foreach ($payment->items as $item) {
            $nominal = (float) $item->nominal_pembayaran;
            if ($nominal <= 0) {
                continue;
            }

            // 1. KREDIT: Kas/Bank berkurang membayar supplier / vendor
            if ($item->coa_kredit_id) {
                $this->postMovement([
                    'coa_id'         => $item->coa_kredit_id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'PO_BILL_PAY',
                    'reference_id'   => $payment->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $nominal,
                    'remarks'        => $this->appendVendorToRemarks("Pembayaran {$payLabel} {$billNo} ({$refNo})", $vendorName),
                ]);
            }

            // 2. DEBIT: Hutang dagang berkurang (fallback otomatis ke Utang Usaha 2111 bila kosong)
            $debitCoaId = $item->coa_debit_id;
            if (! $debitCoaId || (int) $debitCoaId === (int) $item->coa_kredit_id) {
                $debitCoaId = $this->resolveHutangUsahaCoa((int) $item->coa_kredit_id)?->id;
            }

            if ($debitCoaId && (int) $debitCoaId !== (int) $item->coa_kredit_id) {
                $this->postMovement([
                    'coa_id'         => $debitCoaId,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'PO_BILL_PAY',
                    'reference_id'   => $payment->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'DEBIT',
                    'nominal'        => $nominal,
                    'remarks'        => $this->appendVendorToRemarks("Pelunasan {$debtLabel} {$billNo} ({$refNo})", $vendorName),
                ]);
            }
        }
    }

    public function syncPoBillPay(PoBillPay $payment): void
    {
        $this->deleteMovementsFor('PO_BILL_PAY', $payment->id);
        $this->postPoBillPay($payment);
    }

    public function deletePoBillPay(PoBillPay $payment): void
    {
        $this->deleteMovementsFor('PO_BILL_PAY', $payment->id);
    }

    /*
    |--------------------------------------------------------------------------
    | PAYROLL HOOKS — JURNAL MULTI-LINE PSAK (Gaji, BPJS, Kasbon, PPh 21)
    |--------------------------------------------------------------------------
    */

    public function postPayroll(Gaji $gaji): void
    {
        if (empty($gaji->account_kas_id) || $gaji->status !== 'Paid' || ! ($gaji->post_to_ledger ?? false)) {
            return;
        }

        $gaji->loadMissing(['karyawan.departemen']);

        $thp = round(max(0.0, (float) $gaji->gaji_bersih), 2);
        $potPinjaman = round(max(0.0, (float) ($gaji->potongan_pinjaman ?? 0)), 2);
        $potBpjsKaryawan = round(max(0.0, (float) ($gaji->potongan_bpjs ?? 0)), 2);
        $bpjsPerusahaan = round(max(0.0, (float) ($gaji->bpjs_perusahaan ?? 0)), 2);
        $potPph21 = round(max(0.0, (float) ($gaji->potongan_pph21 ?? 0)), 2);
        $potLain = round(max(0.0, (float) ($gaji->potongan_lain ?? 0)), 2);

        // Beban Gaji yang diakui (Net Gross = THP + potongan titipan/kasbon/pajak/bpjs karyawan)
        // Dijamin 100% seimbang: DEBIT (Beban Gaji + Beban BPJS PT) === KREDIT (Kas + Piutang Karyawan + BPJS Terutang + PPh21 + Pot.Lain)
        $bebanGaji = round($thp + $potPinjaman + $potBpjsKaryawan + $potPph21 + $potLain, 2);
        $totalBpjsTerutang = round($potBpjsKaryawan + $bpjsPerusahaan, 2);

        if ($bebanGaji <= 0 && $bpjsPerusahaan <= 0) {
            return;
        }

        $bebanGajiCoa = $this->resolveBebanGajiCoa($gaji);
        if (! $bebanGajiCoa) {
            return;
        }

        // Simpan jejak COA Beban yang dipakai untuk audit Cost Center
        if ((int) $gaji->coa_beban_id !== (int) $bebanGajiCoa->id) {
            $gaji->updateQuietly(['coa_beban_id' => $bebanGajiCoa->id]);
        }

        $refNo = $gaji->kode_slip;
        $tanggal = $gaji->tanggal_pembayaran ? Carbon::parse($gaji->tanggal_pembayaran)->toDateString() : now()->toDateString();
        $namaKaryawan = $gaji->karyawan?->nama ?? "Karyawan #{$gaji->karyawan_id}";

        // === SISI DEBIT ===
        // 1. DEBIT: Beban Gaji (5201 Produksi / 6101 Sales / 6201 Admin / 6301 Umum)
        if ($bebanGaji > 0) {
            $this->postMovement([
                'coa_id'         => $bebanGajiCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PAYROLL',
                'reference_id'   => $gaji->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $bebanGaji,
                'remarks'        => "Beban Gaji {$namaKaryawan} Periode {$gaji->periode} ({$refNo})",
            ]);
        }

        // 2. DEBIT: Kontribusi BPJS Perusahaan (6502) bila ada porsi perusahaan (misal 3,7%)
        if ($bpjsPerusahaan > 0) {
            $bpjsBebanCoa = $this->resolveBebanBpjsCoa();
            if ($bpjsBebanCoa) {
                $this->postMovement([
                    'coa_id'         => $bpjsBebanCoa->id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'PAYROLL',
                    'reference_id'   => $gaji->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'DEBIT',
                    'nominal'        => $bpjsPerusahaan,
                    'remarks'        => "Beban BPJS Perusahaan {$namaKaryawan} Periode {$gaji->periode} ({$refNo})",
                ]);
            }
        }

        // === SISI KREDIT ===
        // 3. KREDIT: Kas/Bank Pembayar sebesar Take Home Pay (THP)
        if ($thp > 0) {
            $this->postMovement([
                'coa_id'         => $gaji->account_kas_id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PAYROLL',
                'reference_id'   => $gaji->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $thp,
                'remarks'        => "Transfer/Bayar Gaji (THP) {$namaKaryawan} Periode {$gaji->periode} ({$refNo})",
            ]);
        }

        // 4. KREDIT: Piutang Karyawan / Kasbon (1131) berkurang saat dipotong di slip gaji
        if ($potPinjaman > 0) {
            $piutangKaryawanCoa = $this->resolvePiutangKaryawanCoa();
            if ($piutangKaryawanCoa) {
                $this->postMovement([
                    'coa_id'         => $piutangKaryawanCoa->id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'PAYROLL',
                    'reference_id'   => $gaji->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $potPinjaman,
                    'remarks'        => "Pelunasan Kasbon/Pinjaman via Gaji {$namaKaryawan} Periode {$gaji->periode} ({$refNo})",
                ]);
            }
        }

        // 5. KREDIT: Kewajiban Setor BPJS (2133) = Potongan Karyawan + Porsi Perusahaan
        if ($totalBpjsTerutang > 0) {
            $hutangBpjsCoa = $this->resolveHutangBpjsCoa();
            if ($hutangBpjsCoa) {
                $this->postMovement([
                    'coa_id'         => $hutangBpjsCoa->id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'PAYROLL',
                    'reference_id'   => $gaji->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $totalBpjsTerutang,
                    'remarks'        => "BPJS Terutang (Karyawan + PT) {$namaKaryawan} Periode {$gaji->periode} ({$refNo})",
                ]);
            }
        }

        // 6. KREDIT: PPh 21 Terutang (2122)
        if ($potPph21 > 0) {
            $pph21Coa = $this->resolveHutangPph21Coa();
            if ($pph21Coa) {
                $this->postMovement([
                    'coa_id'         => $pph21Coa->id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'PAYROLL',
                    'reference_id'   => $gaji->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $potPph21,
                    'remarks'        => "PPh 21 Terutang {$namaKaryawan} Periode {$gaji->periode} ({$refNo})",
                ]);
            }
        }

        // 7. KREDIT: Potongan Tabungan / Lainnya Karyawan (2134)
        if ($potLain > 0) {
            $hutangLainCoa = $this->resolveHutangKaryawanLainCoa();
            if ($hutangLainCoa) {
                $this->postMovement([
                    'coa_id'         => $hutangLainCoa->id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'PAYROLL',
                    'reference_id'   => $gaji->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $potLain,
                    'remarks'        => "Titipan/Tabungan/Potongan Lain {$namaKaryawan} Periode {$gaji->periode} ({$refNo})",
                ]);
            }
        }
    }

    public function syncPayroll(Gaji $gaji): void
    {
        $this->deleteMovementsFor('PAYROLL', $gaji->id);
        if ($gaji->status === 'Paid' && ($gaji->post_to_ledger ?? false)) {
            $this->postPayroll($gaji);
        }
    }

    public function deletePayroll(Gaji $gaji): void
    {
        $this->deleteMovementsFor('PAYROLL', $gaji->id);
    }

    public function postPayrollBorongan(PayrollBorongan $pb): void
    {
        if (empty($pb->account_kas_id) || $pb->status !== 'Paid' || ! $pb->post_to_ledger) {
            return;
        }

        $nominal = round((float) $pb->grand_total, 2);
        if ($nominal <= 0) {
            return;
        }

        $refNo = $pb->kode_bukti;
        $tanggal = $pb->tanggal_transaksi ? Carbon::parse($pb->tanggal_transaksi)->toDateString() : now()->toDateString();
        $desc = "Pembayaran Payroll Borongan {$refNo} Periode {$pb->periode}";

        // 1. KREDIT: Kas/Bank berkurang
        $this->postMovement([
            'coa_id'         => $pb->account_kas_id,
            'tanggal'        => $tanggal,
            'reference_type' => 'PAYROLL_BORONGAN',
            'reference_id'   => $pb->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'KREDIT',
            'nominal'        => $nominal,
            'remarks'        => $desc,
        ]);

        // 2. DEBIT: Beban Gaji Produksi / Tenaga Kerja Langsung (5201)
        $setting = HrPayrollSetting::first();
        $bebanCoa = ! empty($pb->coa_beban_id)
            ? MasterCOA::find((int) $pb->coa_beban_id)
            : ($setting?->coa_beban_gaji_produksi_id ? MasterCOA::find((int) $setting->coa_beban_gaji_produksi_id) : null);

        if (! $bebanCoa) {
            $bebanCoa = $this->resolveCoa(
                ['502.201', '602.002', '602.001', '5201', '5200', '6301'],
                ['BIAYA TENAGA KERJA LANGSUNG', 'GAJI KARYAWAN BORONGAN', 'Gaji Produksi', 'Tenaga Kerja Langsung']
            );
        }

        if ($bebanCoa && (int) $bebanCoa->id !== (int) $pb->account_kas_id) {
            if ((int) $pb->coa_beban_id !== (int) $bebanCoa->id) {
                $pb->updateQuietly(['coa_beban_id' => $bebanCoa->id]);
            }

            $this->postMovement([
                'coa_id'         => $bebanCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'PAYROLL_BORONGAN',
                'reference_id'   => $pb->id,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $nominal,
                'remarks'        => "Beban Tenaga Kerja Borongan {$refNo} Periode {$pb->periode}",
            ]);
        }
    }

    public function syncPayrollBorongan(PayrollBorongan $pb): void
    {
        $this->deleteMovementsFor('PAYROLL_BORONGAN', $pb->id);
        if ($pb->status === 'Paid' && $pb->post_to_ledger) {
            $this->postPayrollBorongan($pb);
        }
    }

    public function deletePayrollBorongan(PayrollBorongan $pb): void
    {
        $this->deleteMovementsFor('PAYROLL_BORONGAN', $pb->id);
    }

    /*
    |--------------------------------------------------------------------------
    | PINJAMAN / KASBON KARYAWAN & SETORAN BPJS HOOKS
    |--------------------------------------------------------------------------
    */

    public function postPinjamanDisbursement(PengPinjaman $pinjaman): void
    {
        if (! $pinjaman->is_disbursed || ! $pinjaman->post_to_ledger || empty($pinjaman->account_kas_id)) {
            return;
        }

        $nominal = round((float) $pinjaman->nilai_pinjaman, 2);
        if ($nominal <= 0) {
            return;
        }

        $piutangCoa = $this->resolvePiutangKaryawanCoa();
        if (! $piutangCoa || (int) $piutangCoa->id === (int) $pinjaman->account_kas_id) {
            return;
        }

        $refNo = $pinjaman->nomor_bukti ?: 'PJM-' . $pinjaman->id;
        $tanggal = $pinjaman->tanggal_pencairan
            ? Carbon::parse($pinjaman->tanggal_pencairan)->toDateString()
            : ($pinjaman->tanggal_pengajuan ? Carbon::parse($pinjaman->tanggal_pengajuan)->toDateString() : now()->toDateString());
        $nama = $pinjaman->karyawan?->nama ?? "Karyawan #{$pinjaman->karyawan_id}";

        // 1. DEBIT: Piutang Karyawan (1131) bertambah
        $this->postMovement([
            'coa_id'         => $piutangCoa->id,
            'tanggal'        => $tanggal,
            'reference_type' => 'PINJAMAN_CAIR',
            'reference_id'   => $pinjaman->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'DEBIT',
            'nominal'        => $nominal,
            'remarks'        => "Pencairan Kasbon/Pinjaman Karyawan {$nama} ({$refNo})",
        ]);

        // 2. KREDIT: Kas/Bank Pembayar berkurang
        $this->postMovement([
            'coa_id'         => $pinjaman->account_kas_id,
            'tanggal'        => $tanggal,
            'reference_type' => 'PINJAMAN_CAIR',
            'reference_id'   => $pinjaman->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'KREDIT',
            'nominal'        => $nominal,
            'remarks'        => "Pengeluaran Kas Pencairan Kasbon {$nama} ({$refNo})",
        ]);
    }

    public function syncPinjamanDisbursement(PengPinjaman $pinjaman): void
    {
        $this->deleteMovementsFor('PINJAMAN_CAIR', $pinjaman->id);
        if ($pinjaman->is_disbursed && $pinjaman->post_to_ledger) {
            $this->postPinjamanDisbursement($pinjaman);
        }
    }

    public function deletePinjamanDisbursement(PengPinjaman $pinjaman): void
    {
        $this->deleteMovementsFor('PINJAMAN_CAIR', $pinjaman->id);
    }

    public function postPinjamanManualPayment(PembPinjaman $pemb): void
    {
        // Potongan pinjaman lewat slip gaji sudah dikredit otomatis di postPayroll -> anti dobel!
        if (! empty($pemb->gaji_id) || ! $pemb->post_to_ledger || empty($pemb->account_kas_id)) {
            return;
        }

        $nominal = round((float) $pemb->nominal_pembayaran, 2);
        if ($nominal <= 0) {
            return;
        }

        $piutangCoa = $this->resolvePiutangKaryawanCoa();
        if (! $piutangCoa || (int) $piutangCoa->id === (int) $pemb->account_kas_id) {
            return;
        }

        $refNo = $pemb->no_bukti ?: 'BYR-' . $pemb->id;
        $tanggal = $pemb->tanggal_pembayaran ? Carbon::parse($pemb->tanggal_pembayaran)->toDateString() : now()->toDateString();
        $nama = $pemb->karyawan?->nama ?? "Karyawan #{$pemb->karyawan_id}";

        // 1. DEBIT: Kas/Bank bertambah
        $this->postMovement([
            'coa_id'         => $pemb->account_kas_id,
            'tanggal'        => $tanggal,
            'reference_type' => 'PINJAMAN_BAYAR',
            'reference_id'   => $pemb->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'DEBIT',
            'nominal'        => $nominal,
            'remarks'        => "Penerimaan Cicilan Kasbon Manual {$nama} ({$refNo})",
        ]);

        // 2. KREDIT: Piutang Karyawan (1131) berkurang
        $this->postMovement([
            'coa_id'         => $piutangCoa->id,
            'tanggal'        => $tanggal,
            'reference_type' => 'PINJAMAN_BAYAR',
            'reference_id'   => $pemb->id,
            'reference_no'   => $refNo,
            'movement_type'  => 'KREDIT',
            'nominal'        => $nominal,
            'remarks'        => "Pelunasan Piutang Karyawan Manual {$nama} ({$refNo})",
        ]);
    }

    public function syncPinjamanManualPayment(PembPinjaman $pemb): void
    {
        $this->deleteMovementsFor('PINJAMAN_BAYAR', $pemb->id);
        if (empty($pemb->gaji_id) && $pemb->post_to_ledger) {
            $this->postPinjamanManualPayment($pemb);
        }
    }

    public function deletePinjamanManualPayment(PembPinjaman $pemb): void
    {
        $this->deleteMovementsFor('PINJAMAN_BAYAR', $pemb->id);
    }

    /**
     * Posting Penyetoran Kewajiban BPJS ke Kas/Bank (DEBIT 2133 BPJS Terutang, KREDIT 111x Kas/Bank).
     */
    public function postBpjsRemittance(string $periode, float $nominal, int $accountKasId, string $tanggal, ?string $keterangan = null): int
    {
        $nominal = round($nominal, 2);
        if ($nominal <= 0) {
            throw ValidationException::withMessages(['nominal' => 'Nominal setor BPJS harus lebih besar dari 0.']);
        }

        $hutangBpjsCoa = $this->resolveHutangBpjsCoa();
        if (! $hutangBpjsCoa || (int) $hutangBpjsCoa->id === $accountKasId) {
            throw ValidationException::withMessages(['account_kas_id' => 'Akun BPJS Terutang / Kas Pembayar tidak valid.']);
        }

        $refId = (int) preg_replace('/\D/', '', $periode) ?: (int) now()->format('Ym');
        $refNo = 'BPJS-' . str_replace('-', '', $periode);
        $ket = $keterangan ?: "Penyetoran Iuran BPJS Ketenagakerjaan & Kesehatan Periode {$periode}";

        DB::transaction(function () use ($hutangBpjsCoa, $accountKasId, $tanggal, $refId, $refNo, $nominal, $ket) {
            $this->deleteMovementsFor('BPJS_REMITTANCE', $refId);

            // DEBIT: Kewajiban BPJS Terutang (2133) berkurang
            $this->postMovement([
                'coa_id'         => $hutangBpjsCoa->id,
                'tanggal'        => $tanggal,
                'reference_type' => 'BPJS_REMITTANCE',
                'reference_id'   => $refId,
                'reference_no'   => $refNo,
                'movement_type'  => 'DEBIT',
                'nominal'        => $nominal,
                'remarks'        => $ket,
            ]);

            // KREDIT: Kas/Bank berkurang
            $this->postMovement([
                'coa_id'         => $accountKasId,
                'tanggal'        => $tanggal,
                'reference_type' => 'BPJS_REMITTANCE',
                'reference_id'   => $refId,
                'reference_no'   => $refNo,
                'movement_type'  => 'KREDIT',
                'nominal'        => $nominal,
                'remarks'        => "Transfer {$ket}",
            ]);
        });

        return $refId;
    }

    /*
    |--------------------------------------------------------------------------
    | JURNAL MEMORIAL / PENYESUAIAN (JournalEntry - Double-Entry General Journal)
    |--------------------------------------------------------------------------
    */

    /**
     * Validasi dan hitung total Debit & Kredit dari rincian baris jurnal
     */
    protected function validateAndSummarizeJournalLines(array $lines): array
    {
        if (count($lines) < 2) {
            throw ValidationException::withMessages([
                'lines' => 'Jurnal Memorial minimal harus terdiri dari 2 baris akun (pasangan Debit dan Kredit).',
            ]);
        }

        $totalDebit = 0.0;
        $totalKredit = 0.0;
        $cleanLines = [];

        foreach ($lines as $idx => $line) {
            $coaId = $line['coa_id'] ?? null;
            if (! $coaId) {
                throw ValidationException::withMessages([
                    "lines.{$idx}.coa_id" => 'Akun COA pada setiap baris wajib dipilih.',
                ]);
            }

            $debit = max(0.0, round((float) ($line['debit'] ?? 0), 2));
            $kredit = max(0.0, round((float) ($line['kredit'] ?? 0), 2));

            if ($debit <= 0 && $kredit <= 0) {
                throw ValidationException::withMessages([
                    'lines' => 'Setiap baris jurnal harus memiliki nominal Debit atau Kredit lebih dari 0.',
                ]);
            }

            if ($debit > 0 && $kredit > 0) {
                throw ValidationException::withMessages([
                    'lines' => 'Satu baris jurnal tidak boleh mengisi kolom Debit dan Kredit sekaligus.',
                ]);
            }

            $totalDebit += $debit;
            $totalKredit += $kredit;

            $cleanLines[] = [
                'coa_id'     => (int) $coaId,
                'keterangan' => $line['keterangan'] ?? null,
                'debit'      => $debit,
                'kredit'     => $kredit,
            ];
        }

        $totalDebit = round($totalDebit, 2);
        $totalKredit = round($totalKredit, 2);

        if (abs($totalDebit - $totalKredit) >= 0.01) {
            $selisih = abs($totalDebit - $totalKredit);
            throw ValidationException::withMessages([
                'lines' => sprintf(
                    'Jurnal tidak seimbang (Unbalanced)! Total Debit (Rp %s) harus sama persis dengan Total Kredit (Rp %s). Selisih: Rp %s.',
                    number_format($totalDebit, 0, ',', '.'),
                    number_format($totalKredit, 0, ',', '.'),
                    number_format($selisih, 0, ',', '.')
                ),
            ]);
        }

        return [
            'total_debit'  => $totalDebit,
            'total_kredit' => $totalKredit,
            'lines'        => $cleanLines,
        ];
    }

    public function recordJournalMemorial(array $data): JournalEntry
    {
        return DB::transaction(function () use ($data) {
            $linesInput = $data['lines'] ?? [];
            unset($data['lines']);

            $summary = $this->validateAndSummarizeJournalLines($linesInput);

            if (empty($data['kode_jurnal']) || $data['kode_jurnal'] === 'AUTO') {
                $data['kode_jurnal'] = $this->generateKodeJurnal(
                    isset($data['tanggal']) ? Carbon::parse($data['tanggal']) : null
                );
            }

            if (empty($data['tanggal'])) {
                $data['tanggal'] = now()->toDateString();
            }

            if (empty($data['periode'])) {
                $data['periode'] = Carbon::parse($data['tanggal'])->format('F Y');
            }

            if (empty($data['status'])) {
                $data['status'] = 'POSTED';
            }

            $data['total_debit'] = $summary['total_debit'];
            $data['total_kredit'] = $summary['total_kredit'];
            $data['created_by'] = $data['created_by'] ?? auth()->id();

            /** @var JournalEntry $journal */
            $journal = JournalEntry::create($data);

            foreach ($summary['lines'] as $line) {
                $journal->lines()->create($line);
            }

            $journal->load('lines');
            $this->syncJournalMemorialMovements($journal);

            return $journal;
        });
    }

    public function updateJournalMemorial(JournalEntry $journal, array $data): JournalEntry
    {
        return DB::transaction(function () use ($journal, $data) {
            $journal = JournalEntry::lockForUpdate()->findOrFail($journal->id);

            $linesInput = $data['lines'] ?? null;
            unset($data['lines']);

            if ($linesInput !== null) {
                $summary = $this->validateAndSummarizeJournalLines($linesInput);
                $data['total_debit'] = $summary['total_debit'];
                $data['total_kredit'] = $summary['total_kredit'];

                $journal->update($data);
                $journal->lines()->delete();

                foreach ($summary['lines'] as $line) {
                    $journal->lines()->create($line);
                }
            } else {
                $journal->update($data);
            }

            $journal->load('lines');
            $this->syncJournalMemorialMovements($journal);

            return $journal;
        });
    }

    public function deleteJournalMemorial(JournalEntry $journal): bool
    {
        return DB::transaction(function () use ($journal) {
            $id = $journal->id;
            $journal->lines()->delete();
            $deleted = $journal->delete();
            $this->deleteMovementsFor('JOURNAL_MEMORIAL', $id);
            return (bool) $deleted;
        });
    }

    public function syncJournalMemorialMovements(JournalEntry $journal): void
    {
        $this->deleteMovementsFor('JOURNAL_MEMORIAL', $journal->id);

        if (strtoupper((string) $journal->status) !== 'POSTED') {
            return;
        }

        $journal->loadMissing('lines');
        $tanggal = $journal->tanggal ? Carbon::parse($journal->tanggal)->toDateString() : now()->toDateString();
        $refNo = $journal->kode_jurnal;
        $headerDesc = $journal->keterangan ?: "Jurnal {$journal->jenis_jurnal} {$refNo}";

        foreach ($journal->lines as $line) {
            $debit = (float) $line->debit;
            $kredit = (float) $line->kredit;
            $remarks = $line->keterangan ? "{$headerDesc} - {$line->keterangan}" : $headerDesc;

            if ($debit > 0) {
                $this->postMovement([
                    'coa_id'         => $line->coa_id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'JOURNAL_MEMORIAL',
                    'reference_id'   => $journal->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'DEBIT',
                    'nominal'        => $debit,
                    'remarks'        => $remarks,
                    'created_by'     => $journal->created_by ?? auth()->id(),
                ]);
            } elseif ($kredit > 0) {
                $this->postMovement([
                    'coa_id'         => $line->coa_id,
                    'tanggal'        => $tanggal,
                    'reference_type' => 'JOURNAL_MEMORIAL',
                    'reference_id'   => $journal->id,
                    'reference_no'   => $refNo,
                    'movement_type'  => 'KREDIT',
                    'nominal'        => $kredit,
                    'remarks'        => $remarks,
                    'created_by'     => $journal->created_by ?? auth()->id(),
                ]);
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | MASTER COA GUARDS
    |--------------------------------------------------------------------------
    */

    public function coaDeletionBlocker(MasterCOA $coa): ?string
    {
        if (abs((float) ($coa->saldo_debit ?? 0)) > 0.0001 || abs((float) ($coa->saldo_kredit ?? 0)) > 0.0001) {
            return 'Masih memiliki saldo awal (Debit/Kredit != 0)';
        }

        $kode = trim((string) ($coa->kode_akun ?? ''));
        if ($kode !== '' && MasterCOA::withTrashed()->where('parent_code', $kode)->where('id', '!=', $coa->id)->exists()) {
            return 'Masih menjadi akun induk dari sub-akun COA lain';
        }

        if ($coa->movements()->exists()) {
            return 'Sudah memiliki mutasi buku besar (COA Movement)';
        }

        if (TransKas::where('account_kas_id', $coa->id)->orWhere('account_bank_id', $coa->id)->exists()) {
            return 'Masih terikat transaksi Kas (Masuk/Keluar)';
        }

        if (TransKasBank::where('account_bank_id', $coa->id)->orWhere('account_lawan_id', $coa->id)->exists()) {
            return 'Masih terikat transaksi Bank (Masuk/Keluar)';
        }

        if (OperasionalPay::where('account_kas_id', $coa->id)->orWhere('account_beban_id', $coa->id)->exists()) {
            return 'Masih terikat transaksi Operasional & Komisi';
        }

        if (Gaji::where('account_kas_id', $coa->id)->orWhere('coa_beban_id', $coa->id)->exists()
            || PayrollBorongan::where('account_kas_id', $coa->id)->orWhere('coa_beban_id', $coa->id)->exists()) {
            return 'Masih terikat data Penggajian / Payroll Borongan';
        }

        if (PengPinjaman::where('account_kas_id', $coa->id)->exists() || PembPinjaman::where('account_kas_id', $coa->id)->exists()) {
            return 'Masih terikat data Pinjaman / Cicilan Karyawan';
        }

        if (\App\Support\AppCache::hasTable('journal_entry_lines') && JournalEntryLine::where('coa_id', $coa->id)->exists()) {
            return 'Sudah dipakai pada Jurnal Umum / Memorial';
        }

        if (InvPayment::where('coa_id', $coa->id)->exists()) {
            return 'Masih terikat pembayaran Invoice';
        }

        if (PoBillPayItem::where('coa_debit_id', $coa->id)->orWhere('coa_kredit_id', $coa->id)->exists()) {
            return 'Masih terikat Payment Order PO';
        }

        if (NpbItem::where('coa_id', $coa->id)->exists()
            || NpbFundPosition::where('coa_id', $coa->id)->exists()
            || NpbRequest::where('coa_tujuan_pencairan_id', $coa->id)->exists()
            || NpbSettlementItem::where('coa_beban_id', $coa->id)->orWhere('coa_sumber_id', $coa->id)->exists()) {
            return 'Masih terikat pengajuan / LPJ NPB';
        }

        if (\App\Support\AppCache::hasTable('hr_payroll_settings')) {
            $hrCoaCols = [
                'default_account_kas_id',
                'coa_beban_gaji_umum_id',
                'coa_beban_gaji_produksi_id',
                'coa_beban_gaji_sales_id',
                'coa_beban_gaji_admin_id',
                'coa_beban_bpjs_id',
                'coa_piutang_karyawan_id',
                'coa_hutang_gaji_id',
                'coa_hutang_bpjs_id',
                'coa_hutang_pph21_id',
                'coa_hutang_karyawan_lain_id',
            ];
            $usedInHrSetting = HrPayrollSetting::query()
                ->where(function ($q) use ($hrCoaCols, $coa) {
                    foreach ($hrCoaCols as $idx => $col) {
                        $idx === 0 ? $q->where($col, $coa->id) : $q->orWhere($col, $coa->id);
                    }
                })
                ->exists();
            if ($usedInHrSetting) {
                return 'Terdaftar di Pengaturan Payroll & Shift HRD';
            }
        }

        return null;
    }

    public function canDeleteCoa(MasterCOA $coa): bool
    {
        return $this->coaDeletionBlocker($coa) === null;
    }
}
