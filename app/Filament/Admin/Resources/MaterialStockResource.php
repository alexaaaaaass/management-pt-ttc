<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\MaterialStockResource\Pages;
use App\Models\MaterialStock;
use App\Services\Inventory\StockService;
use App\Support\TaxType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MaterialStockResource extends Resource
{
    protected static ?string $model = MaterialStock::class;
    protected static ?string $navigationGroup = 'Warehouse';
    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                //
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('item.kode_master_item')
                    ->label('Kode Item')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('item.nama_master_item')
                    ->label('Nama Item')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('tax_type')
                    ->label('Pajak')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => TaxType::label($state))
                    ->color(fn (?string $state): string => TaxType::badgeColor($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('item.satuan.nama_satuan')
                    ->label('Satuan'),

                Tables\Columns\TextColumn::make('item.min_stock')
                    ->label('Min Stock')
                    ->numeric(decimalPlaces: 2, decimalSeparator: ',', thousandsSeparator: '.'),

                Tables\Columns\TextColumn::make('on_hand')
                    ->label('On Hand')
                    ->numeric(decimalPlaces: 2, decimalSeparator: ',', thousandsSeparator: '.')
                    ->badge()
                    ->color(fn ($record) => (float) $record->on_hand < (float) ($record->item?->min_stock ?? 0)
                        ? 'danger'
                        : 'success'),

                Tables\Columns\TextColumn::make('allocation')
                    ->label('Allocation')
                    ->numeric(decimalPlaces: 2, decimalSeparator: ',', thousandsSeparator: '.')
                    ->badge()
                    ->color('warning'),

                Tables\Columns\TextColumn::make('available')
                    ->label('Available')
                    ->numeric(decimalPlaces: 2, decimalSeparator: ',', thousandsSeparator: '.')
                    ->badge()
                    ->color(fn ($state) => (float) $state <= 0 ? 'danger' : 'primary'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('tax_type')
                    ->label('Status Pajak')
                    ->options(TaxType::shortOptions()),
            ])
            ->actions([
                Tables\Actions\Action::make('track')
                    ->label('Track')
                    ->icon('heroicon-o-eye')
                    ->color('info')
                    ->modalWidth('7xl')
                    ->modalHeading(fn (MaterialStock $record) => 'Tracking Material · ' . TaxType::label($record->tax_type))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn (MaterialStock $record) => view(
                        'filament.material-stock.track',
                        ['stock' => $record]
                    )),

                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('reclassify')
                        ->label('Reklasifikasi (PPN → Non-PPN)')
                        ->icon('heroicon-o-arrows-right-left')
                        ->color('warning')
                        ->visible(fn (MaterialStock $record): bool => $record->tax_type === TaxType::PPN
                            && (float) $record->available > 0
                            && (bool) auth()->user()?->hasAnyRole(['super_admin', 'direktur', 'finance']))
                        ->modalHeading(fn (MaterialStock $record) => 'Reklasifikasi 1 Arah (PPN → Non-PPN): ' . ($record->item?->nama_master_item ?? '-'))
                        ->modalDescription('Memindahkan stok bebas dari keranjang PPN ke Non-PPN secara tercatat. Aksi ini bersifat satu arah (Non-PPN tidak dapat dikembalikan ke PPN).')
                        ->modalSubmitActionLabel('Proses Reklasifikasi')
                        ->form(fn (MaterialStock $record): array => [
                            Forms\Components\Placeholder::make('info_saldo')
                                ->label('Saldo Bebas PPN Tersedia (On Hand − Allocation)')
                                ->content(number_format((float) $record->available, 2, ',', '.') . ' ' . ($record->item?->satuan?->nama_satuan ?? '')),

                            Forms\Components\TextInput::make('qty')
                                ->label('Qty Dipindahkan ke Non-PPN')
                                ->numeric()
                                ->required()
                                ->minValue(0.01)
                                ->maxValue((float) $record->available)
                                ->step('any')
                                ->suffix($record->item?->satuan?->nama_satuan ?? ''),

                            Forms\Components\Textarea::make('reason')
                                ->label('Alasan Reklasifikasi (Wajib)')
                                ->placeholder('Contoh: Kebutuhan darurat SPK Non-PPN #SPK-2026-014 — disetujui Finance')
                                ->required()
                                ->minLength(5)
                                ->rows(3),
                        ])
                        ->action(function (MaterialStock $record, array $data): void {
                            try {
                                app(StockService::class)->reclassifyStock(
                                    itemId: (int) $record->item_id,
                                    fromTaxType: TaxType::PPN,
                                    toTaxType: TaxType::NON_PPN,
                                    qty: (float) $data['qty'],
                                    reason: (string) $data['reason']
                                );

                                Notification::make()
                                    ->title('Reklasifikasi Berhasil')
                                    ->body(number_format((float) $data['qty'], 2, ',', '.') . ' ' . ($record->item?->satuan?->nama_satuan ?? '') . " '{$record->item?->nama_master_item}' dipindahkan dari PPN ke Non-PPN.")
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Reklasifikasi Gagal')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->persistent()
                                    ->send();
                            }
                        }),

                    Tables\Actions\Action::make('split_opening')
                        ->label('Pecah Saldo Awal')
                        ->icon('heroicon-o-scissors')
                        ->color('gray')
                        ->visible(fn (MaterialStock $record): bool => $record->tax_type === TaxType::PPN
                            && (float) $record->available > 0
                            && (bool) auth()->user()?->hasAnyRole(['super_admin', 'direktur', 'finance', 'warehouse']))
                        ->modalHeading(fn (MaterialStock $record) => 'Pecah Saldo Awal (PPN / Non-PPN): ' . ($record->item?->nama_master_item ?? '-'))
                        ->modalDescription('Membagi sebagian saldo awal eksisting dari PPN ke keranjang Non-PPN tanpa mengubah total fisik gudang.')
                        ->modalSubmitActionLabel('Pecah Saldo')
                        ->form(fn (MaterialStock $record): array => [
                            Forms\Components\Placeholder::make('info_saldo_split')
                                ->label('Saldo Bebas PPN Saat Ini')
                                ->content(number_format((float) $record->available, 2, ',', '.') . ' ' . ($record->item?->satuan?->nama_satuan ?? '')),

                            Forms\Components\TextInput::make('qty_to_non_ppn')
                                ->label('Qty Dialokasikan ke Saldo Non-PPN')
                                ->numeric()
                                ->required()
                                ->minValue(0.01)
                                ->maxValue((float) $record->available)
                                ->step('any')
                                ->suffix($record->item?->satuan?->nama_satuan ?? ''),

                            Forms\Components\Textarea::make('reason')
                                ->label('Catatan Pecah Saldo Awal')
                                ->default('Pecah saldo awal migrasi PPN / Non-PPN')
                                ->required()
                                ->rows(2),
                        ])
                        ->action(function (MaterialStock $record, array $data): void {
                            try {
                                app(StockService::class)->splitOpeningBalance(
                                    itemId: (int) $record->item_id,
                                    qtyToNonPpn: (float) $data['qty_to_non_ppn'],
                                    reason: (string) ($data['reason'] ?: 'Pecah saldo awal migrasi PPN / Non-PPN')
                                );

                                Notification::make()
                                    ->title('Saldo Awal Berhasil Dipecah')
                                    ->body(number_format((float) $data['qty_to_non_ppn'], 2, ',', '.') . " dipindahkan ke keranjang Non-PPN tanpa mengubah total stok fisik.")
                                    ->success()
                                    ->send();
                            } catch (\Throwable $e) {
                                Notification::make()
                                    ->title('Pecah Saldo Gagal')
                                    ->body($e->getMessage())
                                    ->danger()
                                    ->persistent()
                                    ->send();
                            }
                        }),
                ])
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->tooltip('Aksi Pajak')
                    ->visible(fn (MaterialStock $record): bool => $record->tax_type === TaxType::PPN
                        && (float) $record->available > 0
                        && (bool) auth()->user()?->hasAnyRole(['super_admin', 'direktur', 'finance', 'warehouse'])),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['item.satuan']);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMaterialStocks::route('/'),
            'create' => Pages\CreateMaterialStock::route('/create'),
            'edit' => Pages\EditMaterialStock::route('/{record}/edit'),
        ];
    }
}