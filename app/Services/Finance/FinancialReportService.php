<?php

namespace App\Services\Finance;

use App\Models\CoaMovement;
use App\Models\Invoice;
use App\Models\MasterCOA;
use App\Models\MasterPrinting;
use App\Models\OperasionalPay;
use App\Models\PoBilling;
use App\Models\Printing;
use App\Models\TransKas;
use App\Models\TransKasBank;
use Carbon\Carbon;

class FinancialReportService
{
    /**
     * Hitung posisi sisa saldo setiap rekening Kas & Bank aktif (111x) per tanggal tertentu
     * untuk ditampilkan pada bagian paling atas seluruh laporan PDF.
     */
    public function getCashBankBalancesSummary(?string $asOfDate = null): array
    {
        $end = $asOfDate ? Carbon::parse($asOfDate)->toDateString() : null;

        $coas = MasterCOA::query()
            ->where('kode_akun', 'like', '1%')
            ->where(function ($q) {
                $q->where('kode_akun', 'like', '101.0%')
                    ->orWhere('kode_akun', 'like', '101.1%')
                    ->orWhere('kode_akun', 'like', '111%')
                    ->orWhere('account_class', 'like', '%Bank%')
                    ->orWhere('account_class', 'like', '%Cash%');
            })
            ->where('posting', 'Yes')
            ->where('status', 'aktif')
            ->orderBy('kode_akun')
            ->get();

        $coaIds = $coas->pluck('id')->all();

        $movsByCoa = empty($coaIds)
            ? collect()
            : CoaMovement::query()
                ->whereIn('coa_id', $coaIds)
                ->when($end !== null, fn ($q) => $q->whereDate('tanggal', '<=', $end))
                ->selectRaw('coa_id, COALESCE(SUM(debit),0) as total_debit, COALESCE(SUM(kredit),0) as total_kredit, COUNT(*) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');

        $accounts = [];
        $totalPpnBank = 0.0;
        $totalNonPpnBank = 0.0;
        $totalPettyCash = 0.0;
        $totalAll = 0.0;

        foreach ($coas as $coa) {
            $code = trim((string) $coa->kode_akun);
            $mov = $movsByCoa->get($coa->id);

            $openD = round((float) ($coa->saldo_debit ?? 0), 2);
            $openK = round((float) ($coa->saldo_kredit ?? 0), 2);
            $mutD = round((float) ($mov->total_debit ?? 0), 2);
            $mutK = round((float) ($mov->total_kredit ?? 0), 2);
            $txCount = (int) ($mov->tx_count ?? 0);

            $saldo = round(($openD - $openK) + ($mutD - $mutK), 2);

            if ($txCount === 0 && abs($saldo) < 0.01) {
                continue;
            }

            $namaUpper = mb_strtoupper((string) $coa->nama_akun);
            $isNonPpn = str_contains($namaUpper, 'NON-PPN') || str_contains($namaUpper, 'NON PPN')
                || str_contains($namaUpper, 'NPN')
                || in_array($code, ['101.002', '101.003', '101.004', '1117', '1118', '1119'], true);
            $isPetty = in_array($code, ['101.001', '1116'], true)
                || str_contains($namaUpper, 'PETTY')
                || str_contains($namaUpper, 'KAS KECIL')
                || str_contains(mb_strtoupper((string) $coa->account_class), 'CASH');

            if ($isNonPpn) {
                $kategori = 'Bank NPN';
                $totalNonPpnBank += $saldo;
            } elseif ($isPetty) {
                $kategori = 'Kas Kecil';
                $totalPettyCash += $saldo;
            } else {
                $kategori = 'Bank PPN';
                $totalPpnBank += $saldo;
            }

            $totalAll += $saldo;

            $accounts[] = [
                'coa_id'    => $coa->id,
                'kode_akun' => $code,
                'nama_akun' => $coa->nama_akun,
                'kategori'  => $kategori,
                'tx_count'  => $txCount,
                'total_in'  => round($openD + $mutD, 2),
                'total_out' => round($openK + $mutK, 2),
                'saldo'     => $saldo,
            ];
        }

        return [
            'as_of_date'         => $end ?? now()->toDateString(),
            'accounts'           => $accounts,
            'total_ppn_bank'     => round($totalPpnBank, 2),
            'total_non_ppn_bank' => round($totalNonPpnBank, 2),
            'total_petty_cash'   => round($totalPettyCash, 2),
            'total_all'          => round($totalAll, 2),
        ];
    }

