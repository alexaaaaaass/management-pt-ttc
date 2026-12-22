<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\CutiResource;
use App\Models\MasterDepartemen;
use App\Services\HR\HrRecapService;
use App\Support\Filament\ShieldProtectedPage;
use Filament\Actions;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class RekapCutiTahunan extends Page
{
    use ShieldProtectedPage;
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static string $view = 'filament.rekap-cuti-tahunan';
    protected static ?string $navigationLabel = 'Rekap Cuti Tahunan';
    protected static ?string $title = 'Rekap Kuota & Pengajuan Cuti';
    protected static ?string $navigationGroup = 'HRD';
    protected static ?int $navigationSort = 4;
    protected static bool $shouldRegisterNavigation = false;

    public string $modePeriode = 'tahunan';
    public int $tahun;
    public int $bulan;
    public string $tanggalDari = '';
    public string $tanggalSampai = '';
    public string $departemenId = '';
    public string $jenisCuti = '';
    public string $statusFilter = '';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Rekap hak kuota cuti tahunan dan tracking pemakaian cuti per bulan, cut-off, atau rentang tanggal kustom';
    }

    protected function pdfParams(bool $download = false): array
    {
        $params = [
            'mode_periode'  => $this->modePeriode,
            'tahun'         => $this->tahun,
            'tahun_explicit'=> 1,
            'bulan'         => $this->bulan,
            'departemen_id' => $this->departemenId,
            'jenis_cuti'    => $this->jenisCuti,
            'status'        => $this->statusFilter,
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
            Actions\Action::make('backCuti')
                ->label('Kembali ke Data Cuti')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->url(fn () => CutiResource::getUrl()),

            Actions\Action::make('cetakPdf')
                ->label('Cetak PDF Rekap')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->url(fn () => route('hrd.rekap-cuti.preview', $this->pdfParams(false)))
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        $this->tahun = (int) request()->query('tahun', now()->year);
        $this->bulan = max(1, min(12, (int) request()->query('bulan', now()->month)));
        $this->modePeriode = (string) request()->query('mode_periode', request()->filled('bulan') ? 'bulan' : 'tahunan');
        $this->tanggalDari = (string) request()->query('tanggal_dari', now()->startOfMonth()->toDateString());
        $this->tanggalSampai = (string) request()->query('tanggal_sampai', now()->endOfMonth()->toDateString());
        $this->departemenId = (string) request()->query('departemen_id', '');
        $this->jenisCuti = (string) request()->query('jenis_cuti', '');
        $this->statusFilter = (string) request()->query('status', '');
    }

    public function getRecapData(): array
    {
        return app(HrRecapService::class)->getCutiRecap([
            'mode_periode'   => $this->modePeriode,
            'tahun'          => $this->tahun,
            'tahun_explicit' => true,
            'bulan'          => $this->bulan,
            'tanggal_dari'   => $this->tanggalDari,
            'tanggal_sampai' => $this->tanggalSampai,
            'departemen_id'  => $this->departemenId,
            'jenis_cuti'     => $this->jenisCuti,
            'status'         => $this->statusFilter,
        ]);
    }

    public function getDepartemens()
    {
        return MasterDepartemen::orderBy('nama_departemen')->get();
    }
}
