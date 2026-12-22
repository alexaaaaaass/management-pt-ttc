<?php

namespace App\Filament\Admin\Resources\PengPinjamanResource\Pages;

use App\Filament\Admin\Resources\PembPinjamanResource;
use App\Filament\Admin\Resources\PengPinjamanResource;
use App\Support\Filament\HrPdfActions;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Pages\ListRecords;

class ListPengPinjamen extends ListRecords
{
    protected static string $resource = PengPinjamanResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('riwayatCicilan')
                ->label('Semua Riwayat Cicilan')
                ->icon('heroicon-o-credit-card')
                ->color('info')
                ->url(fn () => PembPinjamanResource::getUrl('index')),

            Actions\Action::make('rekapPinjaman')
                ->label('Rekap Pinjaman')
                ->icon('heroicon-o-chart-bar')
                ->color('gray')
                ->outlined()
                ->url(fn () => PembPinjamanResource::getUrl('rekap')),

            HrPdfActions::periodRecapAction(
                name: 'rekapPdf',
                label: 'PDF Rekap Pinjaman',
                routeName: 'hrd.pinjaman.rekap.preview',
                defaultMode: 'semua',
                modeOptions: [
                    'semua'   => 'Semua Periode',
                    'bulan'   => 'Per Bulan (Kalender)',
                    'cutoff'  => 'Per Bulan (Cut-off HRD 26–25)',
                    'tahunan' => 'Per Tahun',
                    'tanggal' => 'Rentang Tanggal Kustom',
                ],
                color: 'primary',
                extraFields: [
                    Forms\Components\Select::make('status_lunas')
                        ->label('Status Pelunasan')
                        ->options([
                            ''            => 'Semua Status Pelunasan',
                            'BELUM_LUNAS' => 'Belum Lunas',
                            'LUNAS'       => 'Lunas',
                        ])
                        ->default(''),
                ],
                extraParamKeys: ['status_lunas'],
            ),

            Actions\CreateAction::make()
                ->label('+ Pengajuan Pinjaman'),
        ];
    }
}
