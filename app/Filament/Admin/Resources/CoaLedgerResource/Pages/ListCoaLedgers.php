<?php

namespace App\Filament\Admin\Resources\CoaLedgerResource\Pages;

use App\Filament\Admin\Resources\CoaLedgerResource;
use App\Models\CoaMovement;
use App\Models\MasterCOA;
use App\Services\Finance\FinancialReportService;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class ListCoaLedgers extends Page
{
    protected static string $resource = CoaLedgerResource::class;
    protected static ?string $title = 'General Ledger';
    protected static string $view = 'filament.admin.pages.general-ledger';

    public string $startDate = '';
    public string $endDate = '';
    public string $selectedCoaId = '';
    public string $selectedRefType = '';
    public string $searchQuery = '';
    public string $activeView = 'summary';
    public string $activeFilterPanel = '';
    public bool $showSummaryCards = false;
    public bool $periodModified = false;

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Ringkasan saldo buku besar per akun COA dan rincian mutasi jurnal umum kronologis';
    }

    protected function getHeaderActions(): array
    {
        $pdfParams = fn (): array => [
            'start_date' => $this->startDate,
            'end_date'   => $this->endDate,
            'coa_id'     => $this->selectedCoaId,
            'ref_type'   => $this->selectedRefType,
            'search'     => $this->searchQuery,
        ];

        return [
            Actions\Action::make('previewPdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('finance.report.general-ledger.preview', $pdfParams()))
                ->openUrlInNewTab(),

            Actions\Action::make('downloadPdf')
                ->label('Simpan PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('finance.report.general-ledger.download', $pdfParams()))
                ->openUrlInNewTab(),

            Actions\Action::make('createMemorial')
                ->label('Input Jurnal Memorial')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->url(url('/admin/jurnal-memorials/create')),
        ];
    }

    public function mount(): void
    {
        $minDate = CoaMovement::min('tanggal');
        $maxDate = CoaMovement::max('tanggal');

        $this->startDate = $minDate
            ? Carbon::parse($minDate)->startOfYear()->toDateString()
            : now()->startOfYear()->toDateString();

        $this->endDate = $maxDate
            ? Carbon::parse($maxDate)->endOfMonth()->toDateString()
            : now()->endOfMonth()->toDateString();

        $this->selectedCoaId = (string) request()->query('coa_id', '');
        $this->selectedRefType = (string) request()->query('ref_type', '');

        $hasInitialFilter = $this->selectedCoaId !== '' || $this->selectedRefType !== '';
        $this->activeView = $hasInitialFilter ? 'mutations' : 'summary';
        $this->showSummaryCards = $hasInitialFilter;
    }

    public function setActiveView(string $view): void
    {
        $this->activeView = in_array($view, ['summary', 'mutations'], true) ? $view : 'summary';
    }

    public function toggleFilterPanel(string $panel): void
    {
        $allowed = ['periode', 'coa', 'sumber', 'search'];
        if (! in_array($panel, $allowed, true)) {
            $this->activeFilterPanel = '';

            return;
        }

        $this->activeFilterPanel = $this->activeFilterPanel === $panel ? '' : $panel;
    }

    public function toggleSummaryCards(): void
    {
        $this->showSummaryCards = ! $this->showSummaryCards;
    }

    public function updatedStartDate(): void
    {
        $this->periodModified = true;
        $this->showSummaryCards = true;
    }

    public function updatedEndDate(): void
    {
        $this->periodModified = true;
        $this->showSummaryCards = true;
    }

    public function updatedSelectedCoaId(string $value): void
    {
        if ($value !== '') {
            $this->activeView = 'mutations';
            $this->showSummaryCards = true;
        }
    }

    public function updatedSelectedRefType(string $value): void
    {
        if ($value !== '') {
            $this->activeView = 'mutations';
            $this->showSummaryCards = true;
        }
    }

    public function updatedSearchQuery(string $value): void
    {
        if (trim($value) !== '') {
            $this->activeView = 'mutations';
            $this->showSummaryCards = true;
        }
    }

    public function setPreset(string $preset): void
    {
        $now = now();
        if ($preset === 'this_month') {
            $this->startDate = $now->copy()->startOfMonth()->toDateString();
            $this->endDate = $now->copy()->endOfMonth()->toDateString();
        } elseif ($preset === 'last_month') {
            $last = $now->copy()->subMonth();
            $this->startDate = $last->copy()->startOfMonth()->toDateString();
            $this->endDate = $last->copy()->endOfMonth()->toDateString();
        } elseif ($preset === 'this_year') {
            $this->startDate = '2026-01-01';
            $this->endDate = '2026-12-31';
        }

        $this->periodModified = true;
        $this->showSummaryCards = true;
    }

    public function filterByAccount(int|string $coaId): void
    {
        $this->selectedCoaId = (string) $coaId;
        $this->activeView = 'mutations';
        $this->showSummaryCards = true;
        $this->activeFilterPanel = '';
    }

    public function clearAccountFilter(): void
    {
        $this->selectedCoaId = '';
        $this->activeView = 'summary';

        if (! $this->periodModified && $this->selectedRefType === '' && trim($this->searchQuery) === '') {
            $this->showSummaryCards = false;
        }
    }

    public function resetFilters(): void
    {
        $this->selectedCoaId = '';
        $this->selectedRefType = '';
        $this->searchQuery = '';
        $this->activeFilterPanel = '';
        $this->periodModified = false;
        $this->showSummaryCards = false;
        $this->activeView = 'summary';

        $minDate = CoaMovement::min('tanggal');
        $maxDate = CoaMovement::max('tanggal');

        $this->startDate = $minDate
            ? Carbon::parse($minDate)->startOfYear()->toDateString()
            : now()->startOfYear()->toDateString();

        $this->endDate = $maxDate
            ? Carbon::parse($maxDate)->endOfMonth()->toDateString()
            : now()->endOfMonth()->toDateString();
    }

    public function getLedgerDataProperty(): array
    {
        $start = $this->startDate ?: '2026-01-01';
        $end = $this->endDate ?: '2026-12-31';
        $reportService = app(FinancialReportService::class);
        $isInvalidDateRange = $start > $end;

        if ($isInvalidDateRange) {
            $coaOptions = MasterCOA::orderBy('kode_akun')
                ->get()
                ->mapWithKeys(fn ($c) => [$c->id => trim($c->kode_akun) . ' - ' . $c->nama_akun])
                ->toArray();

            return [
                'rows'                  => [],
                'account_summaries'     => [],
                'coa_options'           => $coaOptions,
                'total_debit'           => 0.0,
                'total_kredit'          => 0.0,
                'selisih'               => 0.0,
                'is_balanced'           => true,
                'is_invalid_date_range' => true,
                'debit_count'           => 0,
                'kredit_count'          => 0,
                'total_rows'            => 0,
                'active_coa_count'      => 0,
                'account_filter_meta'   => null,
                'cash_bank_summary'     => $reportService->getCashBankBalancesSummary(now()->toDateString()),
            ];
        }

        $allMovementsInPeriod = CoaMovement::with('coa')
            ->whereDate('tanggal', '>=', $start)
            ->whereDate('tanggal', '<=', $end)
            ->orderBy('tanggal', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // Ambil total mutasi sebelum periode dalam 1 query (hindari N+1 query per akun)
        $activeCoaIds = $allMovementsInPeriod->pluck('coa_id')->unique()->values()->all();
        $priorByCoa = empty($activeCoaIds)
            ? collect()
            : CoaMovement::whereIn('coa_id', $activeCoaIds)
                ->whereDate('tanggal', '<', $start)
                ->selectRaw('coa_id, COALESCE(SUM(debit),0) as d, COALESCE(SUM(kredit),0) as k')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');

        // Hitung saldo berjalan per akun secara akurat
        $runningByCoa = [];
        $endingRunningByCoa = [];
        $priorBalanceByCoa = [];
        foreach ($allMovementsInPeriod->groupBy('coa_id') as $coaId => $group) {
            $coa = $group->first()?->coa;
            $code = trim((string) ($coa?->kode_akun ?? ''));
            $isCreditNormal = str_starts_with($code, '2') || str_starts_with($code, '3') || str_starts_with($code, '4');

            $openDebit = (float) ($coa?->saldo_debit ?? 0);
            $openKredit = (float) ($coa?->saldo_kredit ?? 0);

            $prior = $priorByCoa->get($coaId);

            $running = $isCreditNormal
                ? (($openKredit - $openDebit) + ((float) ($prior->k ?? 0) - (float) ($prior->d ?? 0)))
                : (($openDebit - $openKredit) + ((float) ($prior->d ?? 0) - (float) ($prior->k ?? 0)));
            $priorBalanceByCoa[$coaId] = round($running, 2);

            foreach ($group as $m) {
                $d = (float) $m->debit;
                $k = (float) $m->kredit;
                $running += $isCreditNormal ? ($k - $d) : ($d - $k);
                $runningByCoa[$m->id] = round($running, 2);
            }
            $endingRunningByCoa[$coaId] = round($running, 2);
        }

        // Ringkasan per Akun yang aktif pada periode ini
        $accountSummaries = [];
        foreach ($allMovementsInPeriod->groupBy('coa_id') as $coaId => $group) {
            $coa = $group->first()?->coa;
            if (! $coa) {
                continue;
            }
            $code = trim((string) $coa->kode_akun);
            $isCreditNormal = str_starts_with($code, '2') || str_starts_with($code, '3') || str_starts_with($code, '4');
            $sumD = round((float) $group->sum('debit'), 2);
            $sumK = round((float) $group->sum('kredit'), 2);
            $ending = $endingRunningByCoa[$coaId]
                ?? ($isCreditNormal ? round($sumK - $sumD, 2) : round($sumD - $sumK, 2));

            $accountSummaries[] = [
                'coa_id'     => $coa->id,
                'kode_akun'  => $code,
                'nama_akun'  => $coa->nama_akun,
                'posisi'     => $isCreditNormal ? 'KREDIT' : 'DEBIT',
                'count'      => $group->count(),
                'debit'      => $sumD,
                'kredit'     => $sumK,
                'saldo_akhir'=> $ending,
            ];
        }
        usort($accountSummaries, fn ($a, $b) => strcmp($a['kode_akun'], $b['kode_akun']));

        // Preload tipe transaksi aktual Bank/Kas (BANK_MASUK / BANK_KELUAR / KAS_MASUK / KAS_KELUAR)
        $cbTypes = $reportService->loadCashBankTypes($allMovementsInPeriod);
        $bankTypes = $cbTypes['bank'];
        $kasTypes = $cbTypes['kas'];

        // Filter baris sesuai pilihan user
        $filtered = $allMovementsInPeriod->filter(function (CoaMovement $m) use ($reportService, $bankTypes, $kasTypes) {
            if ($this->selectedCoaId !== '' && (int) $m->coa_id !== (int) $this->selectedCoaId) {
                return false;
            }
            if (! $reportService->matchesRefTypeFilter($m, $this->selectedRefType, $bankTypes, $kasTypes)) {
                return false;
            }
            if (trim($this->searchQuery) !== '') {
                $q = mb_strtolower(trim($this->searchQuery));
                $meta = $reportService->resolveMovementRefMeta($m, $bankTypes, $kasTypes);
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
            $refMeta = $reportService->resolveMovementRefMeta($m, $bankTypes, $kasTypes);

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

        $accountFilterMeta = null;
        if ($this->selectedCoaId !== '') {
            $selCoaId = (int) $this->selectedCoaId;
            $selCoaMovs = $allMovementsInPeriod->where('coa_id', $selCoaId)->values();
            $selCoa = $selCoaMovs->first()?->coa ?? MasterCOA::find($selCoaId);

            if ($selCoa) {
                $selCode = trim((string) $selCoa->kode_akun);
                $selCreditNormal = str_starts_with($selCode, '2') || str_starts_with($selCode, '3') || str_starts_with($selCode, '4');
                $filteredNet = $selCreditNormal
                    ? round($totalKredit - $totalDebit, 2)
                    : round($totalDebit - $totalKredit, 2);
                $accountEnding = $endingRunningByCoa[$selCoaId] ?? $filteredNet;
                $priorBal = $priorBalanceByCoa[$selCoaId] ?? 0.0;

                $shownIds = $filtered->pluck('id')->flip();
                $hiddenMovs = $selCoaMovs->filter(fn (CoaMovement $m) => ! $shownIds->has($m->id));
                $hiddenD = (float) $hiddenMovs->sum('debit');
                $hiddenK = (float) $hiddenMovs->sum('kredit');
                $hiddenNet = $selCreditNormal ? round($hiddenK - $hiddenD, 2) : round($hiddenD - $hiddenK, 2);

                $hiddenRefCounts = [];
                foreach ($hiddenMovs as $hm) {
                    $lbl = $reportService->resolveMovementRefMeta($hm, $bankTypes, $kasTypes)['label'];
                    $hiddenRefCounts[$lbl] = ($hiddenRefCounts[$lbl] ?? 0) + 1;
                }
                $hiddenRefParts = [];
                foreach ($hiddenRefCounts as $lbl => $cnt) {
                    $hiddenRefParts[] = $lbl . ' (' . $cnt . 'x)';
                }

                $accountFilterMeta = [
                    'kode_akun'              => $selCode,
                    'nama_akun'              => $selCoa->nama_akun,
                    'posisi'                 => $selCreditNormal ? 'KREDIT' : 'DEBIT',
                    'is_cash_bank'           => FinancialReportService::isCashOrBankCoa($selCoa),
                    'total_account_rows'     => $selCoaMovs->count(),
                    'shown_rows'             => count($rows),
                    'hidden_other_ref_count' => $hiddenMovs->count(),
                    'hidden_other_ref_net'   => $hiddenNet,
                    'hidden_ref_summary'     => implode(', ', $hiddenRefParts),
                    'prior_balance'          => $priorBal,
                    'filtered_net'           => $filteredNet,
                    'account_ending_balance' => $accountEnding,
                ];
            }
        }

        $coaOptions = MasterCOA::whereIn('id', $allMovementsInPeriod->pluck('coa_id')->unique())
            ->orderBy('kode_akun')
            ->get()
            ->mapWithKeys(fn ($c) => [$c->id => trim($c->kode_akun) . ' - ' . $c->nama_akun])
            ->toArray();

        return [
            'rows'                => $rows,
            'account_summaries'   => $accountSummaries,
            'coa_options'         => $coaOptions,
            'total_debit'         => $totalDebit,
            'total_kredit'        => $totalKredit,
            'selisih'               => $selisih,
            'is_balanced'           => $selisih < 1.0,
            'is_invalid_date_range' => false,
            'debit_count'           => collect($rows)->where('debit', '>', 0)->count(),
            'kredit_count'        => collect($rows)->where('kredit', '>', 0)->count(),
            'total_rows'          => count($rows),
            'active_coa_count'    => count($accountSummaries),
            'account_filter_meta' => $accountFilterMeta,
            'cash_bank_summary'   => $reportService->getCashBankBalancesSummary($end),
        ];
    }
}
