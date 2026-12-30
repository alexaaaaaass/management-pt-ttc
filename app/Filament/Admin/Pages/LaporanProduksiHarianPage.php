<?php

namespace App\Filament\Admin\Pages;

use App\Models\MasterSpk;
use App\Services\Production\DailyProductionReportService;
use Filament\Actions;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class LaporanProduksiHarianPage extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationGroup = 'Report';
    protected static ?string $navigationLabel = 'Laporan Produksi Harian';
    protected static ?string $title = 'Laporan Produksi Harian';
    protected static ?int $navigationSort = 3;
    protected static ?string $slug = 'laporan-produksi-harian';

    protected static string $view = 'filament.admin.pages.laporan-produksi-harian';

    public string $startDate = '';
    public string $endDate = '';
    public string $station = '';
    public string $shift = '';
    public string $spkId = '';
    public string $activeTab = 'log';

    public static function canAccess(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->hasAnyRole(['super_admin', 'ppic', 'printing', 'die_making', 'finishing'])) {
            return true;
        }

        return $user->can('page_LaporanProduksiHarianPage');
    }

    public static function shouldRegisterNavigation(array $parameters = []): bool
    {
        return static::canAccess();
    }

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Rekap real-time hasil produksi parsial & selesai lintas divisi (Printing, Die Making, Finishing) untuk Manager Produksi dan Operasional';
    }

    public function mount(): void
    {
        $this->startDate = (string) request()->query('start_date', now()->toDateString());
        $this->endDate = (string) request()->query('end_date', now()->toDateString());
        $this->station = (string) request()->query('station', '');
        $this->shift = (string) request()->query('shift', '');
        $this->spkId = (string) request()->query('spk_id', '');
    }

    protected function getHeaderActions(): array
    {
        $params = fn (): array => array_filter([
            'start_date' => $this->startDate,
            'end_date'   => $this->endDate,
            'station'    => $this->station ?: null,
            'shift'      => $this->shift ?: null,
            'spk_id'     => $this->spkId ?: null,
        ]);

        return [
            Actions\Action::make('previewPdf')
                ->label('Preview PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->outlined()
                ->url(fn () => route('production.report.daily.preview', $params()))
                ->openUrlInNewTab(),

            Actions\Action::make('downloadPdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('primary')
                ->url(fn () => route('production.report.daily.download', $params()))
                ->openUrlInNewTab(),
        ];
    }

    public function setPreset(string $preset): void
    {
        match ($preset) {
            'today' => [
                $this->startDate = now()->toDateString(),
                $this->endDate = now()->toDateString(),
            ],
            'yesterday' => [
                $this->startDate = now()->subDay()->toDateString(),
                $this->endDate = now()->subDay()->toDateString(),
            ],
            'last_7_days' => [
                $this->startDate = now()->subDays(6)->toDateString(),
                $this->endDate = now()->toDateString(),
            ],
            'this_month' => [
                $this->startDate = now()->startOfMonth()->toDateString(),
                $this->endDate = now()->toDateString(),
            ],
            default => null,
        };
    }

    public function resetFilters(): void
    {
        $this->startDate = now()->toDateString();
        $this->endDate = now()->toDateString();
        $this->station = '';
        $this->shift = '';
        $this->spkId = '';
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['log', 'spk', 'performa'], true)) {
            $this->activeTab = $tab;
        }
    }

    /** @return array<string, mixed> */
    public function getReportDataProperty(): array
    {
        return app(DailyProductionReportService::class)->getDailyReportData(
            startDate: $this->startDate ?: now()->toDateString(),
            endDate: $this->endDate ?: now()->toDateString(),
            station: $this->station !== '' ? $this->station : null,
            shift: $this->shift !== '' ? $this->shift : null,
            spkId: $this->spkId !== '' ? (int) $this->spkId : null,
        );
    }

    /** @return array<int, string> */
    public function getSpkOptionsProperty(): array
    {
        return MasterSpk::query()
            ->orderByDesc('id')
            ->limit(100)
            ->pluck('no_spk', 'id')
            ->all();
    }
}
