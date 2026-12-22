<?php

namespace App\Filament\Admin\Resources\PembPinjamanResource\Pages;

use App\Filament\Admin\Resources\PembPinjamanResource;
use App\Filament\Admin\Resources\PengPinjamanResource;
use App\Models\MasterDepartemen;
use App\Services\HR\HrRecapService;
use Filament\Actions;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class RekapPinjaman extends Page
{
    protected static string $resource = PembPinjamanResource::class;
    protected static ?string $title = 'Rekap Pinjaman & Cicilan';
    protected static string $view = 'filament.admin.resources.pemb-pinjaman-resource.pages.rekap-pinjaman';

    public string $modePeriode = 'semua';
    public int $bulan;
    public int $tahun;
    public string $tanggalDari = '';
    public string $tanggalSampai = '';
    public string $departemenId = '';
    public string $statusApproval = '';
    public string $statusLunas = '';

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Ringkasan pengajuan pinjaman, total cicilan (manual & potong gaji), sisa piutang, dan filter periode tracking';
    }

    protected function pdfParams(bool $download = false): array
    {
        $params = [
            'mode_periode'    => $this->modePeriode,
            'tahun'           => $this->tahun,
            'bulan'           => $this->bulan,
            'departemen_id'   => $this->departemenId,
            'status_approval' => $this->statusApproval,
            'status_lunas'    => $this->statusLunas,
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
            Actions\Action::make('backPinjaman')
                ->label('Kembali ke Pinjaman')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->outlined()
                ->url(fn () => PengPinjamanResource::getUrl('index')),

            Actions\Action::make('cetakPdf')
                ->label('Cetak PDF Rekap')
                ->icon('heroicon-o-printer')
                ->color('primary')
                ->url(fn () => route('hrd.pinjaman.rekap.preview', $this->pdfParams(false)))
                ->openUrlInNewTab(),
        ];
    }

    public function mount(): void
    {
        $this->bulan = max(1, min(12, (int) request()->query('bulan', now()->month)));
        $this->tahun = (int) request()->query('tahun', now()->year);
        $this->modePeriode = (string) request()->query('mode_periode', request()->filled('bulan') ? 'bulan' : 'semua');
        $this->tanggalDari = (string) request()->query('tanggal_dari', now()->startOfMonth()->toDateString());
        $this->tanggalSampai = (string) request()->query('tanggal_sampai', now()->endOfMonth()->toDateString());
        $this->departemenId = (string) request()->query('departemen_id', '');
        $this->statusApproval = (string) request()->query('status_approval', '');
        $this->statusLunas = (string) request()->query('status_lunas', '');
    }

    public function getRecapData(): array
    {
        return app(HrRecapService::class)->getPinjamanRecap([
            'mode_periode'    => $this->modePeriode,
            'tahun'           => $this->tahun,
            'bulan'           => $this->bulan,
            'tanggal_dari'    => $this->tanggalDari,
            'tanggal_sampai'  => $this->tanggalSampai,
            'departemen_id'   => $this->departemenId,
            'status_approval' => $this->statusApproval,
            'status_lunas'    => $this->statusLunas,
        ]);
    }

    public function getDepartemens()
    {
        return MasterDepartemen::orderBy('nama_departemen')->get();
    }
}
