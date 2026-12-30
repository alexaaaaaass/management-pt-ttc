<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\FinishGoodItemResource\Pages;
use App\Models\Customer;
use App\Models\FinishGoodItem;
use App\Models\FinishGoodItemMaterial;
use App\Models\MasterItem;
use App\Models\MasterSatuan;
use App\Support\MoneyHelper;
use App\Support\TaxType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\TextColumn;
use Filament\Resources\Resource;
use Filament\Forms\Components\{
    Wizard, Section, Grid, Select, TextInput, Textarea, Repeater, Placeholder, Hidden, Toggle
};
use App\Models\TypeItem;
use Filament\Tables\Actions\ActionGroup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;


class FinishGoodItemResource extends Resource
{
    protected static ?string $model = FinishGoodItem::class;
    protected static ?string $navigationGroup = 'Marketing';
    protected static ?int $navigationSort = 3;
    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

    /**
     * Bangun daftar opsi material BOM yang sadar jalur pajak (PPN / NPN):
     * item yang sudah memiliki stok tersedia di kolam pajak terpilih diurutkan di atas.
     *
     * @return array<int, string>
     */
    public static function bomMaterialOptions(string $taxType, bool $onlyInStock = false, ?int $alwaysIncludeId = null): array
    {
        $normalizedTax = TaxType::normalize($taxType);
        $taxLabel = TaxType::label($normalizedTax);

        $items = MasterItem::with(['satuan', 'stocks'])
            ->whereDoesntHave('materialPlate')
            ->orderBy('nama_master_item')
            ->get();

        $stocked = [];
        $unstocked = [];

        foreach ($items as $item) {
            $stock = $item->getStockForTaxType($normalizedTax);
            $available = (float) ($stock?->available ?? 0);
            $satuan = $item->satuan?->nama_satuan ?? 'unit';

            if ($onlyInStock && $available <= 0 && (int) $item->id !== (int) $alwaysIncludeId) {
                continue;
            }

            if ($available > 0) {
                $fmt = rtrim(rtrim(number_format($available, 2, ',', '.'), '0'), ',');
                $stocked[$item->id] = "{$item->nama_master_item} (Stok {$taxLabel}: {$fmt} {$satuan})";
            } else {
                $unstocked[$item->id] = "{$item->nama_master_item} (Stok {$taxLabel} Kosong · Perlu Purchase)";
            }
        }

        return $stocked + $unstocked;
    }

public static function form(Form $form): Form
{
    return $form
        ->schema([
            Wizard::make([

                // Tahap 1: Data Customer & Identitas Produk
                Wizard\Step::make('Data Customer & Identitas')
                    ->icon('heroicon-o-identification')
                    ->description('Customer, jalur pajak, tipe item, dan kode produk')
                    ->schema([
                        Grid::make(3)->schema([
                            Hidden::make('kode_prefix'),

                            Select::make('customer_id')
                                ->relationship('customer', 'nama_customer')
                                ->searchable()
                                ->preload()
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set): void {
                                    if (! $state) {
                                        return;
                                    }
                                    $custTax = Customer::whereKey($state)->value('default_tax_type');
                                    if ($custTax) {
                                        $set('tax_type', TaxType::normalize($custTax));
                                    }
                                })
                                ->required(),

                            Select::make('tax_type')
                                ->label('Jalur Pajak')
                                ->options(TaxType::shortOptions())
                                ->default(TaxType::PPN)
                                ->native(false)
                                ->live()
                                ->required()
                                ->helperText('Menentukan kolam stok bahan baku (PPN / NPN) pada BOM dan Finish Good Stock.'),

                            Select::make('type_item_id')
                                ->label('Type Item')
                                ->relationship('typeItem', 'nama_type_item')
                                ->preload()
                                ->reactive()
                                ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                    $type = TypeItem::find($state);

                                    if ($type) {
                                        $set('kode_prefix', $type->kode_type_item);

                                        $suffix = $get('kode_suffix');

                                        $set(
                                            'kode_material_produk',
                                            $suffix
                                                ? $type->kode_type_item . '-' . $suffix
                                                : $type->kode_type_item
                                        );
                                    }
                                })
                                ->required(),

                            TextInput::make('kode_suffix')
                                ->label('Kode Tambahan')
                                ->placeholder('Contoh: 001, A')
                                ->reactive()
                                ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                    $prefix = $get('kode_prefix');

                                    if ($prefix) {
                                        $set('kode_material_produk', $prefix . '-' . $state);
                                    } else {
                                        $set('kode_material_produk', $state);
                                    }
                                }),

                            TextInput::make('kode_material_produk')
                                ->label('Kode Material Produk')
                                ->readOnly()
                                ->required(),

                            TextInput::make('nama_barang')
                                ->label('Nama Barang')
                                ->placeholder('Nama lengkap produk kemasan')
                                ->columnSpan(['lg' => 2])
                                ->required(),

                            Select::make('satuan_id')
                                ->label('Satuan')
                                ->relationship('satuan', 'nama_satuan')
                                ->preload()
                                ->required(),

                            TextInput::make('kode_barcode')
                                ->label('Kode Barcode')
                                ->placeholder('Barcode produk jika ada'),

                            TextInput::make('pc_number')
                                ->label('PC Number')
                                ->placeholder('Nomor PC'),
                        ]),
                    ]),

                // Tahap 2: Karakteristik & Finishing
                Wizard\Step::make('Karakteristik Kemasan')
                    ->icon('heroicon-o-cube')
                    ->description('Jenis, warna, komponen, dan finishing')
                    ->schema([
                        Grid::make(2)->schema([
                            TextInput::make('jenis')
                                ->label('Jenis (Rokok/Produk)')
                                ->placeholder('Contoh: SKM, SKT, SPM'),

                            TextInput::make('komponen')
                                ->label('Komponen')
                                ->placeholder('Contoh: Etiket, Inner Frame'),

                            TextInput::make('isi')
                                ->label('Isi (Batang/Pack)')
                                ->placeholder('Contoh: 20, 16, 12'),

                            TextInput::make('warna')
                                ->label('Warna Cetak')
                                ->placeholder('Contoh: 5 Warna, 4+1'),

                            TextInput::make('finishing')
                                ->label('Proses Finishing')
                                ->placeholder('Contoh: Spot UV, Cutting, Emboss, Foil')
                                ->columnSpanFull(),

                            Textarea::make('deskripsi')
                                ->label('Deskripsi / Catatan Khusus')
                                ->placeholder('Catatan teknis atau deskripsi produk')
                                ->rows(3)
                                ->columnSpanFull(),
                        ]),
                    ]),

                // Tahap 3: Bill of Materials (BOM)
                Wizard\Step::make('Bill of Materials (BOM)')
                    ->icon('heroicon-o-queue-list')
                    ->description('Daftar kebutuhan material riil per etiket')
                    ->schema([
                        Placeholder::make('bom_summary_panel')
                            ->hiddenLabel()
                            ->content(function (Get $get): HtmlString {
                                $rows = $get('materials');
                                $rows = is_array($rows) ? $rows : [];

                                $itemIds = collect($rows)
                                    ->pluck('master_item_id')
                                    ->filter()
                                    ->unique()
                                    ->values()
                                    ->all();

                                $itemsMap = ! empty($itemIds)
                                    ? MasterItem::with(['satuan', 'stocks'])->whereIn('id', $itemIds)->get()->keyBy('id')
                                    : collect();

                                $satuanIds = collect($rows)->pluck('satuan_id')->filter()->unique()->values()->all();
                                $satuansMap = ! empty($satuanIds)
                                    ? MasterSatuan::whereIn('id', $satuanIds)->pluck('nama_satuan', 'id')
                                    : collect();

                                $activeTax = TaxType::normalize($get('tax_type'));
                                $activeTaxLabel = TaxType::label($activeTax);
                                $taxBadgeStyle = $activeTax === TaxType::NON_PPN
                                    ? 'background: rgba(245,158,11,0.16); color: #d97706;'
                                    : 'background: rgba(37,99,235,0.14); color: #2563eb;';

                                $totalRows = count($rows);
                                $missingQtyCount = 0;
                                $zeroTaxStockCount = 0;
                                $costPerUnit = 0.0;
                                $bases = [];

                                foreach ($rows as $row) {
                                    $qty = (float) ($row['qty'] ?? 0);
                                    $basisRow = max(1, (int) ($row['basis_qty'] ?? 1));
                                    $bases[] = $basisRow;
                                    $waste = max(0.0, (float) ($row['waste'] ?? 0));
                                    $grossPerUnit = $qty * (1.0 + ($waste / 100.0));

                                    if ($qty <= 0) {
                                        $missingQtyCount++;
                                    }

                                    $itemId = $row['master_item_id'] ?? null;
                                    $item = $itemId ? $itemsMap->get($itemId) : null;
                                    if ($item) {
                                        $availInPool = (float) ($item->getStockForTaxType($activeTax)?->available ?? 0);
                                        if ($availInPool <= 0) {
                                            $zeroTaxStockCount++;
                                        }
                                    }

                                    $price = $item ? (float) $item->resolved_hpp_price : 0.0;
                                    $bomUnitName = ! empty($row['satuan_id'])
                                        ? ($satuansMap->get($row['satuan_id']) ?? $item?->satuan?->nama_satuan)
                                        : $item?->satuan?->nama_satuan;
                                    $factor = FinishGoodItemMaterial::resolveUnitConversionFactor(
                                        $bomUnitName,
                                        $item?->satuan?->nama_satuan
                                    );
                                    $costPerUnit += $grossPerUnit * $factor * $price;
                                }

                                $uniqueBases = array_values(array_unique($bases));
                                $displayBasis = count($uniqueBases) === 1 ? $uniqueBases[0] : 1;
                                $displayBasisLabel = number_format($displayBasis, 0, ',', '.') . ' Etiket';
                                $costForBasis = $costPerUnit * $displayBasis;

                                $formattedCost = match (true) {
                                    $costForBasis > 0 && $costForBasis < 1 => rtrim(rtrim(number_format($costForBasis, 4, ',', '.'), '0'), ','),
                                    $displayBasis === 1 && $costForBasis > 0 => MoneyHelper::format($costForBasis, 2) ?? '0',
                                    default => MoneyHelper::format($costForBasis, 0) ?? '0',
                                };

                                if ($totalRows === 0) {
                                    $badgeStyle = 'background: rgba(148,163,184,0.16); color: #64748b;';
                                    $badgeText = 'Belum Ada Material';
                                } elseif ($missingQtyCount > 0) {
                                    $badgeStyle = 'background: rgba(245,158,11,0.16); color: #d97706;';
                                    $badgeText = $missingQtyCount . ' Qty Belum Diisi';
                                } else {
                                    $badgeStyle = 'background: rgba(16,185,129,0.16); color: #059669;';
                                    $badgeText = 'BOM Lengkap';
                                }

                                $stockBadgeTop = $zeroTaxStockCount > 0
                                    ? '<span style="background: rgba(239,68,68,0.14); color: #ef4444; border: 1px solid rgba(239,68,68,0.3); padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 600;">' . $zeroTaxStockCount . ' Stok ' . e($activeTaxLabel) . ' Kosong &middot; Perlu Purchase</span>'
                                    : '';

                                return new HtmlString(
                                    '<div style="border: 1px solid rgba(148,163,184,0.25); border-radius: 10px; padding: 12px 16px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; font-variant-numeric: tabular-nums;">'
                                    . '<div>'
                                    . '<div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">'
                                    . '<span style="font-size: 13px; font-weight: 600;">Ringkasan BOM (' . $totalRows . ' Material)</span>'
                                    . '<span style="' . $taxBadgeStyle . ' padding: 2px 9px; border-radius: 999px; font-size: 11px; font-weight: 600;">Jalur ' . e($activeTaxLabel) . '</span>'
                                    . $stockBadgeTop
                                    . '</div>'
                                    . '</div>'
                                    . '<div style="display: flex; align-items: center; gap: 16px; flex-wrap: wrap;">'
                                    . '<div style="text-align: right;">'
                                    . '<div style="font-size: 11px; opacity: 0.7;">Est. Biaya BOM / ' . $displayBasisLabel . '</div>'
                                    . '<div style="font-size: 13px; font-weight: 600;">Rp ' . $formattedCost . '</div>'
                                    . '</div>'
                                    . '<span style="' . $badgeStyle . ' padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 600;">' . $badgeText . '</span>'
                                    . '</div>'
                                    . '</div>'
                                );
                            })
                            ->columnSpanFull(),

                        Toggle::make('filter_bom_by_tax_stock')
                            ->label(fn (Get $get) => 'Hanya tampilkan material yang sudah berstok ' . TaxType::label($get('tax_type')))
                            ->default(false)
                            ->dehydrated(false)
                            ->live(),

                        Repeater::make('materials')
                            ->label('Daftar Material')
                            ->relationship()
                            ->collapsible()
                            ->collapsed(false)
                            ->itemLabel(function (array $state): string {
                                $nama = 'Material Baru';
                                $satuan = '';
                                if (! empty($state['master_item_id'])) {
                                    $item = MasterItem::with('satuan')->find($state['master_item_id']);
                                    $nama = $item?->nama_master_item ?? 'Material';
                                    $satuan = $item?->satuan?->nama_satuan ?? '';
                                }
                                if (! empty($state['satuan_id'])) {
                                    $customSatuan = MasterSatuan::whereKey($state['satuan_id'])->value('nama_satuan');
                                    if ($customSatuan) {
                                        $satuan = $customSatuan;
                                    }
                                }

                                $qty = (float) ($state['qty'] ?? 0);
                                $qtyLabel = $qty > 0
                                    ? FinishGoodItemMaterial::formatPrecisionQty($qty) . ($satuan !== '' ? " {$satuan}/pcs" : '/pcs')
                                    : 'Qty belum diisi';

                                $paperTag = ! empty($state['is_kertas_utama']) ? ' [Kertas Utama]' : '';

                                return "{$nama}{$paperTag} ({$qtyLabel})";
                            })
                            ->schema([
                                Hidden::make('qty')
                                    ->default(0)
                                    ->dehydrated(true)
                                    ->dehydrateStateUsing(function ($state, Get $get): float {
                                        $basis = max(1, (int) ($get('basis_qty') ?: 1));
                                        $input = (float) ($get('qty_basis_input') ?? 0);
                                        if ($input > 0) {
                                            return round($input / $basis, 6);
                                        }

                                        return round((float) ($state ?? 0), 6);
                                    }),

                                Grid::make(3)->schema([
                                    Select::make('master_item_id')
                                        ->label('Material')
                                        ->options(fn (Get $get): array => static::bomMaterialOptions(
                                            taxType: TaxType::normalize($get('../../tax_type')),
                                            onlyInStock: (bool) ($get('../../filter_bom_by_tax_stock') ?? false),
                                            alwaysIncludeId: filled($get('master_item_id')) ? (int) $get('master_item_id') : null,
                                        ))
                                        ->searchable()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Set $set): void {
                                            if (! $state) {
                                                return;
                                            }
                                            $item = MasterItem::find($state);
                                            $set('is_kertas_utama', FinishGoodItemMaterial::detectMainPaper($item));
                                            if ($item?->satuan_id) {
                                                $set('satuan_id', $item->satuan_id);
                                            }
                                        })
                                        ->required(),

                                    Select::make('departemen_id')
                                        ->label('Departemen')
                                        ->relationship('departemen', 'nama_departemen')
                                        ->preload(),

                                    TextInput::make('waste')
                                        ->label('Waste (%)')
                                        ->numeric()
                                        ->suffix('%')
                                        ->minValue(0)
                                        ->default(0)
                                        ->live(onBlur: true),
                                ]),

                                Grid::make(3)->schema([
                                    Select::make('basis_qty')
                                        ->label('Basis Takaran')
                                        ->options([
                                            1 => 'Per 1 Etiket',
                                            1000 => 'Per 1.000 Etiket',
                                            10000 => 'Per 10.000 Etiket',
                                        ])
                                        ->default(1)
                                        ->native(false)
                                        ->live()
                                        ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                            $basis = max(1, (int) ($state ?: 1));
                                            $input = (float) ($get('qty_basis_input') ?? 0);
                                            if ($input > 0) {
                                                $set('qty', round($input / $basis, 6));
                                            }
                                        }),

                                    TextInput::make('qty_basis_input')
                                        ->label(fn (Get $get) => match ((int) ($get('basis_qty') ?? 1)) {
                                            1000 => 'Qty Kebutuhan per 1.000 Etiket',
                                            10000 => 'Qty Kebutuhan per 10.000 Etiket',
                                            default => 'Qty Kebutuhan per 1 Etiket',
                                        })
                                        ->numeric()
                                        ->step('0.000001')
                                        ->required()
                                        ->gt(0)
                                        ->minValue(0.000001)
                                        ->dehydrated(false)
                                        ->live(onBlur: true)
                                        ->afterStateHydrated(function (TextInput $component, Get $get): void {
                                            $qty = (float) ($get('qty') ?? 0);
                                            $basis = max(1, (int) ($get('basis_qty') ?? 1));
                                            if ($qty > 0) {
                                                $val = round($qty * $basis, 6);
                                                $component->state(rtrim(rtrim(number_format($val, 6, '.', ''), '0'), '.'));
                                            }
                                        })
                                        ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                            $basis = max(1, (int) ($get('basis_qty') ?: 1));
                                            $input = (float) ($state ?? 0);
                                            $set('qty', $input > 0 ? round($input / $basis, 6) : 0);
                                        })
                                        ->placeholder(fn (Get $get) => (int) ($get('basis_qty') ?? 1) > 1 ? 'Contoh: 0.45' : 'Contoh: 0.0025')
                                        ->validationMessages([
                                            'gt' => 'Qty kebutuhan wajib lebih besar dari 0.',
                                            'required' => 'Qty kebutuhan wajib diisi.',
                                        ])
                                        ->helperText(function (Get $get): ?string {
                                            $basis = (int) ($get('basis_qty') ?? 1);
                                            $qty = (float) ($get('qty') ?? 0);
                                            if ($basis > 1 && $qty > 0) {
                                                return '= ' . FinishGoodItemMaterial::formatPrecisionQty($qty) . ' per 1 etiket';
                                            }

                                            return null;
                                        }),

                                    Select::make('satuan_id')
                                        ->label('Satuan Takaran')
                                        ->relationship('satuan', 'nama_satuan')
                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->live()
                                        ->afterStateHydrated(function (Select $component, $state, Get $get): void {
                                            if (! filled($state) && filled($get('master_item_id'))) {
                                                $defaultSatuan = MasterItem::whereKey($get('master_item_id'))->value('satuan_id');
                                                if ($defaultSatuan) {
                                                    $component->state($defaultSatuan);
                                                }
                                            }
                                        })
                                        ->createOptionForm([
                                            TextInput::make('kode_satuan')
                                                ->label('Kode Satuan')
                                                ->placeholder('Contoh: GR, KG, ML, LTR')
                                                ->required()
                                                ->maxLength(20),
                                            TextInput::make('nama_satuan')
                                                ->label('Nama Satuan')
                                                ->placeholder('Contoh: Gram (g)')
                                                ->required()
                                                ->maxLength(100),
                                        ]),
                                ]),

                                Grid::make(3)->schema([
                                    TextInput::make('keterangan')
                                        ->label('Catatan (Opsional)')
                                        ->placeholder('Contoh: Tinta biru pantone 286C')
                                        ->columnSpan(2),

                                    Toggle::make('is_kertas_utama')
                                        ->label('Kertas Utama (via Flexo)')
                                        ->default(false)
                                        ->live()
                                        ->helperText('Aktifkan hanya untuk kertas utama.'),
                                ]),

                                Placeholder::make('row_cost_preview')
                                    ->hiddenLabel()
                                    ->content(function (Get $get): HtmlString {
                                        $itemId = $get('master_item_id');
                                        if (! $itemId) {
                                            return new HtmlString('');
                                        }

                                        $item = MasterItem::with(['satuan', 'stocks'])->find($itemId);
                                        if (! $item) {
                                            return new HtmlString('');
                                        }

                                        $activeTax = TaxType::normalize($get('../../tax_type'));
                                        $activeTaxLabel = TaxType::label($activeTax);
                                        $availPool = (float) ($item->getStockForTaxType($activeTax)?->available ?? 0);

                                        $qty = (float) ($get('qty') ?? 0);
                                        $basis = max(1, (int) ($get('basis_qty') ?? 1));
                                        $basisLabel = number_format($basis, 0, ',', '.') . ' Etiket';
                                        $waste = max(0.0, (float) ($get('waste') ?? 0));
                                        $stockSatuan = $item->satuan?->nama_satuan ?? 'unit';
                                        $bomSatuan = filled($get('satuan_id'))
                                            ? (MasterSatuan::whereKey($get('satuan_id'))->value('nama_satuan') ?? $stockSatuan)
                                            : $stockSatuan;

                                        $factor = FinishGoodItemMaterial::resolveUnitConversionFactor($bomSatuan, $stockSatuan);
                                        $price = $item->resolved_hpp_price;
                                        $grossForBasis = $qty * $basis * (1.0 + ($waste / 100.0));
                                        $grossForBasisStock = $grossForBasis * $factor;
                                        $costForBasis = $grossForBasisStock * $price;

                                        $priceText = $price > 0
                                            ? 'Rp ' . (MoneyHelper::format($price, 0) ?? '0') . '/' . e($stockSatuan)
                                            : 'Harga belum diset';

                                        $convNote = ($factor !== 1.0 && $grossForBasis > 0)
                                            ? ' (= ' . FinishGoodItemMaterial::formatPrecisionQty($grossForBasisStock) . ' ' . e($stockSatuan) . ')'
                                            : '';

                                        $costFmt = match (true) {
                                            $costForBasis > 0 && $costForBasis < 1 => rtrim(rtrim(number_format($costForBasis, 4, ',', '.'), '0'), ','),
                                            $basis === 1 && $costForBasis > 0 => MoneyHelper::format($costForBasis, 2) ?? '0',
                                            default => MoneyHelper::format($costForBasis, 0) ?? '0',
                                        };

                                        $stockBadge = $availPool > 0
                                            ? '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; background: rgba(16,185,129,0.14); color: #10b981;">Stok ' . e($activeTaxLabel) . ': ' . rtrim(rtrim(number_format($availPool, 2, ',', '.'), '0'), ',') . ' ' . e($stockSatuan) . '</span>'
                                            : '<span style="display: inline-flex; align-items: center; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 600; background: rgba(239,68,68,0.14); color: #ef4444; border: 1px solid rgba(239,68,68,0.3);">Stok ' . e($activeTaxLabel) . ' Kosong &middot; Perlu Purchase</span>';

                                        return new HtmlString(
                                            '<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 8px; font-size: 12px; font-variant-numeric: tabular-nums;">'
                                            . $stockBadge
                                            . '<span style="opacity: 0.82;">Harga Ref: <strong>' . $priceText . '</strong>'
                                            . ' &middot; Est. ' . $basisLabel . ' (+Waste): <strong>' . FinishGoodItemMaterial::formatPrecisionQty($grossForBasis) . ' ' . e($bomSatuan) . '</strong>'
                                            . $convNote
                                            . ($price > 0 ? ' (<strong>Rp ' . $costFmt . '</strong>)' : '')
                                            . '</span></div>'
                                        );
                                    }),
                            ])
                            ->addActionLabel('Tambah Bahan Baku (BOM)')
                            ->columns(1)
                            ->defaultItems(0),
                    ]),

            ])
            ->skippable()
            ->columnSpanFull(),
        ]);
}

