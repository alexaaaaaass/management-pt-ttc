<?php

namespace App\Filament\Admin\Pages;

use App\Services\Finance\FinancialReportService;
use App\Support\Filament\ShieldProtectedPage;
use Filament\Actions;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class LaporanHutangPiutang extends Page
{
    use ShieldProtectedPage;
    protected static ?string $navigationIcon = 'heroicon-o-credit-card';
    protected static ?string $navigationGroup = 'Report';
    protected static ?string $navigationLabel = 'Hutang & Piutang';
    protected static ?string $title = 'Kartu Hutang, Piutang & Pinjaman';
    protected static ?int $navigationSort = 4;
    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.admin.pages.laporan-hutang-piutang';

    public string $asOfDate = '';
    public string $activeTab = 'hutang_ops';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Monitoring kewajiban usaha, piutang buku besar, pinjaman pihak berelasi, dan tagihan AR/AP';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('previewPdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('finance.report.hutang-piutang.preview', ['as_of_date' => $this->asOfDate]))
                ->openUrlInNewTab(),

            Actions\Action::make('downloadPdf')
                ->label('Simpan PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('finance.report.hutang-piutang.download', ['as_of_date' => $this->asOfDate]))
                ->openUrlInNewTab(),

            Actions\Action::make('catatPinjaman')
                ->label('Pinjaman Non-Kas')
                ->icon('heroicon-o-plus')
                ->color('gray')
                ->outlined()
                ->url(url('/admin/jurnal-memorials/create')),

            Actions\Action::make('bayarCicilan')
                ->label('Bayar Cicilan Bank')
                ->icon('heroicon-o-banknotes')
                ->color('primary')
                ->url(url('/admin/trans-kas-banks/create')),
        ];
    }

    public function mount(): void
    {
        $this->asOfDate = (string) request()->query('as_of_date', now()->toDateString());
        $requestedTab = (string) request()->query('tab', '');
        if (in_array($requestedTab, ['hutang_ops', 'monitoring', 'piutang', 'pinjaman'], true)) {
            $this->activeTab = $requestedTab;
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['hutang_ops', 'monitoring', 'piutang', 'pinjaman'], true)) {
            $this->activeTab = $tab;
        }
    }

    public function setPresetDate(string $preset): void
    {
        $this->asOfDate = match ($preset) {
            'today'        => now()->toDateString(),
            'end_of_month' => now()->endOfMonth()->toDateString(),
            'last_month'   => now()->subMonth()->endOfMonth()->toDateString(),
            'end_of_year'  => now()->endOfYear()->toDateString(),
            default        => $this->asOfDate,
        };
    }

    public function getReportDataProperty(): array
    {
        return app(FinancialReportService::class)->getDebtReceivableReport($this->asOfDate);
    }
}
