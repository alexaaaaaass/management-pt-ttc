<?php

namespace App\Filament\Admin\Resources\AdminResource\Widgets;

use App\Models\MasterSpk;
use Filament\Tables;
use Filament\Tables\Actions\Action;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;


class ProductionMonitoringWidget extends TableWidget
{
    protected static ?string $heading = 'Production Monitoring Board';

    protected static ?int $sort = 9;

    protected static bool $isLazy = true;

    protected int|string|array $columnSpan = 'full';

    public function table(Table $table): Table
    {
        return $table
            ->query(
                MasterSpk::query()
                    ->with([
                        'salesOrder.itemable',
                        'salesOrder.customer',
                        'printings',
                        'diemakings',
                        'finishings',
                        'packagings',
                        'suratJalans',
                    ])
            )
            ->defaultPaginationPageOption(5)
            ->paginationPageOptions([5, 10, 25])
            ->columns([

                Tables\Columns\TextColumn::make('no_spk')
                    ->label('SPK')
                    ->searchable(),

                Tables\Columns\TextColumn::make('nama_produk')
                    ->label('Nama Produk')
                    ->getStateUsing(fn ($record) =>
                        $record->salesOrder?->itemable?->nama_barang ?? '-'
                    ),

                Tables\Columns\TextColumn::make('tanggal_estimasi_selesai')
                    ->label('Deadline')
                    ->date('d-m-Y'),

                Tables\Columns\TextColumn::make('order')
                    ->label('Order')
                    ->getStateUsing(fn ($record) =>
                        number_format($record->salesOrder?->qty ?? 0)
                    ),

                Tables\Columns\TextColumn::make('kurang_kirim')
                    ->label('Kurang Kirim')
                    ->badge()
                    ->color(fn ($state) => $state == 0 ? 'success' : 'danger')
                    ->getStateUsing(function ($record) {

                        $order = $record->salesOrder?->qty ?? 0;

                        $terkirim = $record->suratJalans
                            ->sum('qty_pengiriman');

                        return max(0, $order - $terkirim);
                    }),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(function ($state) {

                        if ($state == 'Complete')
                            return 'success';

                        if (str_contains($state, 'Packaging'))
                            return 'primary';

                        if (str_contains($state, 'Finishing'))
                            return 'warning';

                        if (str_contains($state, 'Die Making'))
                            return 'info';

                        return 'danger';
                    })
                    ->getStateUsing(function ($record) {

                        $order = $record->salesOrder?->qty ?? 0;

                        $terkirim = $record->suratJalans
                            ->sum('qty_pengiriman');

                        if ($order > 0 && $terkirim >= $order) {
                            return 'Complete';
                        }

                        if ($record->packagings->isNotEmpty()) {
                            return 'Packaging';
                        }

                        $finishing = $record->finishings
                            ->sortByDesc('id')
                            ->first();

                        if ($finishing) {
                            return 'Finishing - ' . $finishing->proses_summary;
                        }

                        $diemaking = $record->diemakings
                            ->sortByDesc('id')
                            ->first();

                        if ($diemaking) {
                            return 'Die Making - ' . $diemaking->proses_summary;
                        }

                        $printing = $record->printings
                            ->sortByDesc('id')
                            ->first();

                        if ($printing) {
                            return 'Printing - ' . $printing->proses_summary;
                        }

                        return 'Belum Produksi';
                    }),

            ])
            ->actions([
                Action::make('view')
                    ->label('')
                    ->tooltip('Lihat Detail Progress SPK')
                    ->icon('heroicon-o-eye')
                    ->color('primary')
                    ->modalHeading(fn (MasterSpk $record) => 'Progress Produksi · ' . ($record->no_spk ?: 'SPK'))
                    ->modalWidth('3xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (MasterSpk $record) => view('filament.admin.modals.spk-progress-detail', [
                        'record' => $record,
                    ])),
            ]);
    }
}