public static function getNavigationLabel(): string
{
    return 'Finish Good Item';
}
   public static function table(Table $table): Table
{
    return $table
        ->defaultSort('created_at', 'desc')
        ->columns([
            TextColumn::make('kode_material_produk')
                ->searchable()
                ->sortable(),

            TextColumn::make('nama_barang')
                ->searchable()
                ->sortable(),

            TextColumn::make('customer.nama_customer')
                ->label('Customer')
                ->sortable(),

            TextColumn::make('tax_type')
                ->label('Pajak')
                ->badge()
                ->formatStateUsing(fn (?string $state): string => TaxType::label($state))
                ->color(fn (?string $state): string => TaxType::normalize($state) === TaxType::NON_PPN ? 'warning' : 'info')
                ->sortable(),

            TextColumn::make('typeItem.nama_type_item')
                ->label('Type'),

            TextColumn::make('satuan.nama_satuan')
                ->label('Satuan'),

            TextColumn::make('bom_status')
                ->label('Status BOM')
                ->badge()
                ->formatStateUsing(fn (string $state): string => match ($state) {
                    'complete' => 'BOM Lengkap',
                    'incomplete' => 'Qty Belum Lengkap',
                    default => 'Belum Ada BOM',
                })
                ->color(fn (string $state): string => match ($state) {
                    'complete' => 'success',
                    'incomplete' => 'warning',
                    default => 'danger',
                }),
        ])

        ->actions([
            ActionGroup::make([

                Tables\Actions\EditAction::make(),

                Tables\Actions\DeleteAction::make()
                    ->label('Cut Off')
                    ->icon('heroicon-o-archive-box')
                    ->color('warning')
                    ->visible(fn ($record) => !$record->trashed()),

                Tables\Actions\RestoreAction::make()
                    ->label('Restore')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('success')
                    ->visible(fn ($record) => $record->trashed()),

                Tables\Actions\ViewAction::make(),

            ])
            ->icon('heroicon-m-ellipsis-vertical')
            ->tooltip('Actions')
        ])

        ->bulkActions([
            Tables\Actions\DeleteBulkAction::make()
                ->label('Cut Off Selected'),

            Tables\Actions\RestoreBulkAction::make()
                ->label('Restore Selected'),
        ])

        ->filters([
            Tables\Filters\SelectFilter::make('tax_type')
                ->label('Jalur Pajak')
                ->options(TaxType::shortOptions()),

            Tables\Filters\SelectFilter::make('bom_status')
                ->label('Status BOM')
                ->options([
                    'complete' => 'BOM Lengkap (Qty > 0)',
                    'incomplete' => 'Qty Belum Lengkap (Ada 0)',
                    'empty' => 'Belum Ada BOM',
                ])
                ->query(function (Builder $query, array $data): Builder {
                    return match ($data['value'] ?? null) {
                        'complete' => $query->whereHas('materials')
                            ->whereDoesntHave('materials', fn (Builder $q) => $q->where('qty', '<=', 0)),
                        'incomplete' => $query->whereHas('materials', fn (Builder $q) => $q->where('qty', '<=', 0)),
                        'empty' => $query->whereDoesntHave('materials'),
                        default => $query,
                    };
                }),

            Tables\Filters\TrashedFilter::make(),
        ]);
}

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer', 'typeItem', 'satuan', 'materials']);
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
            'index' => Pages\ListFinishGoodItems::route('/'),
            'create' => Pages\CreateFinishGoodItem::route('/create'),
            'edit' => Pages\EditFinishGoodItem::route('/{record}/edit'),
        ];
    }
}