    /**
     * Hitung Laporan Laba Rugi (Income Statement) Multi-Step untuk rentang tanggal
     */
    public function getIncomeStatement(?string $startDate = null, ?string $endDate = null): array
    {
        $start = $startDate ? Carbon::parse($startDate)->toDateString() : now()->startOfMonth()->toDateString();
        $end = $endDate ? Carbon::parse($endDate)->toDateString() : now()->endOfMonth()->toDateString();

        $coas = MasterCOA::orderBy('kode_akun')->get();

        $movementsByCoa = app(CoaMonthlyBalanceService::class)->getAggregatesForDateRange($start, $end);

        $pendapatanUsaha = [];
        $returDiskon = [];
        $hppItems = [];
        $bebanPenjualan = [];
        $bebanAdminUmum = [];
        $bebanTenagaKerja = [];
        $bebanPajakK3Lain = [];
        $pendapatanLain = [];
        $bebanNonOperasional = [];

        foreach ($coas as $coa) {
            if (strtoupper((string) $coa->posting) === 'NO' || ((int) $coa->level > 0 && (int) $coa->level <= 2)) {
                // Tetap proses jika akun header ternyata memiliki mutasi langsung
                $hasDirect = $movementsByCoa->has($coa->id);
                if (! $hasDirect) {
                    continue;
                }
            }

            $code = trim((string) $coa->kode_akun);
            $firstDigit = substr($code, 0, 1);
            if (! in_array($firstDigit, ['4', '5', '6', '7'], true)) {
                continue;
            }

            // Akun neraca (termasuk 602.101 KASBON KARYAWAN yang bertipe Asset) bukan bagian Laba Rugi
            $accountTypeLower = strtolower(trim((string) ($coa->account_type ?? '')));
            if (
                $code === '602.101'
                || strcasecmp((string) $coa->financial_statement, 'Balance Sheet') === 0
                || in_array($accountTypeLower, ['asset', 'liability', 'equity'], true)
            ) {
                continue;
            }

            $mov = $movementsByCoa->get($coa->id);
            $debit = (float) ($mov->total_debit ?? 0);
            $kredit = (float) ($mov->total_kredit ?? 0);

            if ($firstDigit === '4') {
                if (str_starts_with($code, '402.') || str_starts_with($code, '44')) {
                    // Retur & Diskon Penjualan (mengurangi pendapatan)
                    $nilai = $debit - $kredit;
                    if (abs($nilai) > 0.001) {
                        $returDiskon[] = [
                            'kode_akun' => $code,
                            'nama_akun' => $coa->nama_akun,
                            'nominal'   => $nilai,
                        ];
                    }
                } elseif (str_starts_with($code, '403.') || str_starts_with($code, '45')) {
                    // Pendapatan Lain-lain
                    $nilai = $kredit - $debit;
                    if (abs($nilai) > 0.001) {
                        $pendapatanLain[] = [
                            'kode_akun' => $code,
                            'nama_akun' => $coa->nama_akun,
                            'nominal'   => $nilai,
                        ];
                    }
                } else {
                    // Pendapatan Usaha Utama (401.xxx / 41xx..43xx)
                    $nilai = $kredit - $debit;
                    if (abs($nilai) > 0.001) {
                        $pendapatanUsaha[] = [
                            'kode_akun' => $code,
                            'nama_akun' => $coa->nama_akun,
                            'nominal'   => $nilai,
                        ];
                    }
                }
            } elseif ($firstDigit === '5') {
                $nilai = $debit - $kredit;
                if (abs($nilai) > 0.001) {
                    $hppItems[] = [
                        'kode_akun' => $code,
                        'nama_akun' => $coa->nama_akun,
                        'nominal'   => $nilai,
                    ];
                }
            } elseif ($firstDigit === '6') {
                $nilai = $debit - $kredit;
                if (abs($nilai) > 0.001) {
                    $row = [
                        'kode_akun' => $code,
                        'nama_akun' => $coa->nama_akun,
                        'nominal'   => $nilai,
                    ];
                    $acctClassLower = strtolower((string) $coa->account_class);
                    if (str_starts_with($code, '603.2') || str_starts_with($acctClassLower, 'other expense')) {
                        $bebanNonOperasional[] = $row;
                    } elseif (str_starts_with($code, '601.') || str_starts_with($code, '61')) {
                        $bebanPenjualan[] = $row;
                    } elseif (str_starts_with($code, '602.0') || str_starts_with($code, '63')) {
                        $bebanTenagaKerja[] = $row;
                    } elseif (in_array($code, ['602.504', '602.505'], true)) {
                        $bebanPajakK3Lain[] = $row;
                    } elseif (
                        str_starts_with($code, '602.')
                        || str_starts_with($code, '603.0')
                        || str_starts_with($code, '603.1')
                        || str_starts_with($code, '62')
                    ) {
                        $bebanAdminUmum[] = $row;
                    } else {
                        $bebanPajakK3Lain[] = $row;
                    }
                }
            } elseif ($firstDigit === '7') {
                $nilai = $debit - $kredit;
                if (abs($nilai) > 0.001) {
                    $bebanNonOperasional[] = [
                        'kode_akun' => $code,
                        'nama_akun' => $coa->nama_akun,
                        'nominal'   => $nilai,
                    ];
                }
            }
        }

        $totalPendapatanKotor = round(collect($pendapatanUsaha)->sum('nominal'), 2);
        $totalReturDiskon = round(collect($returDiskon)->sum('nominal'), 2);
        $totalPendapatanBersih = round($totalPendapatanKotor - $totalReturDiskon, 2);

        $totalHpp = round(collect($hppItems)->sum('nominal'), 2);
        $labaKotor = round($totalPendapatanBersih - $totalHpp, 2);

        $totalBebanPenjualan = round(collect($bebanPenjualan)->sum('nominal'), 2);
        $totalBebanAdminUmum = round(collect($bebanAdminUmum)->sum('nominal'), 2);
        $totalBebanTenagaKerja = round(collect($bebanTenagaKerja)->sum('nominal'), 2);
        $totalBebanPajakK3Lain = round(collect($bebanPajakK3Lain)->sum('nominal'), 2);

        $totalBebanOperasional = round(
            $totalBebanPenjualan + $totalBebanAdminUmum + $totalBebanTenagaKerja + $totalBebanPajakK3Lain,
            2
        );

        $labaOperasional = round($labaKotor - $totalBebanOperasional, 2);

        $totalPendapatanLain = round(collect($pendapatanLain)->sum('nominal'), 2);
        $totalBebanNonOperasional = round(collect($bebanNonOperasional)->sum('nominal'), 2);
        $netLainLain = round($totalPendapatanLain - $totalBebanNonOperasional, 2);

        $labaBersih = round($labaOperasional + $netLainLain, 2);
        $marginBersih = $totalPendapatanBersih > 0
            ? round(($labaBersih / $totalPendapatanBersih) * 100, 2)
            : 0.0;

        return [
            'start_date'               => $start,
            'end_date'                 => $end,
            'pendapatan_usaha'         => $pendapatanUsaha,
            'retur_diskon'             => $returDiskon,
            'total_pendapatan_kotor'   => $totalPendapatanKotor,
            'total_retur_diskon'       => $totalReturDiskon,
            'total_pendapatan_bersih'  => $totalPendapatanBersih,
            'hpp_items'                => $hppItems,
            'total_hpp'                => $totalHpp,
            'laba_kotor'               => $labaKotor,
            'beban_penjualan'          => $bebanPenjualan,
            'total_beban_penjualan'    => $totalBebanPenjualan,
            'beban_admin_umum'         => $bebanAdminUmum,
            'total_beban_admin_umum'   => $totalBebanAdminUmum,
            'beban_tenaga_kerja'       => $bebanTenagaKerja,
            'total_beban_tenaga_kerja' => $totalBebanTenagaKerja,
            'beban_pajak_k3_lain'      => $bebanPajakK3Lain,
            'total_beban_pajak_k3_lain'=> $totalBebanPajakK3Lain,
            'total_beban_operasional'  => $totalBebanOperasional,
            'laba_operasional'         => $labaOperasional,
            'pendapatan_lain'          => $pendapatanLain,
            'total_pendapatan_lain'    => $totalPendapatanLain,
            'beban_non_operasional'    => $bebanNonOperasional,
            'total_beban_non_op'       => $totalBebanNonOperasional,
            'net_lain_lain'            => $netLainLain,
            'laba_bersih'              => $labaBersih,
            'margin_bersih_persen'     => $marginBersih,
            'cash_bank_summary'        => $this->getCashBankBalancesSummary($end),
        ];
    }

    /**
     * Hitung Laporan Laba Rugi per Unit Mesin Produksi
     */
    public function getMachineProfitabilityReport(?string $startDate = null, ?string $endDate = null): array
    {
        $start = $startDate ? Carbon::parse($startDate)->toDateString() : now()->startOfMonth()->toDateString();
        $end = $endDate ? Carbon::parse($endDate)->toDateString() : now()->endOfMonth()->toDateString();

        $machines = MasterPrinting::orderBy('id')->get();

        $printings = Printing::with([
            'spk.salesOrder.orderConfirmation.items',
            'spk.suratJalans.invoice',
            'mesin',
            'operator',
        ])
            ->whereDate('tanggal_entri', '>=', $start)
            ->whereDate('tanggal_entri', '<=', $end)
            ->get();

        $operasionalPays = OperasionalPay::query()
            ->where('status', 'ACTIVE')
            ->approved()
            ->whereDate('tanggal_transaksi', '>=', $start)
            ->whereDate('tanggal_transaksi', '<=', $end)
            ->get();

        $rows = [];
        $grandPendapatan = 0.0;
        $grandBiayaBahan = 0.0;
        $grandBiayaOperasional = 0.0;
        $grandHasilBaik = 0;
        $grandHasilRusak = 0;
        $grandSpkCount = 0;

        foreach ($machines as $machine) {
            $machinePrintings = $printings->where('mesin_id', $machine->id);

            $spkIds = $machinePrintings->pluck('spk_id')->filter()->unique();
            $jumlahSpk = $spkIds->count();
            $hasilBaik = (int) $machinePrintings->sum('hasil_baik');
            $hasilRusak = (int) $machinePrintings->sum(fn ($p) => (int) ($p->hasil_rusak ?? 0) + (int) ($p->semi_waste ?? 0));

            $nilaiPendapatan = 0.0;
            $biayaBahan = 0.0;

            foreach ($machinePrintings as $p) {
                $qtyGood = (float) ($p->hasil_baik ?? 0);
                $qtyBad = (float) ($p->hasil_rusak ?? 0) + (float) ($p->semi_waste ?? 0);
                $so = $p->spk?->salesOrder;

                $matchedOcItem = null;
                if ($so?->orderConfirmation && $so->orderConfirmation->items->isNotEmpty()) {
                    $ket = (string) ($p->keterangan_spk ?? '');
                    if (preg_match('/#ITEM:(\d+)/', $ket, $m)) {
                        $matchedOcItem = $so->orderConfirmation->items->firstWhere('id', (int) $m[1]);
                    }
                    if (! $matchedOcItem) {
                        $matchedOcItem = $so->orderConfirmation->items->first(function ($it) use ($so, $ket) {
                            if ($ket !== '' && stripos($ket, (string) $it->item_name) !== false && stripos($ket, (string) $it->komponen) !== false) {
                                return true;
                            }
                            return ($so->itemable_id && (int) $it->finish_good_item_id === (int) $so->itemable_id)
                                || ($so->product_name && strcasecmp(trim((string) $it->item_name), trim((string) $so->product_name)) === 0);
                        }) ?? $so->orderConfirmation->items->first();
                    }
                }

                $hargaPcs = (float) ($matchedOcItem?->harga ?? $so?->harga_pcs ?? 0);
                $hppPcs = (float) ($matchedOcItem?->hpp_per_pcs ?? 0);
                if ($hppPcs <= 0 && $hargaPcs > 0) {
                    $hppPcs = round($hargaPcs * 0.85, 4); // Standar HPP 85% sesuai Bismillah MACRO.xlsm
                }

                $nilaiPendapatan += ($qtyGood * $hargaPcs);
                $biayaBahan += ($qtyGood * $hppPcs);
            }

            // Biaya operasional langsung yang mencantumkan nama mesin ini
            $biayaOp = (float) $operasionalPays->filter(function ($op) use ($machine) {
                if (empty($op->mesin)) {
                    return false;
                }
                return stripos($op->mesin, $machine->nama_mesin) !== false
                    || stripos($machine->nama_mesin, $op->mesin) !== false;
            })->sum('nominal');

            $labaKotorMesin = round($nilaiPendapatan - $biayaBahan - $biayaOp, 2);
            $margin = $nilaiPendapatan > 0 ? round(($labaKotorMesin / $nilaiPendapatan) * 100, 1) : 0.0;
            $totalOut = $hasilBaik + $hasilRusak;
            $wastePersen = $totalOut > 0 ? round(($hasilRusak / $totalOut) * 100, 1) : 0.0;

            $rows[] = [
                'mesin_id'          => $machine->id,
                'kode_mesin'        => $machine->kode_mesin ?? ('MSN-' . str_pad((string) $machine->id, 2, '0', STR_PAD_LEFT)),
                'nama_mesin'        => $machine->nama_mesin,
                'jenis_mesin'       => $machine->jenis_mesin ?? '-',
                'proses'            => $machine->proses ?? '-',
                'jumlah_spk'        => $jumlahSpk,
                'hasil_baik'        => $hasilBaik,
                'hasil_rusak'       => $hasilRusak,
                'waste_persen'      => $wastePersen,
                'pendapatan'        => round($nilaiPendapatan, 2),
                'biaya_bahan'       => round($biayaBahan, 2),
                'biaya_operasional' => round($biayaOp, 2),
                'total_biaya'       => round($biayaBahan + $biayaOp, 2),
                'laba_mesin'        => $labaKotorMesin,
                'margin_persen'     => $margin,
            ];

            $grandPendapatan += $nilaiPendapatan;
            $grandBiayaBahan += $biayaBahan;
            $grandBiayaOperasional += $biayaOp;
            $grandHasilBaik += $hasilBaik;
            $grandHasilRusak += $hasilRusak;
            $grandSpkCount += $jumlahSpk;
        }

        $grandTotalBiaya = round($grandBiayaBahan + $grandBiayaOperasional, 2);
        $grandLaba = round($grandPendapatan - $grandTotalBiaya, 2);
        $grandMargin = $grandPendapatan > 0 ? round(($grandLaba / $grandPendapatan) * 100, 1) : 0.0;

        return [
            'start_date'              => $start,
            'end_date'                => $end,
            'machines'                => $rows,
            'grand_spk_count'         => $grandSpkCount,
            'grand_hasil_baik'        => $grandHasilBaik,
            'grand_hasil_rusak'       => $grandHasilRusak,
            'grand_pendapatan'        => round($grandPendapatan, 2),
            'grand_biaya_bahan'       => round($grandBiayaBahan, 2),
            'grand_biaya_operasional' => round($grandBiayaOperasional, 2),
            'grand_total_biaya'       => $grandTotalBiaya,
            'grand_laba'              => $grandLaba,
            'grand_margin_persen'     => $grandMargin,
            'cash_bank_summary'       => $this->getCashBankBalancesSummary($end),
        ];
    }

