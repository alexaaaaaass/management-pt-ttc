<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\SubcountInResource\Pages;
use App\Models\CategoryItem;
use App\Models\FinishGoodItem;
use App\Models\Karyawan;
use App\Models\MasterItem;
use App\Models\MasterSatuan;
use App\Models\MasterSupplier;
use App\Models\SubcountIn;
use App\Models\SubcountOut;
use App\Models\TypeItem;
use App\Services\Subcontract\SubcontractService;
use App\Support\MoneyHelper;
use App\Support\TaxType;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class SubcountInResource extends Resource
{
    protected static ?string $model = SubcountIn::class;

    protected static ?string $navigationGroup = 'Subcount';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static function generateQuickMasterItemCode(): string
    {
        $prefix = 'SUB-ITM-';
        $seq = MasterItem::where('kode_master_item', 'like', "{$prefix}%")->count() + 1;
        while (MasterItem::where('kode_master_item', $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT))->exists()) {
            $seq++;
        }

        return $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
    }

    protected static function materialOptionsWithUnit(): array
    {
        return MasterItem::with('satuan')
            ->latest('id')
            ->get()
            ->mapWithKeys(function (MasterItem $item): array {
                $unit = $item->satuan?->nama_satuan;
                $label = $unit ? "{$item->nama_master_item} ({$unit})" : $item->nama_master_item;

                return [$item->id => $label];
            })
            ->all();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Grid::make(['default' => 1, 'lg' => 3])
                    ->schema([
                        Section::make('Informasi Penerimaan')
                            ->description('Pilih surat jalan Subcount Out yang diterima kembali dari vendor.')
                            ->columnSpan([
                                'default' => 1,
                                'lg' => fn (Get $get): int => filled($get('subcount_out_id')) ? 2 : 3,
                            ])
                            ->columns(2)
                            ->schema([
                                Select::make('subcount_out_id')
                                    ->label('Surat Jalan Subcount Out')
                                    ->placeholder('Pilih Subcount Out yang masih memiliki sisa...')
                                    ->columnSpanFull()
                                    ->required()
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->options(function (?SubcountIn $record): array {
                                        $currentOutId = $record?->resolved_subcount_out?->id;

                                        return SubcountOut::with(['supplier', 'items', 'subcountInItems'])
                                            ->latest('id')
                                            ->get()
                                            ->filter(function (SubcountOut $out) use ($currentOutId): bool {
                                                return $out->outstanding_qty > 0
                                                    || ($currentOutId && (int) $out->id === (int) $currentOutId);
                                            })
                                            ->mapWithKeys(function (SubcountOut $out): array {
                                                $vendor = $out->supplier?->nama_supplier ?? 'Tanpa Vendor';
                                                $proses = $out->jenis_proses ? " · {$out->jenis_proses_label}" : '';
                                                $sisa = number_format($out->outstanding_qty, 0, ',', '.');
                                                $taxLabel = TaxType::label($out->tax_type);

                                                return [
                                                    $out->id => "{$out->surat_jalan_subcount} [{$taxLabel}] — {$vendor}{$proses} (Sisa: {$sisa})",
                                                ];
                                            })
                                            ->all();
                                    })
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if (! $state) {
                                            $set('supplier_id', null);
                                            $set('items', []);

                                            return;
                                        }

                                        $subcountOut = SubcountOut::with([
                                            'supplier',
                                            'items.item.satuan',
                                            'items.satuan',
                                            'items.spk.salesOrder.itemable',
                                        ])->find($state);

                                        if (! $subcountOut) {
                                            return;
                                        }

                                        $set('supplier_id', $subcountOut->supplier_id);
                                        $set('tax_type', TaxType::normalize($subcountOut->tax_type));

                                        $service = app(SubcontractService::class);
                                        $items = [];

                                        foreach ($subcountOut->items as $item) {
                                            $sisa = $service->calculateOutstandingQty(
                                                $subcountOut->id,
                                                $item->item_id ? (int) $item->item_id : null,
                                                $item->spk_id ? (int) $item->spk_id : null
                                            );
                                            if ($sisa <= 0) {
                                                continue;
                                            }

                                            $isSpk = $item->sumber_item === 'spk' || ! empty($item->spk_id);
                                            $fgId = $isSpk ? ($item->spk?->salesOrder?->itemable_id ?? null) : null;
                                            $satuanAsal = $item->satuan ?? $item->item?->satuan;
                                            $satuanLabel = $satuanAsal?->nama_satuan ?? 'Unit';

                                            $items[(string) Str::uuid()] = [
                                                'subcount_out_id'     => $subcountOut->id,
                                                'spk_id'              => $item->spk_id,
                                                'item_asal_id'        => $item->item_id,
                                                'nama_item_asal'      => $item->item?->nama_master_item ?? $item->nama_produk ?? ($item->spk?->no_spk ?? '-'),
                                                'satuan_asal_id'      => $satuanAsal?->id,
                                                'satuan_asal_label'   => $satuanLabel,
                                                'qty_dikirim'         => $item->qty,
                                                'qty_sisa_out'        => $sisa,
                                                'qty_asal_dipakai'    => $sisa,
                                                'qty_diterima'        => $sisa,
                                                'qty_waste'           => 0,
                                                'tipe_hasil'          => $isSpk ? 'finish_good' : 'material',
                                                'item_hasil_id'       => null,
                                                'finish_good_item_id' => $fgId,
                                                'satuan_hasil_id'     => $satuanAsal?->id,
                                                'satuan_hasil_label'  => $satuanLabel,
                                                'keterangan'          => null,
                                            ];
                                        }

                                        $set('items', $items);
                                    }),

                                Hidden::make('supplier_id')
                                    ->dehydrated(),

                                Hidden::make('tax_type')
                                    ->default(TaxType::PPN)
                                    ->dehydrated(),

                                TextInput::make('no_subcount')
                                    ->label('No. Subcount In')
                                    ->disabled()
                                    ->placeholder('Otomatis setelah disimpan')
                                    ->hiddenOn('create'),

                                DatePicker::make('tanggal_subcount')
                                    ->label('Tanggal Terima')
                                    ->default(now())
                                    ->required(),

                                TextInput::make('surat_jalan_pengiriman')
                                    ->label('No. Surat Jalan Vendor')
                                    ->placeholder('Nomor surat jalan dari vendor')
                                    ->unique(ignoreRecord: true)
                                    ->required(),

                                TextInput::make('admin_produksi')
                                    ->label('PIC Penerima')
                                    ->default(fn () => auth()->user()?->name)
                                    ->datalist(fn () => Karyawan::latest('id')->pluck('nama')->all())
                                    ->placeholder('Nama PIC penerima')
                                    ->required(),

                                Textarea::make('keterangan')
                                    ->label('Catatan Penerimaan')
                                    ->rows(2)
                                    ->placeholder('Catatan kondisi barang (opsional)...')
                                    ->columnSpanFull(),
                            ]),

                        Section::make('Ringkasan Subcount Out')
                            ->description('Referensi kiriman aktif di vendor.')
                            ->columnSpan(['default' => 1, 'lg' => 1])
                            ->visible(fn (Get $get) => filled($get('subcount_out_id')))
                            ->schema([
                                Placeholder::make('summary_vendor')
                                    ->label('Vendor')
                                    ->extraAttributes(['class' => 'text-sm font-medium'])
                                    ->content(function (Get $get): string {
                                        $out = SubcountOut::with('supplier')->find($get('subcount_out_id'));

                                        return $out?->supplier?->nama_supplier ?? '-';
                                    }),

                                Placeholder::make('summary_tax_type')
                                    ->label('Status Pajak (Mewarisi Subcount Out)')
                                    ->extraAttributes(['class' => 'text-sm font-medium'])
                                    ->content(function (Get $get): string {
                                        $out = SubcountOut::find($get('subcount_out_id'));

                                        return $out ? TaxType::label($out->tax_type) : '-';
                                    }),

                                Placeholder::make('summary_proses')
                                    ->label('Proses Pengerjaan')
                                    ->extraAttributes(['class' => 'text-sm'])
                                    ->content(function (Get $get): string {
                                        $out = SubcountOut::find($get('subcount_out_id'));

                                        return $out?->jenis_proses_label ?? '-';
                                    }),

                                Placeholder::make('summary_schedule')
                                    ->label('Jadwal Kirim → Target')
                                    ->extraAttributes(['class' => 'text-sm tabular-nums'])
                                    ->content(function (Get $get): string {
                                        $out = SubcountOut::find($get('subcount_out_id'));
                                        if (! $out) {
                                            return '-';
                                        }

                                        $kirim = $out->tanggal_subcount?->format('d/m/Y') ?? '-';
                                        $target = $out->tanggal_target_selesai?->format('d/m/Y') ?? '-';

                                        return "{$kirim} → {$target}";
                                    }),

                                Grid::make(2)
                                    ->schema([
                                        Placeholder::make('summary_sent')
                                            ->label('Total Dikirim')
                                            ->extraAttributes(['class' => 'text-base font-medium tabular-nums'])
                                            ->content(function (Get $get): string {
                                                $out = SubcountOut::with(['items.satuan', 'items.item.satuan'])->find($get('subcount_out_id'));
                                                $units = $out?->items->map(fn ($i) => $i->satuan?->nama_satuan ?? $i->item?->satuan?->nama_satuan)->filter()->unique()->values();
                                                $unitSuffix = $units && $units->count() === 1 ? ' ' . $units->first() : '';

                                                return number_format($out?->total_sent_qty ?? 0, 0, ',', '.') . $unitSuffix;
                                            }),

                                        Placeholder::make('summary_outstanding')
                                            ->label('Sisa di Vendor')
                                            ->extraAttributes([
                                                'class' => 'text-base font-medium tabular-nums text-emerald-600 dark:text-emerald-400',
                                            ])
                                            ->content(function (Get $get): string {
                                                $out = SubcountOut::with(['items.satuan', 'items.item.satuan', 'subcountInItems'])->find($get('subcount_out_id'));
                                                $units = $out?->items->map(fn ($i) => $i->satuan?->nama_satuan ?? $i->item?->satuan?->nama_satuan)->filter()->unique()->values();
                                                $unitSuffix = $units && $units->count() === 1 ? ' ' . $units->first() : '';

                                                return number_format($out?->outstanding_qty ?? 0, 0, ',', '.') . $unitSuffix;
                                            }),
                                    ]),
                            ]),
                    ]),

                Section::make('Item Penerimaan & Konversi')
                    ->description('Pisahkan qty bahan asal terpakai dari qty hasil bagus diterima. Mendukung susut/waste maupun perubahan satuan (mis. Lembar → Pcs).')
                    ->schema([
                        Repeater::make('items')
                            ->label('Daftar Item')
                            ->defaultItems(0)
                            ->minItems(1)
                            ->addActionLabel('+ Tambah Baris Item')
                            ->schema([
                                Hidden::make('subcount_out_id'),
                                Hidden::make('spk_id'),
                                Hidden::make('item_asal_id'),
                                Hidden::make('satuan_asal_id'),
                                Hidden::make('satuan_asal_label')->dehydrated(false),
                                Hidden::make('satuan_hasil_label')->dehydrated(false),
                                Hidden::make('qty_sisa_out')->dehydrated(false),

                                // BARIS 1: Item Asal, Qty Kirim & Tipe Hasil
                                TextInput::make('nama_item_asal')
                                    ->label('Item / SPK Asal')
                                    ->disabled()
                                    ->dehydrated(),

                                TextInput::make('qty_dikirim')
                                    ->label('Qty Dikirim')
                                    ->quantityMask(0)
                                    ->suffix(fn (Get $get): string => (string) ($get('satuan_asal_label') ?: 'Unit'))
                                    ->disabled()
                                    ->dehydrated(),

                                Radio::make('tipe_hasil')
                                    ->label('Tipe Barang Hasil')
                                    ->options([
                                        'material'    => 'Material (Master Item)',
                                        'finish_good' => 'Barang Jadi (Finish Good)',
                                    ])
                                    ->default('material')
                                    ->inline()
                                    ->live()
                                    ->required()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if ($state === 'material') {
                                            $set('finish_good_item_id', null);
                                        } else {
                                            $set('item_hasil_id', null);
                                        }
                                    }),

                                // BARIS 2: Material Hasil (dengan tombol + inline) / Finish Good, Satuan Hasil, Catatan
                                Select::make('item_hasil_id')
                                    ->label('Material Hasil (Master Item)')
                                    ->options(fn () => static::materialOptionsWithUnit())
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->visible(fn (Get $get) => ($get('tipe_hasil') ?: 'material') === 'material')
                                    ->required(fn (Get $get) => ($get('tipe_hasil') ?: 'material') === 'material')
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if (! $state) {
                                            return;
                                        }
                                        $item = MasterItem::with('satuan')->find($state);
                                        if ($item?->satuan) {
                                            $set('satuan_hasil_id', $item->satuan->id);
                                            $set('satuan_hasil_label', $item->satuan->nama_satuan);
                                        }
                                    })
                                    ->createOptionAction(fn (FormAction $action) => $action
                                        ->modalHeading('Tambah Material Hasil ke Master Item')
                                        ->modalDescription('Material baru akan langsung tersimpan di Master Item dan otomatis dipilih.')
                                        ->modalSubmitActionLabel('Simpan Material')
                                        ->modalWidth('lg'))
                                    ->createOptionForm([
                                        TextInput::make('kode_master_item')
                                            ->label('Kode Item')
                                            ->default(fn () => static::generateQuickMasterItemCode())
                                            ->unique('master_items', 'kode_master_item')
                                            ->required()
                                            ->maxLength(50),

                                        TextInput::make('nama_master_item')
                                            ->label('Nama Material Hasil')
                                            ->placeholder('Contoh: Kertas Ivory 310gr - Laminasi Doff')
                                            ->required()
                                            ->maxLength(255),

                                        Select::make('satuan_id')
                                            ->label('Satuan')
                                            ->options(fn () => MasterSatuan::orderBy('nama_satuan')->pluck('nama_satuan', 'id'))
                                            ->default(fn () => MasterSatuan::value('id'))
                                            ->searchable()
                                            ->preload()
                                            ->required(),

                                        Select::make('category_item_id')
                                            ->label('Kategori')
                                            ->options(fn () => CategoryItem::orderBy('nama_category')->pluck('nama_category', 'id'))
                                            ->default(fn () => CategoryItem::value('id'))
                                            ->searchable()
                                            ->preload()
                                            ->live()
                                            ->afterStateUpdated(fn (Set $set) => $set('type_item_id', null))
                                            ->required(),

                                        Select::make('type_item_id')
                                            ->label('Tipe Item')
                                            ->options(function (Get $get) {
                                                $catId = null;
                                                try {
                                                    $catId = $get('category_item_id');
                                                } catch (\Throwable) {
                                                    $catId = null;
                                                }

                                                return TypeItem::query()
                                                    ->when($catId, fn ($q) => $q->where('category_item_id', $catId))
                                                    ->orderBy('nama_type_item')
                                                    ->pluck('nama_type_item', 'id')
                                                    ->all();
                                            })
                                            ->default(function () {
                                                $catId = CategoryItem::value('id');

                                                return $catId ? TypeItem::where('category_item_id', $catId)->value('id') : null;
                                            })
                                            ->searchable()
                                            ->required(),
                                    ])
                                    ->createOptionUsing(function (array $data, Set $set): int {
                                        $created = MasterItem::create([
                                            'kode_master_item' => trim((string) $data['kode_master_item']),
                                            'nama_master_item' => trim((string) $data['nama_master_item']),
                                            'satuan_id'        => (int) $data['satuan_id'],
                                            'category_item_id' => (int) $data['category_item_id'],
                                            'type_item_id'     => (int) $data['type_item_id'],
                                            'min_stock'        => 0,
                                            'min_order'        => 0,
                                            'qty'              => 0,
                                        ]);

                                        $created->load('satuan');
                                        if ($created->satuan) {
                                            $set('satuan_hasil_id', $created->satuan->id);
                                            $set('satuan_hasil_label', $created->satuan->nama_satuan);
                                        }

                                        return $created->id;
                                    }),

                                Select::make('finish_good_item_id')
                                    ->label('Barang Jadi (Finish Good)')
                                    ->options(fn () => FinishGoodItem::latest('id')->pluck('nama_barang', 'id'))
                                    ->searchable()
                                    ->preload()
                                    ->visible(fn (Get $get) => $get('tipe_hasil') === 'finish_good')
                                    ->required(fn (Get $get) => $get('tipe_hasil') === 'finish_good'),

                                Select::make('satuan_hasil_id')
                                    ->label('Satuan Hasil')
                                    ->options(fn () => MasterSatuan::orderBy('nama_satuan')->pluck('nama_satuan', 'id'))
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        $nama = $state ? MasterSatuan::where('id', $state)->value('nama_satuan') : null;
                                        $set('satuan_hasil_label', $nama ?: 'Unit');
                                    })
                                    ->helperText('Otomatis mengikuti satuan Master Item hasil, bisa disesuaikan jika berubah satuan.'),

                                TextInput::make('keterangan')
                                    ->label('Catatan Item')
                                    ->placeholder('Catatan hasil pengerjaan (opsional)'),

                                // BARIS 3: Dual-Quantity (Konsumsi Bahan Asal vs Hasil Bagus vs Waste)
                                TextInput::make('qty_asal_dipakai')
                                    ->label('Bahan Asal Terpakai')
                                    ->quantityMask(0)
                                    ->suffix(fn (Get $get): string => (string) ($get('satuan_asal_label') ?: 'Unit'))
                                    ->live(onBlur: true)
                                    ->required()
                                    ->helperText(function (Get $get): string {
                                        $sisa = $get('qty_sisa_out');
                                        $unit = (string) ($get('satuan_asal_label') ?: 'Unit');

                                        return $sisa !== null && $sisa !== ''
                                            ? 'Sisa di vendor: ' . number_format((float) $sisa, 0, ',', '.') . " {$unit} (lepas alokasi asal)"
                                            : 'Mengurangi sisa & alokasi stok bahan asal';
                                    }),

                                TextInput::make('qty_diterima')
                                    ->label('Hasil Bagus Diterima')
                                    ->quantityMask(0)
                                    ->suffix(fn (Get $get): string => (string) ($get('satuan_hasil_label') ?: $get('satuan_asal_label') ?: 'Unit'))
                                    ->live(onBlur: true)
                                    ->required()
                                    ->afterStateUpdated(function ($state, Get $get, Set $set) {
                                        $sameUnit = (string) ($get('satuan_asal_id') ?? '') === (string) ($get('satuan_hasil_id') ?? '');
                                        if (! $sameUnit) {
                                            return;
                                        }

                                        $asal = (float) (MoneyHelper::clean($get('qty_asal_dipakai') ?? 0) ?? 0);
                                        $bagus = (float) (MoneyHelper::clean($state ?? 0) ?? 0);
                                        if ($asal > 0 && $bagus > 0 && $bagus <= $asal) {
                                            $set('qty_waste', round($asal - $bagus, 2));
                                        }
                                    })
                                    ->helperText(function (Get $get): string {
                                        $asal = (float) (MoneyHelper::clean($get('qty_asal_dipakai') ?? 0) ?? 0);
                                        $bagus = (float) (MoneyHelper::clean($get('qty_diterima') ?? 0) ?? 0);
                                        $uAsal = (string) ($get('satuan_asal_label') ?: 'Unit');
                                        $uHasil = (string) ($get('satuan_hasil_label') ?: $uAsal);
                                        $diffUnit = (string) ($get('satuan_asal_id') ?? '') !== (string) ($get('satuan_hasil_id') ?? '')
                                            && strtolower($uAsal) !== strtolower($uHasil);

                                        if ($diffUnit && $asal > 0 && $bagus > 0) {
                                            $ratio = number_format($bagus / $asal, 2, ',', '.');

                                            return "Konversi ≈ {$ratio} {$uHasil} / {$uAsal} · Masuk stok barang bagus";
                                        }

                                        if (! $diffUnit && $asal > 0 && $bagus > 0 && $bagus < $asal) {
                                            $selisih = number_format($asal - $bagus, 0, ',', '.');

                                            return "Susut {$selisih} {$uHasil} dari bahan asal · Masuk stok barang bagus";
                                        }

                                        return 'Jumlah barang bagus yang masuk ke stok gudang';
                                    }),

                                TextInput::make('qty_waste')
                                    ->label('Waste / Rusak Vendor')
                                    ->quantityMask(0)
                                    ->default(0)
                                    ->suffix(fn (Get $get): string => (string) ($get('satuan_hasil_label') ?: $get('satuan_asal_label') ?: 'Unit'))
                                    ->helperText('Tercatat untuk evaluasi vendor (tidak masuk stok)'),
                            ])
                            ->columns(3),
                    ]),

                Section::make('Penandatangan PDF (Opsional)')
                    ->description('Nama Supervisor / Admin Mainstore untuk kolom tanda tangan bukti penerimaan.')
                    ->collapsed()
                    ->schema([
                        TextInput::make('supervisor')
                            ->label('Supervisor')
                            ->datalist(fn () => Karyawan::latest('id')->pluck('nama')->all())
                            ->placeholder('Opsional'),

                        TextInput::make('admin_mainstore')
                            ->label('Admin Mainstore')
                            ->datalist(fn () => Karyawan::latest('id')->pluck('nama')->all())
                            ->placeholder('Opsional'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function getNavigationLabel(): string
    {
        return 'Subcount In';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('no_subcount')
                    ->label('No. Subcount In')
                    ->badge()
                    ->color('primary')
                    ->searchable()
                    ->copyable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('resolved_tax_type')
                    ->label('Pajak')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => TaxType::label($state))
                    ->color(fn (?string $state): string => TaxType::badgeColor($state)),

                Tables\Columns\TextColumn::make('tanggal_subcount')
                    ->label('Tgl Terima')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('subcount_out_no')
                    ->label('No. SJ Subcount Out')
                    ->badge()
                    ->color('info')
                    ->getStateUsing(fn (SubcountIn $record): string => $record->resolved_subcount_out?->surat_jalan_subcount ?? '-')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('subcountOut', fn (Builder $q) => $q->where('surat_jalan_subcount', 'like', "%{$search}%"))
                            ->orWhereHas('items.subcountOut', fn (Builder $q) => $q->where('surat_jalan_subcount', 'like', "%{$search}%"));
                    }),

                Tables\Columns\TextColumn::make('vendor_name')
                    ->label('Vendor Subcount')
                    ->weight('medium')
                    ->getStateUsing(fn (SubcountIn $record): string => $record->resolved_supplier?->nama_supplier ?? '-')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('supplier', fn (Builder $q) => $q->where('nama_supplier', 'like', "%{$search}%"))
                            ->orWhereHas('subcountOut.supplier', fn (Builder $q) => $q->where('nama_supplier', 'like', "%{$search}%"));
                    }),

                Tables\Columns\TextColumn::make('surat_jalan_pengiriman')
                    ->label('No. SJ Vendor')
                    ->searchable(),

                Tables\Columns\TextColumn::make('items_count')
                    ->label('Item')
                    ->counts('items')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('total_qty')
                    ->label('Hasil Diterima')
                    ->getStateUsing(function (SubcountIn $record): string {
                        $qty = (float) $record->items->sum('qty_diterima');
                        $units = $record->items->map(fn ($i) => $i->satuanHasil?->nama_satuan ?? $i->itemHasil?->satuan?->nama_satuan)->filter()->unique()->values();
                        $unitSuffix = $units->count() === 1 ? ' ' . $units->first() : '';

                        return number_format($qty, 0, ',', '.') . $unitSuffix;
                    })
                    ->description(function (SubcountIn $record): ?string {
                        $waste = (float) $record->items->sum('qty_waste');

                        return $waste > 0 ? 'Waste: ' . number_format($waste, 0, ',', '.') : null;
                    })
                    ->badge()
                    ->color('success')
                    ->alignRight(),

                Tables\Columns\TextColumn::make('status_tagihan')
                    ->label('Status Tagihan')
                    ->badge()
                    ->getStateUsing(fn (SubcountIn $record): string => $record->poBilling
                        ? 'Ditagih (' . $record->poBilling->status . ')'
                        : 'Belum Ditagih')
                    ->color(fn (SubcountIn $record): string => match ($record->poBilling?->status) {
                        'Paid'    => 'success',
                        'Partial' => 'info',
                        'Unpaid'  => 'primary',
                        default   => 'warning',
                    }),

                Tables\Columns\TextColumn::make('admin_produksi')
                    ->label('PIC')
                    ->searchable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('tax_type')
                    ->label('Status Pajak')
                    ->options(TaxType::shortOptions()),

                Tables\Filters\SelectFilter::make('supplier_id')
                    ->label('Vendor Subcount')
                    ->options(fn () => \App\Support\AppCache::subcountVendorOptions())
                    ->searchable()
                    ->preload()
                    ->query(function (Builder $query, array $data): Builder {
                        if (blank($data['value'] ?? null)) {
                            return $query;
                        }

                        $supplierId = (int) $data['value'];

                        return $query->where(function (Builder $q) use ($supplierId) {
                            $q->where('supplier_id', $supplierId)
                                ->orWhereHas('subcountOut', fn (Builder $oq) => $oq->where('supplier_id', $supplierId));
                        });
                    }),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('buat_tagihan')
                        ->label('Buat Tagihan Vendor')
                        ->icon('heroicon-o-document-currency-dollar')
                        ->color('warning')
                        ->visible(fn (SubcountIn $record): bool => $record->poBilling === null)
                        ->url(fn (SubcountIn $record): string => PoBillingResource::getUrl('create', [
                            'source_type'    => \App\Models\PoBilling::SOURCE_SUBCOUNT_IN,
                            'subcount_in_id' => $record->id,
                        ])),
                    Tables\Actions\Action::make('lihat_tagihan')
                        ->label('Lihat Tagihan Vendor')
                        ->icon('heroicon-o-document-check')
                        ->color('success')
                        ->visible(fn (SubcountIn $record): bool => $record->poBilling !== null)
                        ->url(fn (SubcountIn $record): string => PoBillingResource::getUrl('view', [
                            'record' => $record->poBilling->id,
                        ])),
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\Action::make('preview_pdf')
                        ->label('Preview PDF')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->url(fn ($record) => route('subcount-in.preview', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn ($record) => route('subcount-in.download', $record)),
                    Tables\Actions\DeleteAction::make()
                        ->hidden(fn (SubcountIn $record): bool => ! app(SubcontractService::class)->canDeleteSubcountIn($record))
                        ->using(fn ($record) => app(SubcontractService::class)->deleteSubcountIn($record)),
                ])
                    ->label('Aksi')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('sm')
                    ->color('primary')
                    ->button(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'subcountOut.supplier',
            'supplier',
            'items.subcountOut.supplier',
            'items.satuanHasil',
            'items.itemHasil.satuan',
            'poBilling.payments',
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListSubcountIns::route('/'),
            'create' => Pages\CreateSubcountIn::route('/create'),
            'edit'   => Pages\EditSubcountIn::route('/{record}/edit'),
        ];
    }
}
