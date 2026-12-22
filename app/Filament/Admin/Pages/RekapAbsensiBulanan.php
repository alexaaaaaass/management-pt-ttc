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
    protected static ?string $title = 'Rekap Absensi & Kehadiran';
    protected static ?string $navigationGroup = 'HRD';
    protected static ?int $navigationSort = 3;
    protected static bool $shouldRegisterNavigation = false;

    public string $modePeriode = 'bulan';
    public int $bulan;
    public int $tahun;
    public string $tanggalDari = '';
    public string $tanggalSampai = '';
    public ?string $departemenId = '';
    public ?string $tipeGaji = '';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Rekapitulasi kehadiran, keterlambatan, izin/cuti, scorsing, dan jam lembur per periode cut-off atau rentang tanggal';
    }

    protected function pdfParams(bool $download = false): array
    {
        $params = [
            'mode_periode'  => $this->modePeriode,
            'tahun'         => $this->tahun,
            'bulan'         => $this->bulan,
            'departemen_id' => $this->departemenId,
            'tipe_gaji'     => $this->tipeGaji,
        ];

        if ($this->modePeriode === 'tanggal') {
            $params['tanggal_dari'] = $this->tanggalDari;
            $params['tanggal_sampai'] = $this->tanggalSampai;
        }

        if ($download) {
            $params['download'] = 1;
        }

        return array_filter($params, fn ($v) => $v !== null && $v !== '');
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
                ->url(fn () => route('hrd.rekap-absensi.preview', $this->pdfParams(false)))
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        $this->bulan = max(1, min(12, (int) request()->query('bulan', now()->month)));
        $this->tahun = (int) request()->query('tahun', now()->year);
        $this->modePeriode = (string) request()->query('mode_periode', 'bulan');
        $this->departemenId = (string) request()->query('departemen_id', '');
        $this->tipeGaji = (string) request()->query('tipe_gaji', '');

        $defaultRange = app(AttendanceService::class)->getPeriodDateRange($this->tahun, $this->bulan);
        $this->tanggalDari = (string) request()->query('tanggal_dari', $defaultRange['start']->toDateString());
        $this->tanggalSampai = (string) request()->query('tanggal_sampai', $defaultRange['end']->toDateString());
    }

    public function updatedBulan(): void
    {
        if ($this->modePeriode === 'bulan') {
            $range = app(AttendanceService::class)->getPeriodDateRange($this->tahun, $this->bulan);
            $this->tanggalDari = $range['start']->toDateString();
            $this->tanggalSampai = $range['end']->toDateString();
        }
    }

    public function updatedTahun(): void
    {
        if ($this->modePeriode === 'bulan') {
            $range = app(AttendanceService::class)->getPeriodDateRange($this->tahun, $this->bulan);
            $this->tanggalDari = $range['start']->toDateString();
            $this->tanggalSampai = $range['end']->toDateString();
        }
    }

    public function getRecap(): array
    {
        return app(AttendanceService::class)->getMonthlyRecap(
            $this->tahun,
            $this->bulan,
            filled($this->departemenId) ? (int) $this->departemenId : null,
            filled($this->tipeGaji) ? $this->tipeGaji : null,
            $this->modePeriode === 'tanggal' ? $this->tanggalDari : null,
            $this->modePeriode === 'tanggal' ? $this->tanggalSampai : null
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