    /**
     * Hitung Laporan Neraca Keuangan (Balance Sheet) per Tanggal Akhir Periode
     */
    public function getBalanceSheet(?string $asOfDate = null): array
    {
        $end = $asOfDate ? Carbon::parse($asOfDate)->toDateString() : now()->toDateString();

        $coas = MasterCOA::orderBy('kode_akun')->get();

        $movementsByCoa = app(CoaMonthlyBalanceService::class)->getAggregatesUpToDate($end);

        $asetLancar = [];
        $asetTetap = [];
        $asetLainnya = [];

        $kewajibanLancar = [];
        $kewajibanJangkaPanjang = [];
        $ekuitasItems = [];

        $labaBerjalanPendapatan = 0.0;
        $labaBerjalanBeban = 0.0;
        $totalOpeningDebitAll = 0.0;
        $totalOpeningKreditAll = 0.0;

        foreach ($coas as $coa) {
            $code = trim((string) $coa->kode_akun);
            $mov = $movementsByCoa->get($coa->id);

            $openDebit = (float) ($coa->saldo_debit ?? 0);
            $openKredit = (float) ($coa->saldo_kredit ?? 0);
            $mutDebit = (float) ($mov->total_debit ?? 0);
            $mutKredit = (float) ($mov->total_kredit ?? 0);

            $totalOpeningDebitAll += $openDebit;
            $totalOpeningKreditAll += $openKredit;

            $totDebit = $openDebit + $mutDebit;
            $totKredit = $openKredit + $mutKredit;

            $isBalanceSheetAsset = str_starts_with($code, '1')
                || str_starts_with($code, '8')
                || $code === '602.101'
                || (
                    strcasecmp((string) $coa->account_type, 'Asset') === 0
                    && strcasecmp((string) $coa->financial_statement, 'Balance Sheet') === 0
                );

            if ($isBalanceSheetAsset) {
                // Kelompok Aset & Penyesuaian Neraca: saldo bersih normal di sisi Debit
                $saldo = round($totDebit - $totKredit, 2);
                if (abs($saldo) < 0.001) {
                    continue;
                }
                $row = [
                    'kode_akun' => $code,
                    'nama_akun' => $coa->nama_akun,
                    'nominal'   => $saldo,
                ];
                if (str_starts_with($code, '101.') || str_starts_with($code, '11') || $code === '602.101') {
                    $asetLancar[] = $row;
                } elseif (str_starts_with($code, '102.') || str_starts_with($code, '103.3') || str_starts_with($code, '12')) {
                    $asetTetap[] = $row;
                } else {
                    $asetLainnya[] = $row;
                }
            } elseif (str_starts_with($code, '2')) {
                // Kelompok Kewajiban: saldo bersih normal di sisi Kredit
                $saldo = round($totKredit - $totDebit, 2);
                if (abs($saldo) < 0.001) {
                    continue;
                }
                $row = [
                    'kode_akun' => $code,
                    'nama_akun' => $coa->nama_akun,
                    'nominal'   => $saldo,
                ];
                if (str_starts_with($code, '201.') || str_starts_with($code, '21')) {
                    $kewajibanLancar[] = $row;
                } else {
                    $kewajibanJangkaPanjang[] = $row;
                }
            } elseif (str_starts_with($code, '3')) {
                // Kelompok Modal / Ekuitas: saldo bersih normal di sisi Kredit (Prive mengurangi modal)
                $saldo = round($totKredit - $totDebit, 2);
                if (abs($saldo) < 0.001) {
                    continue;
                }
                $ekuitasItems[] = [
                    'kode_akun' => $code,
                    'nama_akun' => $coa->nama_akun,
                    'nominal'   => $saldo,
                ];
            } elseif (str_starts_with($code, '4')) {
                $labaBerjalanPendapatan += ($totKredit - $totDebit);
            } elseif (str_starts_with($code, '5') || str_starts_with($code, '6') || str_starts_with($code, '7')) {
                $labaBerjalanBeban += ($totDebit - $totKredit);
            }
        }

        // Penyeimbang Saldo Awal Otomatis (Akun 301.105 - Selisih Saldo Awal) bila saldo awal master_coas belum seimbang
        $selisihSaldoAwal = round($totalOpeningDebitAll - $totalOpeningKreditAll, 2);
        if (abs($selisihSaldoAwal) >= 0.01) {
            $ekuitasItems[] = [
                'kode_akun' => '301.105',
                'nama_akun' => 'Selisih Saldo Awal (Penyeimbang Saldo Awal COA)',
                'nominal'   => $selisihSaldoAwal,
            ];
        }

        $labaTahunBerjalan = round($labaBerjalanPendapatan - $labaBerjalanBeban, 2);

        if (abs($labaTahunBerjalan) >= 0.01) {
            $ekuitasItems[] = [
                'kode_akun' => '301.104',
                'nama_akun' => 'LABA TAHUN BERJALAN (Laba / Rugi Bersih)',
                'nominal'   => $labaTahunBerjalan,
            ];
        }

        $totalAsetLancar = round(collect($asetLancar)->sum('nominal'), 2);
        $totalAsetTetap = round(collect($asetTetap)->sum('nominal'), 2);
        $totalAsetLainnya = round(collect($asetLainnya)->sum('nominal'), 2);
        $totalAktiva = round($totalAsetLancar + $totalAsetTetap + $totalAsetLainnya, 2);

        $totalKewajibanLancar = round(collect($kewajibanLancar)->sum('nominal'), 2);
        $totalKewajibanJangkaPanjang = round(collect($kewajibanJangkaPanjang)->sum('nominal'), 2);
        $totalKewajiban = round($totalKewajibanLancar + $totalKewajibanJangkaPanjang, 2);

        $totalEkuitas = round(collect($ekuitasItems)->sum('nominal'), 2);
        $totalPasiva = round($totalKewajiban + $totalEkuitas, 2);

        $selisih = round($totalAktiva - $totalPasiva, 2);
        $isBalanced = abs($selisih) < 1.0;

        return [
            'as_of_date'                     => $end,
            'aset_lancar'                    => $asetLancar,
            'total_aset_lancar'              => $totalAsetLancar,
            'aset_tetap'                     => $asetTetap,
            'total_aset_tetap'               => $totalAsetTetap,
            'aset_lainnya'                   => $asetLainnya,
            'total_aset_lainnya'             => $totalAsetLainnya,
            'total_aktiva'                   => $totalAktiva,
            'kewajiban_lancar'               => $kewajibanLancar,
            'total_kewajiban_lancar'         => $totalKewajibanLancar,
            'kewajiban_jangka_panjang'       => $kewajibanJangkaPanjang,
            'total_kewajiban_jangka_panjang' => $totalKewajibanJangkaPanjang,
            'total_kewajiban'                => $totalKewajiban,
            'ekuitas_items'                  => $ekuitasItems,
            'laba_tahun_berjalan'            => $labaTahunBerjalan,
            'laba_periode_berjalan'          => $labaTahunBerjalan,
            'total_ekuitas'                  => $totalEkuitas,
            'total_pasiva'                   => $totalPasiva,
            'selisih'                        => $selisih,
            'is_balanced'                    => $isBalanced,
            'cash_bank_summary'              => $this->getCashBankBalancesSummary($end),
        ];
    }

