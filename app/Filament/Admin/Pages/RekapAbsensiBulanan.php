<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\AbsensiResource;
use App\Models\Karyawan;
use App\Models\MasterDepartemen;
use App\Services\HR\AttendanceService;
use App\Support\Filament\ShieldProtectedPage;
use Filament\Actions;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class RekapAbsensiBulanan extends Page
{
    use ShieldProtectedPage;
    protected static ?string $navigationIcon = 'heroicon-o-table-cells';
    protected static string $view = 'filament.admin.pages.rekap-absensi-bulanan';
    protected static ?string $navigationLabel = 'Rekap Absensi';
    protected static ?string $title = 'Rekap Absensi Bulanan';
    protected static ?string $navigationGroup = 'HRD';
    protected static ?int $navigationSort = 3;
    protected static bool $shouldRegisterNavigation = false;

    public int $bulan;
    public int $tahun;
    public ?string $departemenId = '';
    public ?string $tipeGaji = '';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Rekapitulasi kehadiran, keterlambatan, izin/cuti, scorsing, dan jam lembur per periode cut-off';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('backAbsensi')
                ->label('Kembali ke Log Absensi')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->url(fn () => AbsensiResource::getUrl()),

            Actions\Action::make('cetakPdf')
                ->label('Cetak PDF Rekap')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->url(fn () => route('hrd.rekap-absensi.preview', [
                    'tahun' => $this->tahun,
                    'bulan' => $this->bulan,
                    'departemen_id' => $this->departemenId,
                    'tipe_gaji' => $this->tipeGaji,
                ]))
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        $this->bulan = (int) request()->query('bulan', now()->month);
        $this->tahun = (int) request()->query('tahun', now()->year);
    }

    public function getRecap(): array
    {
        return app(AttendanceService::class)->getMonthlyRecap(
            $this->tahun,
            $this->bulan,
            filled($this->departemenId) ? (int) $this->departemenId : null,
            filled($this->tipeGaji) ? $this->tipeGaji : null
        );
    }

    public function getDepartemens()
    {
        return MasterDepartemen::orderBy('nama_departemen')->get();
    }

    public function getTipeOptions(): array
    {
        return Karyawan::TIPE_GAJI_OPTIONS;
    }
}
