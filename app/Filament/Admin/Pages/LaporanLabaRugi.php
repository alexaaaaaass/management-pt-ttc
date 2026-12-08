<?php

namespace App\Filament\Admin\Pages;

use App\Services\Finance\FinancialReportService;
use App\Support\Filament\ShieldProtectedPage;
use Filament\Actions;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class LaporanLabaRugi extends Page
{
    use ShieldProtectedPage;
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar-square';
    protected static ?string $navigationGroup = 'Report';
    protected static ?string $navigationLabel = 'Report Finance';
    protected static ?string $title = 'Laba Rugi (Global)';
    protected static ?int $navigationSort = 1;

    protected static string $view = 'filament.admin.pages.laporan-laba-rugi';

    public string $startDate = '';
    public string $endDate = '';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Laporan laba rugi multi-step (Pendapatan, HPP, Beban Operasional, hingga Laba/Rugi Bersih)';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('previewPdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('finance.report.laba-rugi.preview', [
                    'start_date' => $this->startDate,
                    'end_date'   => $this->endDate,
                ]))
                ->openUrlInNewTab(),

            Actions\Action::make('downloadPdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn () => route('finance.report.laba-rugi.download', [
                    'start_date' => $this->startDate,
                    'end_date'   => $this->endDate,
                ]))
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        $this->startDate = request()->query('start_date', now()->startOfYear()->toDateString());
        $this->endDate = request()->query('end_date', now()->endOfMonth()->toDateString());
    }

    public function setPreset(string $preset): void
    {
        match ($preset) {
            'this_month' => [
                $this->startDate = now()->startOfMonth()->toDateString(),
                $this->endDate = now()->endOfMonth()->toDateString(),
            ],
            'last_month' => [
                $this->startDate = now()->subMonth()->startOfMonth()->toDateString(),
                $this->endDate = now()->subMonth()->endOfMonth()->toDateString(),
            ],
            'this_quarter' => [
                $this->startDate = now()->firstOfQuarter()->toDateString(),
                $this->endDate = now()->lastOfQuarter()->toDateString(),
            ],
            'this_year' => [
                $this->startDate = now()->startOfYear()->toDateString(),
                $this->endDate = now()->endOfYear()->toDateString(),
            ],
            default => null,
        };
    }

    public function getReportDataProperty(): array
    {
        return app(FinancialReportService::class)->getIncomeStatement($this->startDate, $this->endDate);
    }
}