    /**
     * Batch-load tipe_transaksi aktual (BANK_MASUK / BANK_KELUAR / KAS_MASUK / KAS_KELUAR)
     * agar seluruh laporan menampilkan status transaksi spesifik, bukan generik "Masuk/Keluar".
     */
    public function loadCashBankTypes(\Illuminate\Support\Collection $movements): array
    {
        $bankIds = $movements
            ->where('reference_type', 'TRANS_BANK')
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $kasIds = $movements
            ->where('reference_type', 'TRANS_KAS')
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        return [
            'bank' => empty($bankIds)
                ? []
                : TransKasBank::whereIn('id', $bankIds)->pluck('tipe_transaksi', 'id')->all(),
            'kas'  => empty($kasIds)
                ? []
                : TransKas::whereIn('id', $kasIds)->pluck('tipe_transaksi', 'id')->all(),
        ];
    }

    /**
     * Cek apakah suatu akun COA termasuk kelompok Kas / Bank (Aset Likuid 101.0xx / 101.1xx / 111x).
     */
    public static function isCashOrBankCoa(?MasterCOA $coa): bool
    {
        if (! $coa) {
            return false;
        }

        $kode = trim((string) $coa->kode_akun);
        $class = strtolower(trim((string) ($coa->account_class ?? '')));

        return str_starts_with($kode, '1') && (
            str_starts_with($kode, '101.0')
            || str_starts_with($kode, '101.1')
            || str_starts_with($kode, '111')
            || str_contains($class, 'bank')
            || str_contains($class, 'cash')
        );
    }

