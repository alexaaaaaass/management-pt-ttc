<?php

namespace App\Filament\Admin\Pages;

use App\Services\Finance\FinancialReportService;
use App\Support\Filament\ShieldProtectedPage;
use Filament\Actions;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class LaporanNeraca extends Page
{
    use ShieldProtectedPage;
    protected static ?string $navigationIcon = 'heroicon-o-scale';
    protected static ?string $navigationGroup = 'Report';
    protected static ?string $navigationLabel = 'Neraca';
    protected static ?string $title = 'Laporan Neraca';
    protected static ?int $navigationSort = 3;
    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.admin.pages.laporan-neraca';

    public string $asOfDate = '';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Posisi keuangan perusahaan (Aktiva, Kewajiban, dan Ekuitas) per tanggal cut-off';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('previewPdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('finance.report.neraca.preview', ['as_of_date' => $this->asOfDate]))
                ->openUrlInNewTab(),

            Actions\Action::make('downloadPdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn () => route('finance.report.neraca.download', ['as_of_date' => $this->asOfDate]))
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        $this->asOfDate = request()->query('as_of_date', now()->toDateString());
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
        return app(FinancialReportService::class)->getBalanceSheet($this->asOfDate);
    }
}
