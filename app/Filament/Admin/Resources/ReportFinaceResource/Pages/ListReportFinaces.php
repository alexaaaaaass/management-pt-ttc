<?php

namespace App\Filament\Admin\Resources\ReportFinaceResource\Pages;

use App\Filament\Admin\Resources\ReportFinaceResource;
use App\Models\CoaMovement;
use App\Models\MasterCOA;
use Filament\Actions;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class ListReportFinaces extends Page
{
    protected static string $resource = ReportFinaceResource::class;
    protected static ?string $title = 'Trial Balance (Neraca Saldo)';
    protected static string $view = 'filament.admin.pages.trial-balance';

    public bool $onlyActiveAccounts = true;
    public string $selectedGroup = '';
    public string $searchQuery = '';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Rekapitulasi saldo awal, mutasi debit/kredit, dan saldo akhir akun COA';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('masterCoa')
                ->label('Master COA')
                ->icon('heroicon-o-list-bullet')
                ->color('gray')
                ->outlined()
                ->url(url('/admin/master-c-o-as')),

            Actions\Action::make('previewPdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('finance.report.trial-balance.preview', [
                    'group'       => $this->selectedGroup,
                    'only_active' => $this->onlyActiveAccounts ? 1 : 0,
                ]))
                ->openUrlInNewTab(),

            Actions\Action::make('downloadPdf')
                ->label('Simpan PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn () => route('finance.report.trial-balance.download', [
                    'group'       => $this->selectedGroup,
                    'only_active' => $this->onlyActiveAccounts ? 1 : 0,
                ]))
                ->openUrlInNewTab(),
        ];
    }

    public function setOnlyActive(bool $onlyActive): void
    {
        $this->onlyActiveAccounts = $onlyActive;
    }

    public function resetFilters(): void
    {
        $this->selectedGroup = '';
        $this->searchQuery = '';
        $this->onlyActiveAccounts = true;
    }

    public function getTrialBalanceDataProperty(): array
    {
        $movementsByCoa = app(\App\Services\Finance\CoaMonthlyBalanceService::class)->getAllTimeAggregates();

        $coas = MasterCOA::orderBy('kode_akun')->get();
        $rows = [];

        $grandOpenDebit = 0.0;
        $grandOpenKredit = 0.0;
        $grandMutDebit = 0.0;
        $grandMutKredit = 0.0;
        $grandEndDebit = 0.0;
        $grandEndKredit = 0.0;
        $activeCount = 0;

        foreach ($coas as $coa) {
            $code = trim((string) $coa->kode_akun);
            $mov = $movementsByCoa->get($coa->id);

            $openDebit = round((float) ($coa->saldo_debit ?? 0), 2);
            $openKredit = round((float) ($coa->saldo_kredit ?? 0), 2);
            $mutDebit = round((float) ($mov->total_debit ?? 0), 2);
            $mutKredit = round((float) ($mov->total_kredit ?? 0), 2);
            $txCount = (int) ($mov->tx_count ?? 0);

            $hasActivity = ($openDebit > 0 || $openKredit > 0 || $mutDebit > 0 || $mutKredit > 0);
            if ($hasActivity) {
                $activeCount++;
            }

            if ($this->onlyActiveAccounts && ! $hasActivity) {
                continue;
            }

            $isSpecialAsset = $code === '602.101'
                || (
                    strcasecmp((string) $coa->account_type, 'Asset') === 0
                    && strcasecmp((string) $coa->financial_statement, 'Balance Sheet') === 0
                );
            $effectiveGroup = $isSpecialAsset ? '1' : substr($code, 0, 1);

            if ($this->selectedGroup !== '' && $effectiveGroup !== $this->selectedGroup) {
                continue;
            }

            if (trim($this->searchQuery) !== '') {
                $q = mb_strtolower(trim($this->searchQuery));
                $hay = mb_strtolower($code . ' ' . ($coa->nama_akun ?? ''));
                if (! str_contains($hay, $q)) {
                    continue;
                }
            }

            $net = round(($openDebit + $mutDebit) - ($openKredit + $mutKredit), 2);
            $endDebit = $net > 0 ? $net : 0.0;
            $endKredit = $net < 0 ? abs($net) : 0.0;

            $groupMeta = match ($effectiveGroup) {
                '1' => ['label' => '1 · Aset',        'pill' => 'fr-p-blue'],
                '2' => ['label' => '2 · Kewajiban',   'pill' => 'fr-p-rose'],
                '3' => ['label' => '3 · Ekuitas',     'pill' => 'fr-p-violet'],
                '4' => ['label' => '4 · Pendapatan',  'pill' => 'fr-p-emerald'],
                '5' => ['label' => '5 · HPP',         'pill' => 'fr-p-amber'],
                '6' => ['label' => '6 · Operasional', 'pill' => 'fr-p-amber'],
                default => ['label' => 'Lainnya',     'pill' => 'fr-p-gray'],
            };

            $rows[] = [
                'id'           => $coa->id,
                'kode_akun'    => $code,
                'nama_akun'    => $coa->nama_akun,
                'group_label'  => $groupMeta['label'],
                'group_pill'   => $groupMeta['pill'],
                'has_activity' => $hasActivity,
                'tx_count'     => $txCount,
                'open_debit'   => $openDebit,
                'open_kredit'  => $openKredit,
                'mut_debit'    => $mutDebit,
                'mut_kredit'   => $mutKredit,
                'end_debit'    => $endDebit,
                'end_kredit'   => $endKredit,
            ];

            $grandOpenDebit += $openDebit;
            $grandOpenKredit += $openKredit;
            $grandMutDebit += $mutDebit;
            $grandMutKredit += $mutKredit;
            $grandEndDebit += $endDebit;
            $grandEndKredit += $endKredit;
        }

        $selisihAkhir = round(abs($grandEndDebit - $grandEndKredit), 2);

        return [
            'rows'              => $rows,
            'grand_open_debit'  => round($grandOpenDebit, 2),
            'grand_open_kredit' => round($grandOpenKredit, 2),
            'grand_mut_debit'   => round($grandMutDebit, 2),
            'grand_mut_kredit'  => round($grandMutKredit, 2),
            'grand_end_debit'   => round($grandEndDebit, 2),
            'grand_end_kredit'  => round($grandEndKredit, 2),
            'selisih_akhir'     => $selisihAkhir,
            'is_balanced'       => $selisihAkhir < 1.0,
            'total_coa_db'      => $coas->count(),
            'active_coa_count'  => $activeCount,
            'shown_count'       => count($rows),
            'cash_bank_summary' => app(\App\Services\Finance\FinancialReportService::class)->getCashBankBalancesSummary(null),
        ];
    }
}