    /**
     * Resolve label, filter key, warna badge web, dan kelas PDF untuk setiap CoaMovement.
     */
    public function resolveMovementRefMeta(CoaMovement $m, array $bankTypes = [], array $kasTypes = []): array
    {
        $rt = (string) $m->reference_type;
        $remarksLower = mb_strtolower((string) ($m->remarks ?? ''));
        $isCashOrBank = self::isCashOrBankCoa($m->coa);
        $debit = (float) ($m->debit ?? 0);
        $kredit = (float) ($m->kredit ?? 0);
        $isDebitRow = $debit > 0.0001 && $kredit <= 0.0001;
        $isKreditRow = $kredit > 0.0001 && $debit <= 0.0001;

        if (! $isDebitRow && ! $isKreditRow) {
            $mt = strtoupper(trim((string) ($m->movement_type ?? '')));
            $isDebitRow = $mt === 'DEBIT';
            $isKreditRow = $mt === 'KREDIT';
        }

        if ($rt === 'TRANS_BANK') {
            $tipe = $bankTypes[$m->reference_id] ?? null;
            if (! $tipe) {
                if (str_contains($remarksLower, 'penerimaan') || str_contains($remarksLower, 'bank masuk')) {
                    $tipe = 'BANK_MASUK';
                } elseif (str_contains($remarksLower, 'pengeluaran') || str_contains($remarksLower, 'bank keluar')) {
                    $tipe = 'BANK_KELUAR';
                }
            }

            // Pindah buku antar Kas/Bank: tampilkan arah mutasi aktual dari sudut pandang akun Kas/Bank ini
            if ($isCashOrBank && $tipe === 'BANK_KELUAR' && $isDebitRow) {
                return [
                    'key'       => 'TRANS_TRANSFER_MASUK',
                    'label'     => 'Transfer Masuk',
                    'bg'        => '#dcfce7',
                    'fg'        => '#15803d',
                    'pdf_class' => 'badge-masuk',
                ];
            }

            if ($isCashOrBank && $tipe === 'BANK_MASUK' && $isKreditRow) {
                return [
                    'key'       => 'TRANS_TRANSFER_KELUAR',
                    'label'     => 'Transfer Keluar',
                    'bg'        => '#fee2e2',
                    'fg'        => '#b91c1c',
                    'pdf_class' => 'badge-keluar',
                ];
            }

            if ($tipe === 'BANK_MASUK') {
                return [
                    'key'       => 'TRANS_BANK_MASUK',
                    'label'     => 'Bank Masuk',
                    'bg'        => '#dcfce7',
                    'fg'        => '#15803d',
                    'pdf_class' => 'badge-masuk',
                ];
            }

            if ($tipe === 'BANK_KELUAR') {
                return [
                    'key'       => 'TRANS_BANK_KELUAR',
                    'label'     => 'Bank Keluar',
                    'bg'        => '#fee2e2',
                    'fg'        => '#b91c1c',
                    'pdf_class' => 'badge-keluar',
                ];
            }

            return [
                'key'       => 'TRANS_BANK',
                'label'     => 'Transaksi Bank',
                'bg'        => '#e0e7ff',
                'fg'        => '#3730a3',
                'pdf_class' => 'badge-ref',
            ];
        }

        if ($rt === 'TRANS_KAS') {
            $tipe = $kasTypes[$m->reference_id] ?? null;
            if (! $tipe) {
                if (str_contains($remarksLower, 'penerimaan') || str_contains($remarksLower, 'kas masuk')) {
                    $tipe = 'KAS_MASUK';
                } elseif (str_contains($remarksLower, 'pengeluaran') || str_contains($remarksLower, 'kas keluar')) {
                    $tipe = 'KAS_KELUAR';
                }
            }

            // Pindah buku antara Kas Kecil & Rekening Bank: arahkan label sesuai arus dana akun ini
            if ($isCashOrBank && $tipe === 'KAS_KELUAR' && $isDebitRow) {
                return [
                    'key'       => 'TRANS_TRANSFER_MASUK',
                    'label'     => 'Transfer Masuk',
                    'bg'        => '#dcfce7',
                    'fg'        => '#15803d',
                    'pdf_class' => 'badge-masuk',
                ];
            }

            if ($isCashOrBank && $tipe === 'KAS_MASUK' && $isKreditRow) {
                return [
                    'key'       => 'TRANS_TRANSFER_KELUAR',
                    'label'     => 'Transfer Keluar',
                    'bg'        => '#fee2e2',
                    'fg'        => '#b91c1c',
                    'pdf_class' => 'badge-keluar',
                ];
            }

            if ($tipe === 'KAS_MASUK') {
                return [
                    'key'       => 'TRANS_KAS_MASUK',
                    'label'     => 'Kas Masuk',
                    'bg'        => '#ccfbf1',
                    'fg'        => '#0f766e',
                    'pdf_class' => 'badge-masuk',
                ];
            }

            if ($tipe === 'KAS_KELUAR') {
                return [
                    'key'       => 'TRANS_KAS_KELUAR',
                    'label'     => 'Kas Keluar',
                    'bg'        => '#ffedd5',
                    'fg'        => '#c2410c',
                    'pdf_class' => 'badge-keluar',
                ];
            }

            return [
                'key'       => 'TRANS_KAS',
                'label'     => 'Transaksi Kas',
                'bg'        => '#e0f2fe',
                'fg'        => '#0369a1',
                'pdf_class' => 'badge-ref',
            ];
        }

        return match ($rt) {
            'INVOICE'          => ['key' => 'INVOICE',          'label' => 'Invoice Penjualan',      'bg' => '#dbeafe', 'fg' => '#1e40af', 'pdf_class' => 'badge-ref'],
            'INV_PAYMENT'      => ['key' => 'INV_PAYMENT',      'label' => 'Pembayaran Bon/Invoice', 'bg' => '#dcfce7', 'fg' => '#15803d', 'pdf_class' => 'badge-masuk'],
            'OPERASIONAL_PAY'  => ['key' => 'OPERASIONAL_PAY',  'label' => 'Operasional / Komisi',   'bg' => '#fef3c7', 'fg' => '#b45309', 'pdf_class' => 'badge-keluar'],
            'JOURNAL_MEMORIAL' => ['key' => 'JOURNAL_MEMORIAL', 'label' => 'Jurnal Memorial / HPP',  'bg' => '#f3e8ff', 'fg' => '#6b21a8', 'pdf_class' => 'badge-ref'],
            'PO_BILLING'       => ['key' => 'PO_BILLING',       'label' => 'Tagihan PO',             'bg' => '#fee2e2', 'fg' => '#b91c1c', 'pdf_class' => 'badge-keluar'],
            'PO_BILL_PAY'      => ['key' => 'PO_BILL_PAY',      'label' => 'Pembayaran PO',          'bg' => '#ffedd5', 'fg' => '#c2410c', 'pdf_class' => 'badge-keluar'],
            'NPB_DISBURSEMENT' => ['key' => 'NPB_DISBURSEMENT', 'label' => 'Pencairan NPB',          'bg' => '#fce7f3', 'fg' => '#be185d', 'pdf_class' => 'badge-ref'],
            'NPB_SETTLEMENT'   => ['key' => 'NPB_SETTLEMENT',   'label' => 'Penyelesaian NPB (LPJ)', 'bg' => '#ccfbf1', 'fg' => '#0f766e', 'pdf_class' => 'badge-ref'],
            'PAYROLL'          => ['key' => 'PAYROLL',          'label' => 'Penggajian (Payroll)',   'bg' => '#e0e7ff', 'fg' => '#3730a3', 'pdf_class' => 'badge-keluar'],
            'PAYROLL_BORONGAN' => ['key' => 'PAYROLL_BORONGAN', 'label' => 'Payroll Borongan',       'bg' => '#fef3c7', 'fg' => '#b45309', 'pdf_class' => 'badge-keluar'],
            'PINJAMAN_CAIR'    => ['key' => 'PINJAMAN_CAIR',    'label' => 'Pencairan Kasbon HRD',   'bg' => '#ffedd5', 'fg' => '#c2410c', 'pdf_class' => 'badge-keluar'],
            'PINJAMAN_BAYAR'   => ['key' => 'PINJAMAN_BAYAR',   'label' => 'Pelunasan Kasbon HRD',   'bg' => '#dcfce7', 'fg' => '#15803d', 'pdf_class' => 'badge-masuk'],
            'BPJS_REMITTANCE'  => ['key' => 'BPJS_REMITTANCE',  'label' => 'Setoran BPJS',           'bg' => '#fef3c7', 'fg' => '#b45309', 'pdf_class' => 'badge-keluar'],
            default            => ['key' => $rt ?: 'OTHER',     'label' => $rt ?: '-',               'bg' => '#f1f5f9', 'fg' => '#475569', 'pdf_class' => 'badge-ref'],
        };
    }

    public static function formatRefTypeFilterLabel(?string $refType): ?string
    {
        if ($refType === null || $refType === '') {
            return null;
        }

        return match ($refType) {
            'TRANS_BANK_MASUK'      => 'Bank Masuk',
            'TRANS_BANK_KELUAR'     => 'Bank Keluar',
            'TRANS_BANK'            => 'Semua Transaksi Bank',
            'TRANS_KAS_MASUK'       => 'Kas Masuk',
            'TRANS_KAS_KELUAR'      => 'Kas Keluar',
            'TRANS_KAS'             => 'Semua Transaksi Kas',
            'TRANS_TRANSFER_MASUK'  => 'Transfer Masuk',
            'TRANS_TRANSFER_KELUAR' => 'Transfer Keluar',
            'INVOICE'           => 'Invoice Penjualan',
            'INV_PAYMENT'       => 'Pembayaran Bon/Invoice',
            'OPERASIONAL_PAY'   => 'Operasional / Komisi',
            'JOURNAL_MEMORIAL'  => 'Jurnal Memorial / HPP',
            'PO_BILLING'        => 'Tagihan PO',
            'PO_BILL_PAY'       => 'Pembayaran PO',
            'NPB_DISBURSEMENT'  => 'Pencairan NPB',
            'NPB_SETTLEMENT'    => 'Penyelesaian NPB (LPJ)',
            'PAYROLL'           => 'Penggajian (Payroll)',
            'PAYROLL_BORONGAN'  => 'Payroll Borongan',
            default             => $refType,
        };
    }

    public function matchesRefTypeFilter(CoaMovement $m, ?string $refType, array $bankTypes = [], array $kasTypes = []): bool
    {
        if ($refType === null || $refType === '') {
            return true;
        }

        if ((string) $m->reference_type === (string) $refType) {
            return true;
        }

        $meta = $this->resolveMovementRefMeta($m, $bankTypes, $kasTypes);
        return $meta['key'] === (string) $refType;
    }

