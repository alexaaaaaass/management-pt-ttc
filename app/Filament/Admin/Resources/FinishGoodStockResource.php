<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\FinishGoodStockResource\Pages;
use App\Models\FinishGoodStock;
use App\Services\Inventory\FinishGoodStockService;
use App\Support\TaxType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class FinishGoodStockResource extends Resource
{
    protected static ?string $model = FinishGoodStock::class;

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Finish Good Stocks';

    protected static ?string $modelLabel = 'Finish Good Stock';

    protected static ?string $pluralModelLabel = 'Finish Good Stocks';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationIcon = 'heroicon-o-cube';

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('finishGoodItem.kode_material_produk')
                    ->label('Kode Produk')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('finishGoodItem.nama_barang')
                    ->label('Nama Barang Jadi')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('tax_type')
                    ->label('Pajak')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => TaxType::label($state))
                    ->color(fn (?string $state): string => TaxType::badgeColor($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('finishGoodItem.customer.nama_customer')
                    ->label('Customer')
                    ->searchable()
                    ->sortable()
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('finishGoodItem.jenis')
                    ->label('Jenis')
                    ->badge()
                    ->color('info')
                    ->placeholder('-'),

                Tables\Columns\TextColumn::make('finishGoodItem.satuan.nama_satuan')
                    ->label('Satuan')
                    ->placeholder('PCS'),

                Tables\Columns\TextColumn::make('on_hand')
                    ->label('On Hand (Total Fisik)')
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->badge()
                    ->color(fn ($state) => (float) $state > 0 ? 'success' : 'gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('reserved')
                    ->label('Reserved (Booked SO)')
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->badge()
                    ->color(fn ($state) => (float) $state > 0 ? 'warning' : 'gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('available')
                    ->label('Free Buffer Stock')
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->badge()
                    ->color(fn ($state) => (float) $state > 0 ? 'info' : 'gray'),

                Tables\Columns\TextColumn::make('blocked')
                    ->label('Blocked (QC Hold)')
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->badge()
                    ->color(fn ($state) => (float) $state > 0 ? 'warning' : 'gray')
                    ->sortable(),

                Tables\Columns\TextColumn::make('updated_at')
                    ->label('Update Terakhir')
                    ->since()
                    ->sortable(),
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
                    ->modalHeading(fn (FinishGoodStock $record) => 'Tracking Stok Barang Jadi · ' . TaxType::label($record->tax_type))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup')
                    ->modalContent(fn ($record) => view(
                        'filament.finish-good-stock.track',
                        ['stock' => $record]
                    )),

                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('adjust')
                        ->label('Penyesuaian Stok')
                        ->icon('heroicon-o-adjustments-horizontal')
                        ->color('warning')
                        ->fillForm(fn (FinishGoodStock $record): array => [
                            'on_hand' => $record->on_hand,
                            'remarks' => null,
                        ])
                        ->form([
                            Forms\Components\TextInput::make('on_hand')
                                ->label('Stok Fisik Baru (On Hand)')
                                ->numeric()
                                ->required()
                                ->extraInputAttributes(['onwheel' => 'this.blur()']),
                            Forms\Components\Textarea::make('remarks')
                                ->label('Alasan Penyesuaian / Catatan Stock Opname')
                                ->placeholder('Contoh: Stock opname gudang barang jadi')
                                ->required(),
                        ])
                        ->action(function (FinishGoodStock $record, array $data): void {
                            app(FinishGoodStockService::class)->adjustStock(
                                finishGoodItemId: (int) $record->finish_good_item_id,
                                newOnHand: (float) $data['on_hand'],
                                remarks: $data['remarks'] ?? 'Penyesuaian Stok Manual',
                                taxType: $record->tax_type ?? TaxType::PPN
                            );

                            Notification::make()
                                ->title('Stok Barang Jadi Diperbarui')
                                ->body("Stok '{$record->finishGoodItem?->nama_barang}' (" . TaxType::label($record->tax_type) . ") berhasil disesuaikan menjadi " . number_format((float) $data['on_hand'], 0, ',', '.') . ".")
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('reclassify')
                        ->label('Reklasifikasi (PPN → Non-PPN)')
                        ->icon('heroicon-o-arrows-right-left')
                        ->color('warning')
                        ->visible(fn (FinishGoodStock $record): bool => $record->tax_type === TaxType::PPN
                            && (float) $record->available > 0
                            && (bool) auth()->user()?->hasAnyRole(['super_admin', 'direktur', 'finance']))
                        ->modalHeading(fn (FinishGoodStock $record) => 'Reklasifikasi 1 Arah Barang Jadi (PPN → Non-PPN): ' . ($record->finishGoodItem?->nama_barang ?? '-'))
                        ->modalDescription('Memindahkan Free Buffer Stock dari jalur PPN ke Non-PPN secara tercatat. Non-PPN tidak dapat dikembalikan ke PPN.')
                        ->modalSubmitActionLabel('Proses Reklasifikasi')
                        ->form(fn (FinishGoodStock $record): array => [
                            Forms\Components\Placeholder::make('fg_free_info')
                                ->label('Free Buffer Stock PPN Tersedia')
                                ->content(number_format((float) $record->available, 0, ',', '.') . ' pcs'),

                            Forms\Components\TextInput::make('qty')
                                ->label('Qty Dipindahkan ke Non-PPN (pcs)')
                                ->numeric()
                                ->required()
                                ->minValue(1)
                                ->maxValue((float) $record->available),

                            Forms\Components\Textarea::make('reason')
                                ->label('Alasan Reklasifikasi (Wajib)')
                                ->placeholder('Contoh: Alokasi buffer stock PPN untuk pemenuhan SO Non-PPN disetujui Finance')
                                ->required()
                                ->minLength(5)
                                ->rows(3),
                        ])
                        ->action(function (FinishGoodStock $record, array $data): void {
                            try {
                                app(FinishGoodStockService::class)->reclassifyStock(
                                    finishGoodItemId: (int) $record->finish_good_item_id,
                                    fromTaxType: TaxType::PPN,
                                    toTaxType: TaxType::NON_PPN,
                                    qty: (float) $data['qty'],
                                    reason: (string) $data['reason']
                                );

                                Notification::make()
                                    ->title('Reklasifikasi Barang Jadi Berhasil')
                                    ->body(number_format((float) $data['qty'], 0, ',', '.') . " pcs dipindahkan dari PPN ke Non-PPN.")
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
                        ->visible(fn (FinishGoodStock $record): bool => $record->tax_type === TaxType::PPN
                            && (float) $record->available > 0
                            && (bool) auth()->user()?->hasAnyRole(['super_admin', 'direktur', 'finance', 'warehouse']))
                        ->modalHeading(fn (FinishGoodStock $record) => 'Pecah Saldo Awal Barang Jadi: ' . ($record->finishGoodItem?->nama_barang ?? '-'))
                        ->modalDescription('Memindahkan sebagian saldo awal eksisting barang jadi dari PPN ke Non-PPN tanpa mengubah total fisik gudang.')
                        ->modalSubmitActionLabel('Pecah Saldo')
                        ->form(fn (FinishGoodStock $record): array => [
                            Forms\Components\Placeholder::make('fg_split_info')
                                ->label('Free Buffer Stock PPN Saat Ini')
                                ->content(number_format((float) $record->available, 0, ',', '.') . ' pcs'),

                            Forms\Components\TextInput::make('qty')
                                ->label('Qty Dialokasikan ke Non-PPN (pcs)')
                                ->numeric()
                                ->required()
                                ->minValue(1)
                                ->maxValue((float) $record->available),

                            Forms\Components\Textarea::make('reason')
                                ->label('Catatan Pecah Saldo Awal')
                                ->default('Pecah saldo awal barang jadi PPN / Non-PPN')
                                ->required()
                                ->rows(2),
                        ])
                        ->action(function (FinishGoodStock $record, array $data): void {
                            try {
                                app(FinishGoodStockService::class)->reclassifyStock(
                                    finishGoodItemId: (int) $record->finish_good_item_id,
                                    fromTaxType: TaxType::PPN,
                                    toTaxType: TaxType::NON_PPN,
                                    qty: (float) $data['qty'],
                                    reason: (string) ($data['reason'] ?: 'Pecah saldo awal barang jadi PPN / Non-PPN'),
                                    source: 'OPENING_BALANCE_SPLIT'
                                );

                                Notification::make()
                                    ->title('Saldo Awal Barang Jadi Dipecah')
                                    ->body(number_format((float) $data['qty'], 0, ',', '.') . " pcs dipindahkan ke keranjang Non-PPN.")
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
                ])->icon('heroicon-m-ellipsis-vertical'),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['finishGoodItem.customer', 'finishGoodItem.satuan']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListFinishGoodStocks::route('/'),
        ];
    }
}

