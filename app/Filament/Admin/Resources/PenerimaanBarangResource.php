<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PenerimaanBarangResource\Pages;
use App\Models\PenerimaanBarang;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;

class PenerimaanBarangResource extends Resource
{
    protected static ?string $model = PenerimaanBarang::class;

    protected static ?string $navigationIcon = 'heroicon-o-inbox-arrow-down';

    protected static ?string $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Penerimaan Barang';

    protected static ?string $modelLabel = 'Penerimaan Barang';

    protected static ?string $pluralModelLabel = 'Penerimaan Barang';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([

                Forms\Components\Section::make('Form Penerimaan Barang')
                    ->schema([

                      Forms\Components\Select::make('purchase_order_id')
    ->label('Purchase Order (PO)')
    ->relationship(
        name: 'purchaseOrder',
        titleAttribute: 'no_po',
        modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query
            ->with(['supplier', 'purchaseRequest'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
    )
    ->getOptionLabelFromRecordUsing(function (\App\Models\PurchaseOrder $record): string {
        $supplier = $record->supplier?->nama_supplier ?? 'Tanpa Supplier';
        $prNo = $record->purchaseRequest?->nomor_pr;

        return $record->no_po . ' — ' . $supplier . ($prNo ? " ({$prNo})" : '');
    })
    ->searchable()
    ->preload()
    ->live()
    ->afterStateUpdated(function ($state, callable $set) {
        // Reset bersih tanpa menyisakan baris kosong
        $set('items', []);

        if (! $state) {
            return;
        }

        $po = \App\Models\PurchaseOrder::with([
            'items.item.satuan',
            'items.item.materialPlate',
        ])->find($state);

        if (! $po) {
            return;
        }

        $items = [];
        foreach ($po->items as $item) {
            $qtyPo = (float) ($item->qty_po ?? 0);
            $qtyReceived = (float) ($item->qty_received ?? 0);
            $remaining = max(0.0, round($qtyPo - $qtyReceived, 2));

            // Lewati item PO yang sudah diterima seluruhnya
            if ($remaining <= 0) {
                continue;
            }

            $routeTag = $item->item?->materialPlate ? ' [STOK PLATE PREPRESS]' : '';
            $satuan = $item->item?->satuan?->nama_satuan ?? '-';
            $key = (string) \Illuminate\Support\Str::uuid();

            $items[$key] = [
                'purchase_order_item_id' => $item->id,
                'qty_po_raw'             => $qtyPo,
                'qty_received'           => $qtyReceived,
                'nama_item_display'      => ($item->item?->kode_master_item ?? '-')
                    . ' - ' . ($item->item?->nama_master_item ?? '-')
                    . $routeTag,
                'qty_po_display'         => $qtyPo . ' | ' . $satuan,
                'qty_sebelumnya_display' => $qtyReceived . ' | ' . $satuan,
                'qty_terima'             => $remaining,
                'catatan_po_display'     => $item->catatan,
                'catatan_item'           => null,
                'tgl_exp'                => null,
                'no_lot'                 => null,
            ];
        }

        if (empty($items)) {
            \Filament\Notifications\Notification::make()
                ->title('Semua item PO sudah diterima')
                ->body('Seluruh kuantitas item pada Purchase Order ini sudah 100% diterima sebelumnya.')
                ->warning()
                ->send();
        }

        $set('items', $items);
    })
    ->required(),

                        Forms\Components\TextInput::make('no_surat_jalan')
                            ->label('No. Surat Jalan Kirim')
                            ->required(),

                        Forms\Components\DatePicker::make('tanggal_terima')
                            ->label('Tgl. Terima Barang')
                            ->default(now())
                            ->required(),

                        Forms\Components\TextInput::make('nopol_kendaraan')
                            ->label('Nopol Kendaraan'),

                        Forms\Components\TextInput::make('nama_pengirim')
                            ->label('Nama Pengirim'),

                        Forms\Components\Textarea::make('catatan_pengiriman')
                            ->label('Catatan Pengiriman')
                            ->columnSpanFull(),

                    ])->columns(3),

            Forms\Components\Section::make('Data Item Purchase Order')
             ->extraAttributes([
        'style' => '
            border-left: 5px solid #3b82f6;
            border-radius: 10px;
            padding: 12px;
        ',
    ])
    ->schema([

      Forms\Components\Repeater::make('items')
       ->relationship()
      ->defaultItems(0)
      ->itemLabel(function ($state) {
    return $state['nama_item_display'] ?? 'Item';
})
      ->key('penerimaan_items')
    ->schema([

        Forms\Components\Hidden::make('purchase_order_item_id')
            ->dehydrated(true)
            ->required(),

        Forms\Components\Hidden::make('qty_po_raw')
            ->dehydrated(false),

        Forms\Components\Hidden::make('qty_received')
            ->dehydrated(false),

        Forms\Components\TextInput::make('nama_item_display')
            ->label('Type | Kode - Nama Item')
            ->disabled()
            ->dehydrated(false),

        Forms\Components\TextInput::make('qty_sebelumnya_display')
            ->label('Qty | Satuan Penerimaan Sebelumnya')
            ->disabled()
            ->dehydrated(false),

        Forms\Components\TextInput::make('qty_po_display')
            ->label('Qty | Satuan Purchase Order')
            ->disabled()
            ->dehydrated(false),

        Forms\Components\TextInput::make('qty_terima')
            ->label('Qty Penerimaan')
            ->quantityMask(2)
            ->required()
            ->live(onBlur: true)
            ->afterStateUpdated(function ($state, $get, $set) {
                $qtyPO = $get('qty_po_raw') !== null
                    ? (float) $get('qty_po_raw')
                    : (float) (explode('|', (string) ($get('qty_po_display') ?? '0'))[0] ?? 0);

                $received = (float) ($get('qty_received') ?? 0);
                $remaining = max(0.0, round($qtyPO - $received, 2));
                $cleanState = (float) (\App\Support\MoneyHelper::clean($state) ?? 0);

                if ($cleanState > $remaining) {
                    $set('qty_terima', $remaining);
                }
            })
            ->helperText(function ($get) {
                $qtyPO = $get('qty_po_raw') !== null
                    ? (float) $get('qty_po_raw')
                    : (float) (explode('|', (string) ($get('qty_po_display') ?? '0'))[0] ?? 0);

                $received = (float) ($get('qty_received') ?? 0);
                $remaining = max(0.0, round($qtyPO - $received, 2));

                return 'Sisa yang boleh diterima : ' . $remaining;
            }),

        Forms\Components\TextInput::make('catatan_po_display')
            ->label('Catatan PO')
            ->disabled()
            ->dehydrated(false),

        Forms\Components\Textarea::make('catatan_item')
            ->label('Catatan Item'),

        Forms\Components\DatePicker::make('tgl_exp')
            ->label('Tgl.Exp'),

        Forms\Components\TextInput::make('no_lot')
            ->label('No.LOT'),

    ])
    ->columns(4)
    ->columnSpanFull()
    ->addable(false)
    ->deletable(fn (string $operation) => $operation === 'create')
    ->reorderable(false)
    ->collapsible()

    ])

            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([

                Tables\Columns\TextColumn::make('no_penerimaan')
                    ->label('No Penerimaan')
                    ->searchable(),

                Tables\Columns\TextColumn::make('tax_type')
                    ->label('Pajak')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => \App\Support\TaxType::label($state))
                    ->color(fn (?string $state): string => \App\Support\TaxType::badgeColor($state))
                    ->sortable(),

                Tables\Columns\TextColumn::make('purchaseOrder.no_po')
                    ->label('No Purchase Order')
                    ->description(fn (PenerimaanBarang $record): ?string => $record->purchaseOrder?->purchaseRequest?->nomor_pr
                        ? 'PR: ' . $record->purchaseOrder->purchaseRequest->nomor_pr
                        : null)
                    ->searchable(),

                Tables\Columns\TextColumn::make('purchaseOrder.supplier.nama_supplier')
                    ->label('Supplier')
                    ->searchable(),

                Tables\Columns\TextColumn::make('tanggal_terima')
                    ->label('Tanggal Terima')
                    ->date(),

                Tables\Columns\TextColumn::make('nama_pengirim')
                    ->label('Pengirim'),

                Tables\Columns\TextColumn::make('tujuan_stok')
                    ->label('Tujuan Stok')
                    ->badge()
                    ->getStateUsing(function (PenerimaanBarang $record): string {
                        $record->loadMissing('items.purchaseOrderItem.item.materialPlate');
                        $hasPlate = false;
                        $hasGeneral = false;
                        foreach ($record->items as $it) {
                            if ($it->purchaseOrderItem?->item?->materialPlate) {
                                $hasPlate = true;
                            } else {
                                $hasGeneral = true;
                            }
                        }

                        if ($hasPlate && $hasGeneral) {
                            return 'Gudang Umum + Plate Prepress';
                        }
                        if ($hasPlate) {
                            return 'Stok Plate Prepress';
                        }

                        return 'Gudang Umum';
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Stok Plate Prepress'         => 'warning',
                        'Gudang Umum + Plate Prepress' => 'info',
                        default                        => 'success',
                    }),

            ])
          ->actions([

    ActionGroup::make([

        Action::make('preview')

            ->label('Preview PDF')

            ->icon('heroicon-o-eye')

            ->url(fn($record)=>

                route('pb.preview',$record)

            )

            ->openUrlInNewTab(),

      Action::make('download')
    ->label('Download PDF')
    ->icon('heroicon-o-arrow-down-tray')
    ->url(fn (PenerimaanBarang $record) => route('pb.download', $record)),

        Tables\Actions\EditAction::make()
            ->disabled(fn ($record) => ! app(\App\Services\PurchaseOrder\PenerimaanBarangService::class)->canModify($record))
            ->tooltip(fn ($record) => ! app(\App\Services\PurchaseOrder\PenerimaanBarangService::class)->canModify($record) ? 'Penerimaan Barang terkunci karena sudah memiliki Retur Eksternal' : null),

        Tables\Actions\DeleteAction::make()
            ->disabled(fn ($record) => ! app(\App\Services\PurchaseOrder\PenerimaanBarangService::class)->canModify($record))
            ->tooltip(fn ($record) => ! app(\App\Services\PurchaseOrder\PenerimaanBarangService::class)->canModify($record) ? 'Tidak dapat dihapus karena sudah memiliki Retur Eksternal terkait' : null),

    ])
        ->label('Aksi')
        ->icon('heroicon-m-ellipsis-vertical')
        ->size('sm')
        ->color('primary')
        ->button()
        ->dropdownPlacement('bottom-end'),
])
            ->bulkActions([
                Tables\Actions\DeleteBulkAction::make(),
            ]);
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with([
            'purchaseOrder.supplier',
            'purchaseOrder.purchaseRequest',
            'items.purchaseOrderItem.item.materialPlate',
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPenerimaanBarangs::route('/'),
            'create' => Pages\CreatePenerimaanBarang::route('/create'),
            'edit' => Pages\EditPenerimaanBarang::route('/{record}/edit'),
        ];
    }
}