    /**
     * Hitung Data Buku Besar & Jurnal Umum (General Ledger) untuk PDF dan Export
     */
    public function getGeneralLedgerReport(
        ?string $startDate = null,
        ?string $endDate = null,
        ?string $coaId = null,
        ?string $refType = null,
        ?string $search = null
    ): array {
        $start = $startDate ?: '2025-01-01';
        $end = $endDate ?: '2026-12-31';

        $allMovementsInPeriod = CoaMovement::with('coa')
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $activeCoaIds = $allMovementsInPeriod->pluck('coa_id')->unique()->values()->all();
        $priorByCoa = empty($activeCoaIds)
            ? collect()
            : CoaMovement::whereIn('coa_id', $activeCoaIds)
                ->whereDate('tanggal', '<', $start)
                ->selectRaw('coa_id, COALESCE(SUM(debit),0) as d, COALESCE(SUM(kredit),0) as k')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');

        $runningByCoa = [];
        $endingRunningByCoa = [];
        foreach ($allMovementsInPeriod->groupBy('coa_id') as $cId => $group) {
            $coa = $group->first()?->coa;
            $code = trim((string) ($coa?->kode_akun ?? ''));
            $normal = strtolower(trim((string) ($coa?->normal_balance ?? '')));
            $isCreditNormal = $normal !== ''
                ? ($normal === 'credit')
                : (str_starts_with($code, '2') || str_starts_with($code, '3') || str_starts_with($code, '4'));

            $openDebit = (float) ($coa?->saldo_debit ?? 0);
            $openKredit = (float) ($coa?->saldo_kredit ?? 0);

            $prior = $priorByCoa->get($cId);

            $running = $isCreditNormal
                ? (($openKredit - $openDebit) + ((float) ($prior->k ?? 0) - (float) ($prior->d ?? 0)))
                : (($openDebit - $openKredit) + ((float) ($prior->d ?? 0) - (float) ($prior->k ?? 0)));

            foreach ($group as $m) {
                $d = (float) $m->debit;
                $k = (float) $m->kredit;
                $running += $isCreditNormal ? ($k - $d) : ($d - $k);
                $runningByCoa[$m->id] = round($running, 2);
            }
            $endingRunningByCoa[$cId] = round($running, 2);
        }

        $cbTypes = $this->loadCashBankTypes($allMovementsInPeriod);
        $bankTypes = $cbTypes['bank'];
        $kasTypes = $cbTypes['kas'];

        $trimmedSearch = trim((string) ($search ?? ''));
        $filtered = $allMovementsInPeriod->filter(function (CoaMovement $m) use ($coaId, $refType, $trimmedSearch, $bankTypes, $kasTypes) {
            if ($coaId !== null && $coaId !== '' && (string) $m->coa_id !== (string) $coaId) {
                return false;
            }
            if (! $this->matchesRefTypeFilter($m, $refType, $bankTypes, $kasTypes)) {
                return false;
            }
            if ($trimmedSearch !== '') {
                $q = mb_strtolower($trimmedSearch);
                $meta = $this->resolveMovementRefMeta($m, $bankTypes, $kasTypes);
                $haystack = mb_strtolower(
                    ($m->reference_no ?? '') . ' ' .
                    ($m->remarks ?? '') . ' ' .
                    ($m->coa?->kode_akun ?? '') . ' ' .
                    ($m->coa?->nama_akun ?? '') . ' ' .
                    $meta['label']
                );
                if (! str_contains($haystack, $q)) {
                    return false;
                }
            }
            return true;
        })->values();

        $rows = [];
        foreach ($filtered as $m) {
            $code = trim((string) ($m->coa?->kode_akun ?? '-'));
            $refMeta = $this->resolveMovementRefMeta($m, $bankTypes, $kasTypes);

            $rows[] = [
                'id'              => $m->id,
                'tanggal'         => Carbon::parse($m->tanggal)->format('d/m/Y'),
                'coa_id'          => $m->coa_id,
                'kode_akun'       => $code,
                'nama_akun'       => $m->coa?->nama_akun ?? '-',
                'ref_type'        => $refMeta['key'],
                'ref_label'       => $refMeta['label'],
                'ref_bg'          => $refMeta['bg'],
                'ref_fg'          => $refMeta['fg'],
                'ref_pdf_class'   => $refMeta['pdf_class'],
                'reference_no'    => $m->reference_no ?: '-',
                'remarks'         => $m->remarks ?: '-',
                'debit'           => round((float) $m->debit, 2),
                'kredit'          => round((float) $m->kredit, 2),
                'running_balance' => $runningByCoa[$m->id] ?? 0.0,
            ];
        }

        $totalDebit = round(collect($rows)->sum('debit'), 2);
        $totalKredit = round(collect($rows)->sum('kredit'), 2);
        $selisih = round(abs($totalDebit - $totalKredit), 2);

        $selectedAccount = null;
        $filteredNet = null;
        $accountEndingBalance = null;
        if ($coaId) {
            $selectedAccount = MasterCOA::find($coaId);
            if ($selectedAccount) {
                $selCode = trim((string) $selectedAccount->kode_akun);
                $selNormal = strtolower(trim((string) ($selectedAccount->normal_balance ?? '')));
                $selCreditNormal = $selNormal !== ''
                    ? ($selNormal === 'credit')
                    : (str_starts_with($selCode, '2') || str_starts_with($selCode, '3') || str_starts_with($selCode, '4'));
                $filteredNet = $selCreditNormal
                    ? round($totalKredit - $totalDebit, 2)
                    : round($totalDebit - $totalKredit, 2);

                if (array_key_exists((int) $coaId, $endingRunningByCoa)) {
                    $accountEndingBalance = $endingRunningByCoa[(int) $coaId];
                } else {
                    $cum = CoaMovement::where('coa_id', (int) $coaId)
                        ->whereDate('tanggal', '<=', $end)
                        ->selectRaw('COALESCE(SUM(debit),0) as d, COALESCE(SUM(kredit),0) as k')
                        ->first();
                    $openD = (float) ($selectedAccount->saldo_debit ?? 0);
                    $openK = (float) ($selectedAccount->saldo_kredit ?? 0);
                    $accountEndingBalance = $selCreditNormal
                        ? round(($openK - $openD) + ((float) ($cum->k ?? 0) - (float) ($cum->d ?? 0)), 2)
                        : round(($openD - $openK) + ((float) ($cum->d ?? 0) - (float) ($cum->k ?? 0)), 2);
                }
            }
        }

        return [
            'start_date'             => $start,
            'end_date'               => $end,
            'rows'                   => $rows,
            'total_debit'            => $totalDebit,
            'total_kredit'           => $totalKredit,
            'selisih'                => $selisih,
            'is_balanced'            => $selisih < 1.0,
            'total_rows'             => count($rows),
            'selected_account'       => $selectedAccount,
            'selected_ref_type'      => $refType,
            'selected_ref_label'     => self::formatRefTypeFilterLabel($refType),
            'search_query'           => $trimmedSearch,
            'filtered_net'           => $filteredNet,
            'account_ending_balance' => $accountEndingBalance,
            'cash_bank_summary'      => $this->getCashBankBalancesSummary($end),
        ];
    }

