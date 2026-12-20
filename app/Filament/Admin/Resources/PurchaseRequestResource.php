<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PurchaseRequestResource\Pages;
use App\Models\PurchaseRequest;
use App\Models\MasterItem;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class PurchaseRequestResource extends Resource
{
    protected static ?string $model = PurchaseRequest::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?string $navigationGroup = 'Purchase';
    protected static ?int $navigationSort = 1;
    public static function form(Form $form): Form
    {
        return $form
            ->schema([

                Forms\Components\Section::make('Informasi Purchase Request')
                    ->schema([
                        Forms\Components\Select::make('departemen_id')
                            ->label('Departemen')
                            ->relationship('departemen', 'nama_departemen')
                            ->preload()
                            ->required(),

                        Forms\Components\DatePicker::make('tanggal_pr')
                            ->label('Tanggal PR')
                            ->default(now())
                            ->required(),

                        Forms\Components\Select::make('tax_type')
                            ->label('Jalur Pajak (PPN / Non-PPN)')
                            ->options(\App\Support\TaxType::options())
                            ->default(\App\Support\TaxType::PPN)
                            ->required()
                            ->disabled(fn (?PurchaseRequest $record): bool => (bool) ($record && $record->purchaseOrders()->exists()))
                            ->dehydrated()
                            ->helperText('Material Non-PPN hanya dapat digunakan pada SPK Non-PPN, dan sebaliknya.'),
                    ])->columns(3),

                Forms\Components\Section::make('Item Request')
                ->extraAttributes([
        'style' => '
            border-left: 5px solid #3b82f6;
            border-radius: 10px;
            padding: 12px;
        ',
    ])
                    ->schema([

                        Forms\Components\Repeater::make('items')
                    
                            ->relationship('items')
                            ->itemLabel(function ($state) {
        if (!$state || !isset($state['item_id'])) {
            return 'Item Baru';
        }

        $item = \App\Models\MasterItem::find($state['item_id']);

        return $item?->nama_master_item ?? 'Item';
    })
                            ->schema([

                          Forms\Components\Select::make('item_id')
    ->label('Item')
    ->relationship('item', 'nama_master_item')
    ->searchable()
    ->preload()
    ->reactive()
    ->required()
                                    ->afterStateUpdated(function ($state, callable $set) {

    $item = MasterItem::with('satuan')->find($state);

    if ($item) {

        $set('satuan', $item->satuan->nama_satuan ?? null);

        $set('qty', $item->qty ?? 1);
    }
})
                                    ->required(),

                              Forms\Components\TextInput::make('satuan')
    ->label('Satuan')
    ->disabled()
    ->dehydrated()
    ->reactive(),

                                Forms\Components\TextInput::make('qty')
                                    ->quantityMask(2)
                                    ->required(),

                                Forms\Components\DatePicker::make('eta')
                                    ->label('ETA'),

                                Forms\Components\TextInput::make('catatan')
                                    ->columnSpanFull(),

                            ])
                            ->columns(3)
                            ->createItemButtonLabel('Tambah Item')
                            ->collapsible()

                    ])
            ]);
    }

    public static function getNavigationLabel(): string
{
    return 'Purchase Request';
}

   public static function table(Table $table): Table
{
    return $table
     ->defaultSort('created_at', 'desc')
        ->columns([
            Tables\Columns\TextColumn::make('nomor_pr')
                ->label('No PR')
                ->searchable()
                ->sortable(),

            Tables\Columns\TextColumn::make('tax_type')
                ->label('Pajak')
                ->badge()
                ->formatStateUsing(fn (?string $state): string => \App\Support\TaxType::label($state))
                ->color(fn (?string $state): string => \App\Support\TaxType::badgeColor($state))
                ->sortable(),

            Tables\Columns\TextColumn::make('departemen.nama_departemen')
                ->label('Departemen')
                ->searchable(),

            Tables\Columns\TextColumn::make('tanggal_pr')
                ->date()
                ->sortable(),

            Tables\Columns\TextColumn::make('items_count')
                ->counts('items')
                ->label('Total Item'),

            Tables\Columns\BadgeColumn::make('status')
                ->colors([
                    'success' => 'otorisasi',
                    'danger' => 'deotorisasi',
                ]),

            Tables\Columns\TextColumn::make('created_at')
            ->label('Dibuat Pada')
                ->dateTime(),
        ])
    ->actions([

    Tables\Actions\ActionGroup::make([

        Tables\Actions\EditAction::make(),

        Tables\Actions\ViewAction::make(),

        Tables\Actions\Action::make('toggle_status')
            ->label(fn ($record) =>
                $record->status === 'otorisasi'
                    ? 'Deotorisasi'
                    : 'Otorisasi'
            )
            ->icon('heroicon-o-arrow-path')
            ->color(fn ($record) =>
                $record->status === 'otorisasi'
                    ? 'danger'
                    : 'success'
            )
            ->requiresConfirmation()
            ->action(function ($record) {

                $record->update([
                    'status' => $record->status === 'otorisasi'
                        ? 'deotorisasi'
                        : 'otorisasi',
                ]);

            }),

        Tables\Actions\Action::make('preview_pdf')
            ->label('Preview PDF')
            ->icon('heroicon-o-eye')
            ->url(fn ($record) => route(
                'purchase-request.preview',
                $record
            ))
            ->openUrlInNewTab(),

        Tables\Actions\Action::make('download_pdf')
            ->label('Download PDF')
            ->icon('heroicon-o-arrow-down-tray')
            ->url(fn ($record) => route(
                'purchase-request.download',
                $record
            )),

        Tables\Actions\DeleteAction::make(),

    ])
    ->icon('heroicon-m-ellipsis-horizontal'),

])
        ->bulkActions([
            Tables\Actions\DeleteBulkAction::make(),
        ]);
}

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with(['departemen', 'items']);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPurchaseRequests::route('/'),
            'create' => Pages\CreatePurchaseRequest::route('/create'),
            'edit' => Pages\EditPurchaseRequest::route('/{record}/edit'),
        ];
    }
}