    /**
     * Hitung Laporan Kartu Hutang, Piutang & Pinjaman PT Indigama (Buku Besar + Monitoring Operasional)
     */
    public function getDebtReceivableReport(?string $asOfDate = null): array
    {
        $end = $asOfDate ? Carbon::parse($asOfDate)->toDateString() : now()->toDateString();

        $targetCoas = MasterCOA::query()
            ->where(function ($q) {
                $q->where('kode_akun', 'like', '2%')
                    ->orWhere('kode_akun', 'like', '101.2%')
                    ->orWhere('kode_akun', '602.101')
                    ->orWhere('kode_akun', 'like', '112%')
                    ->orWhere('kode_akun', 'like', '113%');
            })
            ->orderBy('kode_akun')
            ->get();

        $targetCoaIds = $targetCoas->pluck('id')->all();

        $movements = empty($targetCoaIds)
            ? collect()
            : CoaMovement::with('coa')
                ->whereIn('coa_id', $targetCoaIds)
                ->whereDate('tanggal', '<=', $end)
                ->orderBy('tanggal', 'asc')
                ->orderBy('id', 'asc')
                ->get();

        $movsByCoa = $movements->groupBy('coa_id');
        $cbTypes = $this->loadCashBankTypes($movements);
        $bankTypes = $cbTypes['bank'];
        $kasTypes = $cbTypes['kas'];

        $pinjamanItems = [];
        $pinjamanLedgerRows = [];
        $hutangOpsItems = [];
        $hutangOpsRows = [];
        $piutangItems = [];
        $piutangLedgerRows = [];
        $anomalies = [];

        foreach ($targetCoas as $coa) {
            $code = trim((string) $coa->kode_akun);
            $group = $movsByCoa->get($coa->id, collect());
            $openD = round((float) ($coa->saldo_debit ?? 0), 2);
            $openK = round((float) ($coa->saldo_kredit ?? 0), 2);
            $mutD = round((float) $group->sum('debit'), 2);
            $mutK = round((float) $group->sum('kredit'), 2);

            $hasActivity = $group->isNotEmpty() || abs($openD) >= 0.01 || abs($openK) >= 0.01;
            if (! $hasActivity && ! in_array($code, ['201.105', '2144'], true)) {
                continue;
            }

            if (str_starts_with($code, '2')) {
                $totalKredit = round($openK + $mutK, 2);
                $totalDebit = round($openD + $mutD, 2);
                $sisa = round($totalKredit - $totalDebit, 2);

                $isLoan = $code === '201.105'
                    || str_starts_with($code, '202.')
                    || str_starts_with($code, '214')
                    || str_starts_with($code, '22')
                    || str_contains(strtoupper((string) $coa->nama_akun), 'INDIGAMA')
                    || str_contains(strtolower((string) $coa->account_class), 'related party');

                $running = round($openK - $openD, 2);
                foreach ($group as $m) {
                    $pinjam = round((float) $m->kredit, 2);
                    $bayar = round((float) $m->debit, 2);
                    $running = round($running + $pinjam - $bayar, 2);
                    $refMeta = $this->resolveMovementRefMeta($m, $bankTypes, $kasTypes);
                    $row = [
                        'id'             => $m->id,
                        'tanggal'        => Carbon::parse($m->tanggal)->format('d/m/Y'),
                        'coa_id'         => $coa->id,
                        'kode_akun'      => $code,
                        'nama_akun'      => $coa->nama_akun,
                        'ref_type'       => $refMeta['key'],
                        'ref_label'      => $refMeta['label'],
                        'ref_bg'         => $refMeta['bg'],
                        'ref_fg'         => $refMeta['fg'],
                        'reference_no'   => $m->reference_no ?: '-',
                        'remarks'        => $m->remarks ?: '-',
                        'tambah_hutang'  => $pinjam,
                        'bayar_hutang'   => $bayar,
                        'saldo_berjalan' => $running,
                    ];
                    if ($isLoan) {
                        $pinjamanLedgerRows[] = $row;
                    } else {
                        $hutangOpsRows[] = $row;
                    }
                }

                if ($isLoan) {
                    $pinjamanItems[] = [
                        'coa_id'      => $coa->id,
                        'kode_akun'   => $code,
                        'nama_akun'   => $coa->nama_akun,
                        'tx_count'    => $group->count(),
                        'total_pinjam'=> $totalKredit,
                        'total_bayar' => $totalDebit,
                        'sisa_hutang' => $sisa,
                        'is_indigama' => str_contains(strtoupper((string) $coa->nama_akun), 'INDIGAMA') || in_array($code, ['201.105', '2144'], true),
                    ];
                } else {
                    $kategori = match (true) {
                        str_starts_with($code, '201.1'), str_starts_with($code, '211') => 'Utang Usaha / Supplier',
                        str_starts_with($code, '201.2'), str_starts_with($code, '201.3'), str_starts_with($code, '212') => 'Hutang Pajak',
                        str_starts_with($code, '201.4'), str_starts_with($code, '213') => 'Biaya Terutang / Accrued',
                        str_starts_with($code, '201.5'), str_starts_with($code, '215') => 'Uang Muka Penjualan',
                        default => 'Kewajiban Lainnya',
                    };
                    $isAnomaly = $sisa < -0.01;
                    $hutangOpsItems[] = [
                        'coa_id'      => $coa->id,
                        'kode_akun'   => $code,
                        'nama_akun'   => $coa->nama_akun,
                        'kategori'    => $kategori,
                        'tx_count'    => $group->count(),
                        'total_hutang'=> $totalKredit,
                        'total_bayar' => $totalDebit,
                        'sisa_hutang' => $sisa,
                        'is_anomaly'  => $isAnomaly,
                    ];
                    if ($isAnomaly) {
                        $anomalies[] = [
                            'kode_akun' => $code,
                            'nama_akun' => $coa->nama_akun,
                            'saldo'     => $sisa,
                            'pesan'     => "Akun {$code} ({$coa->nama_akun}) bersaldo minus karena terdapat pencatatan pembayaran hutang tanpa saldo awal/jurnal pengakuan hutang di sisi Kredit sebelumnya.",
                        ];
                    }
                }
            } else {
                // Kelompok Piutang: 112x (Piutang Usaha) & 113x (Piutang Karyawan / Lainnya)
                $totalDebit = round($openD + $mutD, 2);
                $totalKredit = round($openK + $mutK, 2);
                $sisa = round($totalDebit - $totalKredit, 2);

                $running = round($openD - $openK, 2);
                foreach ($group as $m) {
                    $tambah = round((float) $m->debit, 2);
                    $lunas = round((float) $m->kredit, 2);
                    $running = round($running + $tambah - $lunas, 2);
                    $refMeta = $this->resolveMovementRefMeta($m, $bankTypes, $kasTypes);
                    $piutangLedgerRows[] = [
                        'id'             => $m->id,
                        'tanggal'        => Carbon::parse($m->tanggal)->format('d/m/Y'),
                        'coa_id'         => $coa->id,
                        'kode_akun'      => $code,
                        'nama_akun'      => $coa->nama_akun,
                        'ref_type'       => $refMeta['key'],
                        'ref_label'      => $refMeta['label'],
                        'ref_bg'         => $refMeta['bg'],
                        'ref_fg'         => $refMeta['fg'],
                        'reference_no'   => $m->reference_no ?: '-',
                        'remarks'        => $m->remarks ?: '-',
                        'tambah_piutang' => $tambah,
                        'lunas_piutang'  => $lunas,
                        'saldo_berjalan' => $running,
                    ];
                }

                $piutangItems[] = [
                    'coa_id'        => $coa->id,
                    'kode_akun'     => $code,
                    'nama_akun'     => $coa->nama_akun,
                    'kategori'      => (str_starts_with($code, '101.201') || str_starts_with($code, '101.202') || str_starts_with($code, '112'))
                        ? 'Piutang Usaha (Customer)'
                        : 'Piutang Karyawan / Kasbon',
                    'tx_count'      => $group->count(),
                    'total_piutang' => $totalDebit,
                    'total_lunas'   => $totalKredit,
                    'sisa_piutang'  => $sisa,
                ];
            }
        }

        // Monitoring Dokumen Operasional: Invoice Belum Lunas (AR) & PO Billing Belum Lunas (AP)
        $openInvoices = Invoice::with(['customer', 'suratJalan.salesOrder.customer'])
            ->where('sisa_tagihan', '>', 0.01)
            ->orderBy('tanggal_invoice', 'desc')
            ->get()
            ->map(function (Invoice $inv) {
                $cust = $inv->customer?->nama_customer
                    ?? $inv->suratJalan?->salesOrder?->customer?->nama_customer
                    ?? ($inv->kepada ?: '-');
                return [
                    'id'                 => $inv->id,
                    'kode_invoice'       => $inv->kode_invoice,
                    'customer'           => $cust,
                    'tanggal_invoice'    => $inv->tanggal_invoice ? Carbon::parse($inv->tanggal_invoice)->format('d/m/Y') : '-',
                    'tanggal_jatuh_tempo'=> $inv->tanggal_jatuh_tempo ? Carbon::parse($inv->tanggal_jatuh_tempo)->format('d/m/Y') : '-',
                    'grand_total'        => round((float) $inv->grand_total, 2),
                    'total_payment'      => round((float) $inv->total_payment, 2),
                    'sisa_tagihan'       => round((float) $inv->sisa_tagihan, 2),
                    'status'             => $inv->status ?: 'Unpaid',
                ];
            })
            ->values()
            ->all();

        $openPoBillings = PoBilling::with(['supplier', 'purchaseOrder', 'subcountIn', 'coaBeban'])
            ->withSum('payments', 'total_pembayaran')
            ->orderByDesc('tanggal_transaksi')
            ->get()
            ->map(function (PoBilling $bill) {
                $paid = round((float) ($bill->payments_sum_total_pembayaran ?? 0), 2);
                $grand = round((float) $bill->grand_total, 2);
                $sisa = max(0.0, round($grand - $paid, 2));
                $isSubcount = $bill->isSubcount();
                $isVendorJasa = $bill->isVendorJasa();
                $sourceType = $isVendorJasa
                    ? PoBilling::SOURCE_VENDOR_JASA
                    : ($isSubcount ? PoBilling::SOURCE_SUBCOUNT_IN : PoBilling::SOURCE_PO_LPB);
                $refLabel = $isVendorJasa
                    ? 'Jasa: ' . $bill->source_reference
                    : ($isSubcount
                        ? 'Subcount: ' . ($bill->subcountIn?->no_subcount ?? '-')
                        : 'PO: ' . ($bill->purchaseOrder?->no_po ?? '-'));

                return [
                    'id'                 => $bill->id,
                    'source_type'        => $sourceType,
                    'source_label'       => $bill->source_label,
                    'kode_tagihan'       => $bill->kode_tagihan,
                    'supplier'           => $bill->supplier?->nama_supplier ?? '-',
                    'no_po'              => $bill->purchaseOrder?->no_po ?? '-',
                    'ref_label'          => $refLabel,
                    'tanggal_transaksi'  => $bill->tanggal_transaksi ? Carbon::parse($bill->tanggal_transaksi)->format('d/m/Y') : '-',
                    'tanggal_jatuh_tempo'=> $bill->tanggal_jatuh_tempo ? Carbon::parse($bill->tanggal_jatuh_tempo)->format('d/m/Y') : '-',
                    'grand_total'        => $grand,
                    'total_payment'      => $paid,
                    'sisa_tagihan'       => $sisa,
                    'status'             => $sisa <= 0 ? 'Paid' : ($paid > 0 ? 'Partial' : 'Unpaid'),
                ];
            })
            ->filter(fn ($b) => $b['sisa_tagihan'] > 0.01)
            ->values()
            ->all();

        // Monitoring Pinjaman / Kasbon Karyawan Aktif dari HRD
        $openEmployeeLoans = \App\Models\PengPinjaman::with(['karyawan', 'pembayaran'])
            ->where(function ($q) {
                $q->whereNull('status')->orWhere('status', '!=', 'Rejected');
            })
            ->orderByDesc('tanggal_pengajuan')
            ->get()
            ->map(function (\App\Models\PengPinjaman $p) {
                $paid = round((float) $p->pembayaran->sum('nominal_pembayaran'), 2);
                $nilai = round((float) $p->nilai_pinjaman, 2);
                $sisa = max(0.0, round($nilai - $paid, 2));
                return [
                    'id'              => $p->id,
                    'nomor_bukti'     => $p->nomor_bukti,
                    'karyawan'        => $p->karyawan?->nama ?? '-',
                    'tanggal'         => $p->tanggal_pengajuan ? Carbon::parse($p->tanggal_pengajuan)->format('d/m/Y') : '-',
                    'nilai_pinjaman'  => $nilai,
                    'total_terbayar'  => $paid,
                    'sisa_pinjaman'   => $sisa,
                    'cicilan'         => round((float) $p->cicilan_per_bulan, 2),
                    'status'          => $p->status,
                    'is_disbursed'    => (bool) $p->is_disbursed,
                ];
            })
            ->filter(fn ($l) => $l['sisa_pinjaman'] > 0.01)
            ->values()
            ->all();

        $totalPinjaman = round(collect($pinjamanItems)->sum('sisa_hutang'), 2);
        $totalHutangOps = round(collect($hutangOpsItems)->sum('sisa_hutang'), 2);
        $totalKewajibanLedger = round($totalPinjaman + $totalHutangOps, 2);
        $totalPiutangLedger = round(collect($piutangItems)->sum('sisa_piutang'), 2);
        $totalOpenInvoiceAr = round(collect($openInvoices)->sum('sisa_tagihan'), 2);
        $totalOpenPoAp = round(collect($openPoBillings)->sum('sisa_tagihan'), 2);
        $totalOpenEmployeeLoans = round(collect($openEmployeeLoans)->sum('sisa_pinjaman'), 2);

        return [
            'as_of_date'                => $end,
            'pinjaman_items'            => $pinjamanItems,
            'pinjaman_ledger_rows'      => $pinjamanLedgerRows,
            'hutang_ops_items'          => $hutangOpsItems,
            'hutang_ops_rows'           => $hutangOpsRows,
            'piutang_items'             => $piutangItems,
            'piutang_ledger_rows'       => $piutangLedgerRows,
            'anomalies'                 => $anomalies,
            'open_invoices'             => $openInvoices,
            'open_po_billings'          => $openPoBillings,
            'open_employee_loans'       => $openEmployeeLoans,
            'total_pinjaman'            => $totalPinjaman,
            'total_hutang_ops'          => $totalHutangOps,
            'total_kewajiban_ledger'    => $totalKewajibanLedger,
            'total_piutang_ledger'      => $totalPiutangLedger,
            'total_open_invoice_ar'     => $totalOpenInvoiceAr,
            'total_open_po_ap'          => $totalOpenPoAp,
            'total_open_employee_loans' => $totalOpenEmployeeLoans,
            'cash_bank_summary'         => $this->getCashBankBalancesSummary($end),
        ];
    }

    /**
     * Hitung Data Neraca Saldo (Trial Balance) untuk PDF dan Export
     */
    public function getTrialBalanceReport(?string $selectedGroup = null, bool $onlyActive = true): array
    {
        $movementsByCoa = app(CoaMonthlyBalanceService::class)->getAllTimeAggregates();

        $coas = MasterCOA::orderBy('kode_akun')->get();
        $rows = [];

        $grandMutDebit = 0.0;
        $grandMutKredit = 0.0;
        $grandEndDebit = 0.0;
        $grandEndKredit = 0.0;

        foreach ($coas as $coa) {
            $code = trim((string) $coa->kode_akun);
            $mov = $movementsByCoa->get($coa->id);

            $openDebit = round((float) ($coa->saldo_debit ?? 0), 2);
            $openKredit = round((float) ($coa->saldo_kredit ?? 0), 2);
            $mutDebit = round((float) ($mov->total_debit ?? 0), 2);
            $mutKredit = round((float) ($mov->total_kredit ?? 0), 2);
            $txCount = (int) ($mov->tx_count ?? 0);

            $hasActivity = ($openDebit > 0 || $openKredit > 0 || $mutDebit > 0 || $mutKredit > 0);
            if ($onlyActive && ! $hasActivity) {
                continue;
            }

            $isSpecialAsset = $code === '602.101'
                || (
                    strcasecmp((string) $coa->account_type, 'Asset') === 0
                    && strcasecmp((string) $coa->financial_statement, 'Balance Sheet') === 0
                );
            $effectiveGroup = $isSpecialAsset ? '1' : substr($code, 0, 1);

            if ($selectedGroup !== null && $selectedGroup !== '' && $effectiveGroup !== $selectedGroup) {
                continue;
            }

            $net = round(($openDebit + $mutDebit) - ($openKredit + $mutKredit), 2);
            $endDebit = $net > 0 ? $net : 0.0;
            $endKredit = $net < 0 ? abs($net) : 0.0;

            $groupMeta = match ($effectiveGroup) {
                '1' => ['label' => '1 - Aset / Aktiva',      'stmt' => 'NERACA'],
                '2' => ['label' => '2 - Kewajiban / Utang',  'stmt' => 'NERACA'],
                '3' => ['label' => '3 - Ekuitas / Modal',    'stmt' => 'NERACA'],
                '4' => ['label' => '4 - Pendapatan Usaha',   'stmt' => 'LABA RUGI'],
                '5' => ['label' => '5 - Harga Pokok (HPP)',  'stmt' => 'LABA RUGI'],
                '6' => ['label' => '6 - Beban Operasional',  'stmt' => 'LABA RUGI'],
                default => ['label' => 'Lainnya',            'stmt' => 'LAINNYA'],
            };

            $rows[] = [
                'id'          => $coa->id,
                'kode_akun'   => $code,
                'nama_akun'   => $coa->nama_akun,
                'group_label' => $groupMeta['label'],
                'stmt'        => $groupMeta['stmt'],
                'tx_count'    => $txCount,
                'open_debit'  => $openDebit,
                'open_kredit' => $openKredit,
                'mut_debit'   => $mutDebit,
                'mut_kredit'  => $mutKredit,
                'end_debit'   => $endDebit,
                'end_kredit'  => $endKredit,
            ];

            $grandMutDebit += $mutDebit;
            $grandMutKredit += $mutKredit;
            $grandEndDebit += $endDebit;
            $grandEndKredit += $endKredit;
        }

        $isBalanced = round(abs($grandEndDebit - $grandEndKredit), 2) < 1.0;

        return [
            'rows'              => $rows,
            'grand_mut_debit'   => round($grandMutDebit, 2),
            'grand_mut_kredit'  => round($grandMutKredit, 2),
            'grand_end_debit'   => round($grandEndDebit, 2),
            'grand_end_kredit'  => round($grandEndKredit, 2),
            'is_balanced'       => $isBalanced,
            'total_rows'        => count($rows),
            'selected_group'    => $selectedGroup,
            'as_of_date'        => now()->format('d/m/Y'),
            'cash_bank_summary' => $this->getCashBankBalancesSummary(null),
        ];
    }
}


