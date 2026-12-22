<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PoBillingResource\Pages;
use App\Filament\Admin\Resources\PoBillingResource\RelationManagers;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Models\PenerimaanBarang;
use App\Models\PoBilling;
use App\Models\PurchaseOrder;
use App\Models\SubcountIn;
use App\Models\User;
use App\Services\Finance\PoBillingService;
use App\Support\AppCache;
use App\Support\Filament\FinanceBulkActions;
use App\Support\MoneyHelper;
use App\Support\TaxType;
use Filament\Forms;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Components\Actions\Action as InfolistAction;
use Filament\Infolists\Components\Grid as InfoGrid;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\Section as InfoSection;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class PoBillingResource extends Resource
{
    protected static ?string $model = PoBilling::class;
    protected static ?string $navigationGroup = 'Finance';
    protected static ?int $navigationSort = 2;
    protected static ?string $navigationIcon = 'heroicon-o-document-check';

    public static function hydrateSubcountInState(?int $subcountInId, Set $set, ?Get $get = null): void
    {
        if (! $subcountInId) {
            $set('subcount_out_id', null);
            $set('supplier_id', null);
            $set('supplier_name_display', null);
            $set('items', []);
            $set('total_barang', '0');
            $set('ppn', '0');
            $set('pph23', '0');
            $set('grand_total', '0');

            return;
        }

        $subcountIn = SubcountIn::with([
            'supplier',
            'subcountOut.supplier',
            'subcountOut.items',
            'items.spk.salesOrder',
            'items.finishGoodItem',
            'items.itemHasil',
            'items.itemAsal',
        ])->find($subcountInId);

        if (! $subcountIn) {
            return;
        }

        $draftItems = app(PoBillingService::class)->buildSubcountDraftItems($subcountIn);
        $keyedItems = [];
        $totalDpp = 0.0;

        foreach ($draftItems as $row) {
            $totalDpp += (float) ($row['subtotal'] ?? 0);
            $keyedItems[(string) Str::uuid()] = [
                'item_id'             => $row['item_id'],
                'subcount_in_item_id' => $row['subcount_in_item_id'],
                'spk_id'              => $row['spk_id'],
                'finish_good_item_id' => $row['finish_good_item_id'],
                'item_name'           => $row['item_name'],
                'qty'                 => MoneyHelper::format((float) $row['qty'], 2) ?? '0',
                'harga'               => MoneyHelper::format((float) $row['harga'], 2) ?? '0',
                'diskon'              => $row['diskon'] ?? 0,
                'subtotal'            => MoneyHelper::format((float) $row['subtotal'], 2) ?? '0',
            ];
        }

        $defaultSubcountPpn = TaxType::defaultPpnRate($subcountIn->resolved_tax_type);
        $ppnRate = $defaultSubcountPpn;
        $pph23Rate = $get ? (float) ($get('pph23_rate') ?? 2) : 2.0;
        $ongkir = $get ? (float) (MoneyHelper::clean($get('ongkir')) ?? 0) : 0.0;
        $dp = $get ? (float) (MoneyHelper::clean($get('dp')) ?? 0) : 0.0;

        $totalDpp = round($totalDpp, 2);
        $ppn = round($totalDpp * ($ppnRate / 100), 2);
        $pph23 = round($totalDpp * ($pph23Rate / 100), 2);
        $grandTotal = max(0.0, round($totalDpp + $ppn + $ongkir - $pph23 - $dp, 2));

        $set('penerimaan_barang_id', null);
        $set('purchase_order_id', null);
        $set('subcount_out_id', $subcountIn->resolved_subcount_out?->id);
        $set('supplier_id', $subcountIn->resolved_supplier?->id);
        $set('supplier_name_display', $subcountIn->resolved_supplier?->nama_supplier ?? '-');
        $set('items', $keyedItems);
        $set('ppn_rate', (string) ((int) $ppnRate));
        $set('total_barang', MoneyHelper::format($totalDpp, 2) ?? '0');
        $set('ppn', MoneyHelper::format($ppn, 2) ?? '0');
        $set('pph23', MoneyHelper::format($pph23, 2) ?? '0');
        $set('grand_total', MoneyHelper::format($grandTotal, 2) ?? '0');
    }

    /**
     * Daftar akun COA untuk posisi kredit Uang Muka / DP (dikelompokkan agar jelas antara offset vs potong langsung).
     *
     * @return array<string, array<int, string>>
     */
    protected static function dpSourceCoaOptions(?int $includeId = null): array
    {
        $advanceCoas = MasterCOA::query()
            ->where('status', 'aktif')
            ->where(function (Builder $q) {
                $q->where('kode_akun', 'like', '101.6%')
                    ->orWhere('nama_akun', 'like', '%UANG MUKA PEMBELIAN%');
            })
            ->orderBy('kode_akun')
            ->get(['id', 'kode_akun', 'nama_akun'])
            ->mapWithKeys(fn (MasterCOA $c): array => [$c->id => trim((string) $c->kode_akun) . ' - ' . $c->nama_akun])
            ->all();

        $cashBankCoas = MasterCOA::query()
            ->where('status', 'aktif')
            ->where(function (Builder $q) {
                $q->where('kode_akun', 'like', '101.0%')
                    ->orWhere('kode_akun', 'like', '101.1%')
                    ->orWhere('account_class', 'like', '%Cash%')
                    ->orWhere('account_class', 'like', '%Bank%');
            })
            ->where(function (Builder $q) {
                $q->where('posting', 'Yes')
                    ->orWhereNull('posting')
                    ->orWhere('posting', '');
            })
            ->orderBy('kode_akun')
            ->get(['id', 'kode_akun', 'nama_akun'])
            ->mapWithKeys(fn (MasterCOA $c): array => [$c->id => trim((string) $c->kode_akun) . ' - ' . $c->nama_akun])
            ->all();

        $groups = [];
        if (! empty($advanceCoas)) {
            $groups['Offset Uang Muka (Jika DP sudah dicatat di Bank/Kas Keluar)'] = $advanceCoas;
        }
        if (! empty($cashBankCoas)) {
            $groups['Potong Kas / Bank Langsung (Jika DP belum dicatat di Bank/Kas Keluar)'] = $cashBankCoas;
        }

        if ($includeId && ! isset($advanceCoas[$includeId]) && ! isset($cashBankCoas[$includeId])) {
            $current = MasterCOA::find($includeId);
            if ($current) {
                $groups['Akun Terpilih'] = [
                    $current->id => trim((string) $current->kode_akun) . ' - ' . $current->nama_akun,
                ];
            }
        }

        return $groups;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Wizard::make([

                    // ==========================================
                    // TAHAP 1: SUMBER & INFO TAGIHAN
                    // ==========================================
                    Wizard\Step::make('Sumber & Info Tagihan')
                        ->icon('heroicon-o-document-text')
                        ->description('Pilih sumber tagihan (LPB PO, Penerimaan Subcount In, atau Tagihan Vendor Jasa Non-PO)')
                        ->schema([
                            Forms\Components\Hidden::make('purchase_order_id')->dehydrated(),
                            Forms\Components\Hidden::make('subcount_out_id')->dehydrated(),
                            Forms\Components\Hidden::make('supplier_id')
                                ->visible(fn (Get $get) => ($get('source_type') ?: PoBilling::SOURCE_PO_LPB) !== PoBilling::SOURCE_VENDOR_JASA)
                                ->dehydrated(),

                            Radio::make('source_type')
                                ->label('Sumber Tagihan')
                                ->options(PoBilling::SOURCE_OPTIONS)
                                ->default(PoBilling::SOURCE_PO_LPB)
                                ->inline()
                                ->inlineLabel(false)
                                ->disabled(fn (string $operation) => $operation === 'edit')
                                ->dehydrated()
                                ->required()
                                ->live()
                                ->afterStateUpdated(function ($state, Set $set) {
                                    $set('penerimaan_barang_id', null);
                                    $set('purchase_order_id', null);
                                    $set('subcount_in_id', null);
                                    $set('subcount_out_id', null);
                                    $set('supplier_id', null);
                                    $set('coa_beban_id', null);
                                    $set('supplier_name_display', null);
                                    $set('total_barang', '0');
                                    $set('ppn', '0');
                                    $set('pph23', '0');
                                    $set('ongkir', '0');
                                    $set('dp', '0');
                                    $set('grand_total', '0');

                                    if ($state === PoBilling::SOURCE_VENDOR_JASA) {
                                        $set('ppn_rate', '0');
                                        $set('pph23_rate', '2');
                                        $set('items', [
                                            (string) Str::uuid() => [
                                                'item_id'             => null,
                                                'subcount_in_item_id' => null,
                                                'spk_id'              => null,
                                                'finish_good_item_id' => null,
                                                'item_name'           => '',
                                                'qty'                 => '1',
                                                'harga'               => '0',
                                                'diskon'              => 0,
                                                'subtotal'            => '0',
                                            ],
                                        ]);
                                    } elseif ($state === PoBilling::SOURCE_SUBCOUNT_IN) {
                                        $set('items', []);
                                        $set('ppn_rate', '0');
                                        $set('pph23_rate', '2');
                                    } else {
                                        $set('items', []);
                                        $set('ppn_rate', '11');
                                        $set('pph23_rate', '0');
                                    }
                                })
                                ->columnSpanFull(),

                            Grid::make(2)
                                ->schema([
                                    Select::make('penerimaan_barang_id')
                                        ->label('Penerimaan Barang (LPB)')
                                        ->options(function (?PoBilling $record) {
                                            return PenerimaanBarang::with(['purchaseOrder.supplier', 'purchaseOrder.purchaseRequest'])
                                                ->where(function ($query) use ($record) {
                                                    $query->whereDoesntHave('poBilling');
                                                    if ($record && $record->penerimaan_barang_id) {
                                                        $query->orWhere('id', $record->penerimaan_barang_id);
                                                    }
                                                })
                                                ->orderByDesc('created_at')
                                                ->orderByDesc('id')
                                                ->get()
                                                ->mapWithKeys(function ($item) {
                                                    $supplierName = $item->purchaseOrder?->supplier?->nama_supplier ?? 'Tanpa Supplier';
                                                    $poNo = $item->purchaseOrder?->no_po ?? '-';
                                                    $prNo = $item->purchaseOrder?->purchaseRequest?->nomor_pr;
                                                    $taxLabel = TaxType::label($item->resolved_tax_type);
                                                    $ref = $prNo ? "PO: {$poNo} | PR: {$prNo}" : "PO: {$poNo}";

                                                    return [
                                                        $item->id => "{$item->no_penerimaan} [{$taxLabel}] — {$supplierName} ({$ref})",
                                                    ];
                                                });
                                        })
                                        ->visible(fn (Get $get) => ($get('source_type') ?: PoBilling::SOURCE_PO_LPB) === PoBilling::SOURCE_PO_LPB)
                                        ->required(fn (Get $get) => ($get('source_type') ?: PoBilling::SOURCE_PO_LPB) === PoBilling::SOURCE_PO_LPB)
                                        ->disabled(fn (string $operation) => $operation === 'edit')
                                        ->dehydrated()
                                        ->searchable()
                                        ->preload()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Set $set) {
                                            $lpb = PenerimaanBarang::with([
                                                'items.purchaseOrderItem.item',
                                                'purchaseOrder.supplier',
                                            ])->find($state);

                                            if (! $lpb) {
                                                $set('supplier_name_display', null);
                                                $set('supplier_id', null);
                                                $set('purchase_order_id', null);

                                                return;
                                            }

                                            $items = [];
                                            $totalBarang = 0;

                                            foreach ($lpb->items as $item) {
                                                $harga = (float) (optional($item->purchaseOrderItem)->price ?? 0);
                                                $qty = (float) ($item->qty_terima ?? 0);
                                                $diskon = (float) (optional($item->purchaseOrderItem)->discount ?? 0);
                                                $subtotal = round(($qty * $harga) - (($qty * $harga) * $diskon / 100), 2);
                                                $totalBarang += $subtotal;

                                                $items[(string) Str::uuid()] = [
                                                    'item_id'             => optional($item->purchaseOrderItem)->item_id,
                                                    'subcount_in_item_id' => null,
                                                    'spk_id'              => null,
                                                    'finish_good_item_id' => null,
                                                    'item_name'           => optional(optional($item->purchaseOrderItem)->item)->nama_master_item ?? 'Item',
                                                    'qty'                 => MoneyHelper::format($qty, 2) ?? '0',
                                                    'harga'               => MoneyHelper::format($harga, 2) ?? '0',
                                                    'diskon'              => $diskon,
                                                    'subtotal'            => MoneyHelper::format($subtotal, 2) ?? '0',
                                                ];
                                            }

                                            $ppnRate = $lpb->resolved_tax_type === TaxType::NON_PPN
                                                ? 0.0
                                                : ($lpb->purchaseOrder && $lpb->purchaseOrder->ppn !== null
                                                    ? (float) $lpb->purchaseOrder->ppn
                                                    : 11.0);
                                            $ppn = round($totalBarang * ($ppnRate / 100), 2);
                                            $ongkir = (float) ($lpb->purchaseOrder?->ongkir ?? 0);
                                            $dp = (float) ($lpb->purchaseOrder?->dp ?? 0);
                                            $grandTotal = max(0.0, round($totalBarang + $ppn + $ongkir - $dp, 2));

                                            $set('subcount_in_id', null);
                                            $set('subcount_out_id', null);
                                            $set('items', $items);
                                            $set('purchase_order_id', $lpb->purchase_order_id);
                                            $set('supplier_id', optional($lpb->purchaseOrder)->supplier_id);
                                            $set('supplier_name_display', $lpb->purchaseOrder?->supplier?->nama_supplier ?? '-');
                                            $set('ppn_rate', (string) ((int) $ppnRate));
                                            $set('pph23_rate', '0');
                                            $set('pph23', '0');
                                            $set('total_barang', MoneyHelper::format($totalBarang, 2) ?? '0');
                                            $set('ppn', MoneyHelper::format($ppn, 2) ?? '0');
                                            $set('ongkir', MoneyHelper::format($ongkir, 2) ?? '0');
                                            $set('dp', MoneyHelper::format($dp, 2) ?? '0');
                                            $set('grand_total', MoneyHelper::format($grandTotal, 2) ?? '0');
                                        }),

                                    Select::make('subcount_in_id')
                                        ->label('Penerimaan Subcount (Subcount In)')
                                        ->placeholder('Pilih dokumen Subcount In yang belum ditagihkan...')
                                        ->options(function (?PoBilling $record) {
                                            return SubcountIn::with(['supplier', 'subcountOut.supplier', 'items'])
                                                ->where(function ($query) use ($record) {
                                                    $query->whereDoesntHave('poBilling');
                                                    if ($record && $record->subcount_in_id) {
                                                        $query->orWhere('id', $record->subcount_in_id);
                                                    }
                                                })
                                                ->orderByDesc('created_at')
                                                ->orderByDesc('id')
                                                ->get()
                                                ->mapWithKeys(function (SubcountIn $in) {
                                                    $vendor = $in->resolved_supplier?->nama_supplier ?? 'Tanpa Vendor';
                                                    $out = $in->resolved_subcount_out;
                                                    $proses = $out?->jenis_proses ? " · {$out->jenis_proses_label}" : '';
                                                    $qty = number_format((float) $in->items->sum('qty_diterima'), 0, ',', '.');
                                                    $taxLabel = TaxType::label($in->resolved_tax_type);

                                                    return [
                                                        $in->id => "{$in->no_subcount} [{$taxLabel}] — {$vendor}{$proses} (Qty: {$qty})",
                                                    ];
                                                });
                                        })
                                        ->visible(fn (Get $get) => $get('source_type') === PoBilling::SOURCE_SUBCOUNT_IN)
                                        ->required(fn (Get $get) => $get('source_type') === PoBilling::SOURCE_SUBCOUNT_IN)
                                        ->disabled(fn (string $operation) => $operation === 'edit')
                                        ->dehydrated()
                                        ->searchable()
                                        ->preload()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                            static::hydrateSubcountInState($state ? (int) $state : null, $set, $get);
                                        }),

                                    Select::make('supplier_id')
                                        ->label('Vendor Barang & Jasa / Supplier')
                                        ->placeholder('Pilih Vendor Barang & Jasa (atau klik + untuk tambah baru)...')
                                        ->options(function (?PoBilling $record): array {
                                            $opts = AppCache::financeVendorOptions();
                                            if ($record?->supplier_id && ! array_key_exists($record->supplier_id, $opts)) {
                                                $s = MasterSupplier::find($record->supplier_id);
                                                if ($s) {
                                                    $opts[$s->id] = $s->display_label;
                                                }
                                            }

                                            return $opts;
                                        })
                                        ->visible(fn (Get $get) => $get('source_type') === PoBilling::SOURCE_VENDOR_JASA)
                                        ->required(fn (Get $get) => $get('source_type') === PoBilling::SOURCE_VENDOR_JASA)
                                        ->searchable()
                                        ->preload()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Set $set, Get $get): void {
                                            if (! $state) {
                                                return;
                                            }
                                            $vendor = MasterSupplier::find($state);
                                            if (! $vendor) {
                                                return;
                                            }
                                            if ($vendor->default_coa_beban_id && blank($get('coa_beban_id'))) {
                                                $set('coa_beban_id', $vendor->default_coa_beban_id);
                                            }
                                            $set('ppn_rate', $vendor->is_pkp ? '11' : '0');
                                            $pphRate = in_array((int) round((float) $vendor->default_pph23_rate), [0, 2, 4], true)
                                                ? (string) ((int) round((float) $vendor->default_pph23_rate))
                                                : '0';
                                            $set('pph23_rate', $pphRate);
                                            if (($vendor->termin_hari ?? 0) > 0 && filled($get('tanggal_transaksi'))) {
                                                $set('tanggal_jatuh_tempo', \Carbon\Carbon::parse($get('tanggal_transaksi'))->addDays((int) $vendor->termin_hari)->toDateString());
                                            }
                                            static::recalculateRootTotals($set, $get);
                                        })
                                        ->createOptionAction(fn (FormAction $action) => $action
                                            ->modalHeading('Tambah Vendor Barang & Jasa Baru')
                                            ->modalSubmitActionLabel('Simpan Vendor')
                                            ->modalWidth('lg'))
                                        ->createOptionForm(MasterSupplierResource::quickCreateOptionForm(MasterSupplier::KATEGORI_JASA))
                                        ->createOptionUsing(fn (array $data): int => MasterSupplierResource::quickCreateOptionUsing($data, MasterSupplier::KATEGORI_JASA)),

                                    Select::make('coa_beban_id')
                                        ->label('Akun COA Beban Jasa (Debit)')
                                        ->placeholder('Pilih akun biaya jasa (mis. 602.xxx / 502.xxx)...')
                                        ->options(fn () => MasterSupplierResource::coaBebanOptions())
                                        ->visible(fn (Get $get) => $get('source_type') === PoBilling::SOURCE_VENDOR_JASA)
                                        ->required(fn (Get $get) => $get('source_type') === PoBilling::SOURCE_VENDOR_JASA)
                                        ->searchable()
                                        ->preload(),

                                    TextInput::make('supplier_name_display')
                                        ->label('Supplier / Vendor Tertagih')
                                        ->placeholder('Otomatis terisi dari LPB / Subcount In')
                                        ->visible(fn (Get $get) => ($get('source_type') ?: PoBilling::SOURCE_PO_LPB) !== PoBilling::SOURCE_VENDOR_JASA)
                                        ->disabled()
                                        ->dehydrated(false),

                                    Select::make('karyawan_id')
                                        ->label('Karyawan Penanggung Jawab')
                                        ->options(fn () => User::query()->orderBy('name')->pluck('name', 'id'))
                                        ->searchable()
                                        ->preload(),

                                    TextInput::make('invoice_vendor')
                                        ->label('No Invoice Vendor / Tagihan')
                                        ->placeholder('Contoh: INV-SUP-2026/09 atau INV-MAKLON-001'),
                                ]),

                            Grid::make(3)
                                ->schema([
                                    TextInput::make('periode')
                                        ->label('Periode Tahun')
                                        ->default(now()->year),

                                    DatePicker::make('tanggal_transaksi')
                                        ->label('Tanggal Transaksi')
                                        ->default(now())
                                        ->required(),

                                    DatePicker::make('tanggal_jatuh_tempo')
                                        ->label('Tanggal Jatuh Tempo')
                                        ->default(now()->addDays(30)),
                                ]),

                            Textarea::make('keterangan')
                                ->label('Keterangan / Catatan Tagihan')
                                ->rows(2)
                                ->columnSpanFull(),

                            FileUpload::make('bukti_tagihan')
                                ->label('Lampiran Invoice / Nota / Faktur Vendor (Opsional)')
                                ->disk('public')
                                ->directory('po-billing-docs')
                                ->visibility('public')
                                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                                ->maxSize(5120)
                                ->imagePreviewHeight('150')
                                ->openable()
                                ->downloadable()
                                ->helperText('Unggah foto atau PDF tagihan/faktur pajak dari supplier/vendor (maks. 5 MB).')
                                ->columnSpanFull(),
                        ]),

                    // ==========================================
                    // TAHAP 2: RINCIAN ITEM & TOTAL PEMBAYARAN
                    // ==========================================
                    Wizard\Step::make('Rincian Item & Total Pembayaran')
                        ->icon('heroicon-o-calculator')
                        ->description('Verifikasi qty, harga satuan/jasa, PPN, potongan PPh 23, dan grand total netto')
                        ->schema([
                            Section::make(fn (Get $get): string => match ($get('source_type')) {
                                PoBilling::SOURCE_VENDOR_JASA  => 'Rincian Pekerjaan / Tagihan Jasa Vendor',
                                PoBilling::SOURCE_SUBCOUNT_IN  => 'Rincian Jasa Subcount (Subcount In)',
                                default                        => 'Item Details (LPB)',
                            })
                                ->schema([
                                    Repeater::make('items')
                                        ->defaultItems(0)
                                        ->collapsible()
                                        ->collapsed(false)
                                        ->cloneable(false)
                                        ->addable(fn (Get $get): bool => $get('source_type') === PoBilling::SOURCE_VENDOR_JASA)
                                        ->deletable(fn (Get $get): bool => $get('source_type') === PoBilling::SOURCE_VENDOR_JASA)
                                        ->addActionLabel('+ Tambah Baris Jasa')
                                        ->reorderable(false)
                                        ->itemLabel(fn (array $state): ?string => filled($state['item_name'] ?? null) ? $state['item_name'] : 'Rincian Item / Jasa')
                                        ->schema([
                                            Forms\Components\Hidden::make('item_id')->dehydrated(),
                                            Forms\Components\Hidden::make('subcount_in_item_id')->dehydrated(),
                                            Forms\Components\Hidden::make('spk_id')->dehydrated(),
                                            Forms\Components\Hidden::make('finish_good_item_id')->dehydrated(),
                                            Grid::make(5)
                                                ->schema([
                                                    TextInput::make('item_name')
                                                        ->label('Nama Item / Pekerjaan')
                                                        ->placeholder('Contoh: Servis Mesin Printing / Ekspedisi Bulanan')
                                                        ->disabled(fn (Get $get): bool => ($get('../../source_type') ?: PoBilling::SOURCE_PO_LPB) !== PoBilling::SOURCE_VENDOR_JASA)
                                                        ->required(fn (Get $get): bool => $get('../../source_type') === PoBilling::SOURCE_VENDOR_JASA)
                                                        ->dehydrated(),

                                                    TextInput::make('qty')
                                                        ->label(fn (Get $get): string => $get('../../source_type') === PoBilling::SOURCE_VENDOR_JASA ? 'Qty / Vol' : 'Qty Diterima')
                                                        ->quantityMask(2)
                                                        ->live(onBlur: true)
                                                        ->afterStateUpdated(fn (Set $set, Get $get) => static::recalculateItemRowAndTotals($set, $get)),

                                                    TextInput::make('harga')
                                                        ->label(fn (Get $get): string => in_array($get('../../source_type'), [PoBilling::SOURCE_SUBCOUNT_IN, PoBilling::SOURCE_VENDOR_JASA], true)
                                                            ? 'Harga Jasa / Satuan'
                                                            : 'Harga Satuan')
                                                        ->prefix('Rp')
                                                        ->currencyMask(2)
                                                        ->placeholder('0.00')
                                                        ->live(onBlur: true)
                                                        ->afterStateUpdated(fn (Set $set, Get $get) => static::recalculateItemRowAndTotals($set, $get)),

                                                    TextInput::make('diskon')
                                                        ->label('Diskon (%)')
                                                        ->numeric()
                                                        ->default(0)
                                                        ->suffix('%')
                                                        ->live(onBlur: true)
                                                        ->afterStateUpdated(fn (Set $set, Get $get) => static::recalculateItemRowAndTotals($set, $get)),

                                                    TextInput::make('subtotal')
                                                        ->label('Subtotal')
                                                        ->disabled()
                                                        ->dehydrated()
                                                        ->currencyMask(2)
                                                        ->prefix('Rp'),
                                                ]),
                                        ])
                                        ->columns(1),
                                ]),

                            Section::make('Rincian Total Tagihan Hutang')
                                ->schema([
                                    Grid::make(3)
                                        ->schema([
                                            TextInput::make('total_barang')
                                                ->label(fn (Get $get): string => match ($get('source_type')) {
                                                    PoBilling::SOURCE_VENDOR_JASA => 'Total Jasa Vendor (DPP)',
                                                    PoBilling::SOURCE_SUBCOUNT_IN => 'Total Jasa Subcount (DPP)',
                                                    default                       => 'Total Barang (DPP)',
                                                })
                                                ->prefix('Rp')
                                                ->currencyMask(2)
                                                ->disabled()
                                                ->dehydrated(),

                                            Select::make('ppn_rate')
                                                ->label('Tarif PPN')
                                                ->options([
                                                    '0'  => '0% (NPN)',
                                                    '11' => '11% (PPN)',
                                                ])
                                                ->default('11')
                                                ->disabled(fn (Get $get): bool => ($get('source_type') ?: PoBilling::SOURCE_PO_LPB) === PoBilling::SOURCE_PO_LPB)
                                                ->dehydrated()
                                                ->live()
                                                ->afterStateUpdated(fn (Set $set, Get $get) => static::recalculateRootTotals($set, $get)),

                                            TextInput::make('ppn')
                                                ->label('Nominal PPN')
                                                ->prefix('Rp')
                                                ->currencyMask(2)
                                                ->disabled()
                                                ->dehydrated(),

                                            Select::make('pph23_rate')
                                                ->label('Potongan PPh 23 (Jasa)')
                                                ->options([
                                                    '0' => '0% (Tanpa Potongan PPh 23)',
                                                    '2' => '2% (PPh 23 Jasa — Ber-NPWP)',
                                                    '4' => '4% (PPh 23 Jasa — Non-NPWP)',
                                                ])
                                                ->default('0')
                                                ->visible(fn (Get $get): bool => in_array($get('source_type'), [PoBilling::SOURCE_SUBCOUNT_IN, PoBilling::SOURCE_VENDOR_JASA], true) || (float) (MoneyHelper::clean($get('pph23')) ?? 0) > 0)
                                                ->dehydrated()
                                                ->live()
                                                ->afterStateUpdated(fn (Set $set, Get $get) => static::recalculateRootTotals($set, $get)),

                                            TextInput::make('pph23')
                                                ->label('Nominal PPh 23 (Dipotong)')
                                                ->prefix('Rp')
                                                ->currencyMask(2)
                                                ->default(0)
                                                ->helperText('Otomatis mengurangi hutang ke vendor & masuk ke Hutang PPh 23 (201.303)')
                                                ->visible(fn (Get $get): bool => in_array($get('source_type'), [PoBilling::SOURCE_SUBCOUNT_IN, PoBilling::SOURCE_VENDOR_JASA], true) || (float) (MoneyHelper::clean($get('pph23')) ?? 0) > 0)
                                                ->disabled()
                                                ->dehydrated(),

                                            TextInput::make('ongkir')
                                                ->label('Ongkos Kirim')
                                                ->prefix('Rp')
                                                ->currencyMask(2)
                                                ->default(0)
                                                ->live(onBlur: true)
                                                ->afterStateUpdated(fn (Set $set, Get $get) => static::recalculateRootTotals($set, $get)),

                                            TextInput::make('dp')
                                                ->label('Uang Muka / DP')
                                                ->prefix('Rp')
                                                ->currencyMask(2)
                                                ->default(0)
                                                ->helperText('Otomatis mengurangi tagihan netto')
                                                ->live(onBlur: true)
                                                ->afterStateUpdated(function ($state, Set $set, Get $get): void {
                                                    if ((float) (MoneyHelper::clean($state) ?? 0) <= 0) {
                                                        $set('coa_dp_id', null);
                                                        $set('bukti_dp', null);
                                                    }
                                                    static::recalculateRootTotals($set, $get);
                                                }),

                                            Select::make('coa_dp_id')
                                                ->label('Akun COA Sumber / Pos DP (Kredit)')
                                                ->placeholder('Pilih Uang Muka atau Kas/Bank...')
                                                ->options(fn ($state): array => static::dpSourceCoaOptions($state ? (int) $state : null))
                                                ->searchable()
                                                ->live()
                                                ->visible(fn (Get $get): bool => (float) (MoneyHelper::clean($get('dp')) ?? 0) > 0)
                                                ->required(fn (Get $get): bool => (float) (MoneyHelper::clean($get('dp')) ?? 0) > 0)
                                                ->helperText('Pilih 101.601/101.602 jika DP sudah diinput di Bank/Kas Keluar, atau pilih Kas/Bank untuk potong langsung.'),

                                            TextInput::make('grand_total')
                                                ->label('Grand Total Tagihan Netto (Hutang ke Vendor)')
                                                ->prefix('Rp')
                                                ->currencyMask(2)
                                                ->disabled()
                                                ->dehydrated(),
                                        ]),

                                    Forms\Components\Placeholder::make('kalkulasi_ringkasan')
                                        ->label('Rincian Perhitungan')
                                        ->content(function (Get $get): HtmlString {
                                            $dpp = (float) (MoneyHelper::clean($get('total_barang')) ?? 0);
                                            $ppn = (float) (MoneyHelper::clean($get('ppn')) ?? 0);
                                            $pph23 = (float) (MoneyHelper::clean($get('pph23')) ?? 0);
                                            $ongkir = (float) (MoneyHelper::clean($get('ongkir')) ?? 0);
                                            $dp = (float) (MoneyHelper::clean($get('dp')) ?? 0);
                                            $bruto = round($dpp + $ppn + $ongkir, 2);
                                            $netto = max(0.0, round($bruto - $pph23 - $dp, 2));

                                            $fmt = fn (float $n) => 'Rp ' . number_format($n, 0, ',', '.');

                                            $dpCoaLabel = '';
                                            if ($dp > 0 && filled($get('coa_dp_id'))) {
                                                $dpCoa = MasterCOA::find((int) $get('coa_dp_id'));
                                                if ($dpCoa) {
                                                    $dpCoaLabel = ' (' . e(trim((string) $dpCoa->kode_akun) . ' ' . $dpCoa->nama_akun) . ')';
                                                }
                                            }

                                            $pphPart = $pph23 > 0 ? ' − PPh 23 <strong>' . $fmt($pph23) . '</strong>' : '';
                                            $dpPart = $dp > 0 ? ' − DP <strong>' . $fmt($dp) . '</strong><span style="opacity:0.7;">' . $dpCoaLabel . '</span>' : '';

                                            return new HtmlString(
                                                '<div style="border-radius:0.5rem;border:1px solid rgba(148,163,184,0.22);padding:0.75rem 1rem;font-size:0.8125rem;line-height:1.65;font-variant-numeric:tabular-nums;">'
                                                . '<div style="opacity:0.85;">DPP <strong>' . $fmt($dpp) . '</strong> + PPN <strong>' . $fmt($ppn) . '</strong> + Ongkir <strong>' . $fmt($ongkir) . '</strong> = Total Bruto <strong>' . $fmt($bruto) . '</strong></div>'
                                                . '<div style="margin-top:0.2rem;">Total Bruto <strong>' . $fmt($bruto) . '</strong>' . $pphPart . $dpPart . ' = <strong style="font-size:0.875rem;">Tagihan Netto ' . $fmt($netto) . '</strong></div>'
                                                . '</div>'
                                            );
                                        })
                                        ->columnSpanFull(),

                                    FileUpload::make('bukti_dp')
                                        ->label('Bukti Transfer Uang Muka / DP (Opsional)')
                                        ->disk('public')
                                        ->directory('po-billing-dp')
                                        ->visibility('public')
                                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                                        ->maxSize(5120)
                                        ->imagePreviewHeight('150')
                                        ->openable()
                                        ->downloadable()
                                        ->visible(fn (Get $get): bool => (float) (MoneyHelper::clean($get('dp')) ?? 0) > 0)
                                        ->helperText('Unggah foto bukti transfer atau PDF pembayaran DP ke supplier/vendor (maks. 5 MB).')
                                        ->columnSpanFull(),
                                ]),
                        ]),
                ])
                    ->skippable()
                    ->columnSpanFull(),
            ]);
    }

    protected static function recalculateRootTotals(Set $set, Get $get): void
    {
        $items = $get('items') ?? [];
        $totalBarang = 0.0;
        foreach ($items as $item) {
            $iqty = (float) (MoneyHelper::clean($item['qty'] ?? 0) ?? 0);
            $iharga = (float) (MoneyHelper::clean($item['harga'] ?? 0) ?? 0);
            $idiskon = (float) ($item['diskon'] ?? 0);
            $totalBarang += round(($iqty * $iharga) - (($iqty * $iharga) * $idiskon / 100), 2);
        }
        $totalBarang = round($totalBarang, 2);

        $sourceType = $get('source_type') ?: PoBilling::SOURCE_PO_LPB;
        if (in_array($sourceType, [PoBilling::SOURCE_SUBCOUNT_IN, PoBilling::SOURCE_VENDOR_JASA], true)) {
            $ppnRate = (float) ($get('ppn_rate') ?? 0);
        } else {
            $poId = $get('purchase_order_id');
            $poPpn = $poId ? PurchaseOrder::whereKey($poId)->value('ppn') : null;
            $ppnRate = $poPpn !== null ? (float) $poPpn : (float) ($get('ppn_rate') ?? 11.0);
        }

        $pph23Rate = (float) ($get('pph23_rate') ?? 0);
        $ppn = round($totalBarang * ($ppnRate / 100), 2);
        $pph23 = round($totalBarang * ($pph23Rate / 100), 2);
        $ongkir = (float) (MoneyHelper::clean($get('ongkir')) ?? 0);
        $dp = (float) (MoneyHelper::clean($get('dp')) ?? 0);
        $grandTotal = max(0.0, round($totalBarang + $ppn + $ongkir - $pph23 - $dp, 2));

        $set('total_barang', MoneyHelper::format($totalBarang, 2) ?? '0');
        $set('ppn', MoneyHelper::format($ppn, 2) ?? '0');
        $set('pph23', MoneyHelper::format($pph23, 2) ?? '0');
        $set('grand_total', MoneyHelper::format($grandTotal, 2) ?? '0');
    }

    protected static function recalculateItemRowAndTotals(Set $set, Get $get): void
    {
        $qty = (float) (MoneyHelper::clean($get('qty')) ?? 0);
        $harga = (float) (MoneyHelper::clean($get('harga')) ?? 0);
        $diskon = (float) ($get('diskon') ?? 0);
        $rowSubtotal = round(($qty * $harga) - (($qty * $harga) * $diskon / 100), 2);
        $set('subtotal', MoneyHelper::format($rowSubtotal, 2) ?? '0');

        $items = $get('../../items') ?? [];
        $totalBarang = 0.0;
        foreach ($items as $item) {
            $iqty = (float) (MoneyHelper::clean($item['qty'] ?? 0) ?? 0);
            $iharga = (float) (MoneyHelper::clean($item['harga'] ?? 0) ?? 0);
            $idiskon = (float) ($item['diskon'] ?? 0);
            $totalBarang += round(($iqty * $iharga) - (($iqty * $iharga) * $idiskon / 100), 2);
        }
        $totalBarang = round($totalBarang, 2);

        $sourceType = $get('../../source_type') ?: PoBilling::SOURCE_PO_LPB;
        if (in_array($sourceType, [PoBilling::SOURCE_SUBCOUNT_IN, PoBilling::SOURCE_VENDOR_JASA], true)) {
            $ppnRate = (float) ($get('../../ppn_rate') ?? 0);
        } else {
            $poId = $get('../../purchase_order_id');
            $poPpn = $poId ? PurchaseOrder::whereKey($poId)->value('ppn') : null;
            $ppnRate = $poPpn !== null ? (float) $poPpn : (float) ($get('../../ppn_rate') ?? 11.0);
        }

        $pph23Rate = (float) ($get('../../pph23_rate') ?? 0);
        $ppn = round($totalBarang * ($ppnRate / 100), 2);
        $pph23 = round($totalBarang * ($pph23Rate / 100), 2);
        $ongkir = (float) (MoneyHelper::clean($get('../../ongkir')) ?? 0);
        $dp = (float) (MoneyHelper::clean($get('../../dp')) ?? 0);
        $grandTotal = max(0.0, round($totalBarang + $ppn + $ongkir - $pph23 - $dp, 2));

        $set('../../total_barang', MoneyHelper::format($totalBarang, 2) ?? '0');
        $set('../../ppn', MoneyHelper::format($ppn, 2) ?? '0');
        $set('../../pph23', MoneyHelper::format($pph23, 2) ?? '0');
        $set('../../grand_total', MoneyHelper::format($grandTotal, 2) ?? '0');
    }

    public static function getNavigationLabel(): string
    {
        return 'Tagihan Supplier & Subcount';
    }

    public static function getModelLabel(): string
    {
        return 'Tagihan Supplier / Subcount';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Tagihan Supplier & Subcount';
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                InfoSection::make('Informasi Tagihan')
                    ->icon('heroicon-o-document-text')
                    ->schema([
                        InfoGrid::make(4)
                            ->schema([
                                TextEntry::make('kode_tagihan')
                                    ->label('Kode Tagihan')
                                    ->weight('bold')
                                    ->copyable(),

                                TextEntry::make('source_type')
                                    ->label('Sumber Tagihan')
                                    ->badge()
                                    ->formatStateUsing(fn (?string $state, PoBilling $record): string => $record->source_label)
                                    ->color(fn (?string $state, PoBilling $record): string => $record->isVendorJasa()
                                        ? 'success'
                                        : ($record->isSubcount() ? 'warning' : 'info')),

                                TextEntry::make('status')
                                    ->label('Status Pembayaran')
                                    ->badge()
                                    ->color(fn (string $state): string => match ($state) {
                                        'Paid'    => 'success',
                                        'Partial' => 'warning',
                                        'Unpaid'  => 'danger',
                                        default   => 'gray',
                                    }),

                                TextEntry::make('invoice_vendor')
                                    ->label('No. Invoice Vendor')
                                    ->placeholder('-'),
                            ]),

                        InfoGrid::make(4)
                            ->schema([
                                TextEntry::make('supplier.nama_supplier')
                                    ->label('Supplier / Vendor')
                                    ->weight('bold')
                                    ->placeholder('-'),

                                TextEntry::make('dokumen_terima')
                                    ->label('LPB / Subcount / COA Beban')
                                    ->state(function (PoBilling $record): string {
                                        if ($record->isVendorJasa()) {
                                            return $record->coaBeban
                                                ? trim((string) $record->coaBeban->kode_akun) . ' - ' . $record->coaBeban->nama_akun
                                                : 'Tagihan Jasa Non-PO';
                                        }

                                        return $record->isSubcount()
                                            ? ($record->subcountIn?->no_subcount ?? '-')
                                            : ($record->penerimaanBarang?->no_penerimaan ?? '-');
                                    }),

                                TextEntry::make('dokumen_asal')
                                    ->label('PO / Subcount Out / Ref')
                                    ->state(fn (PoBilling $record): string => $record->isVendorJasa()
                                        ? ($record->invoice_vendor ?: 'Non-PO')
                                        : ($record->isSubcount()
                                            ? ($record->subcountOut?->surat_jalan_subcount ?? $record->subcountIn?->resolved_subcount_out?->surat_jalan_subcount ?? '-')
                                            : ($record->purchaseOrder?->no_po ?? '-'))),

                                TextEntry::make('tanggal_transaksi')
                                    ->label('Tgl Transaksi / Jatuh Tempo')
                                    ->state(function (PoBilling $record): string {
                                        $tgl = $record->tanggal_transaksi?->format('d M Y') ?? '-';
                                        $jt = $record->tanggal_jatuh_tempo?->format('d M Y') ?? '-';

                                        return "{$tgl} → JT: {$jt}";
                                    }),
                            ]),

                        TextEntry::make('keterangan')
                            ->label('Keterangan')
                            ->placeholder('-')
                            ->visible(fn (PoBilling $record): bool => filled($record->keterangan))
                            ->columnSpanFull(),

                        TextEntry::make('bukti_tagihan')
                            ->label('Lampiran Invoice / Nota Vendor')
                            ->state(fn (PoBilling $record): string => $record->hasTagihanProof()
                                ? ($record->isTagihanProofPdf() ? 'Buka PDF Lampiran' : 'Lihat Foto Lampiran')
                                : '+ Lampirkan File')
                            ->badge(fn (PoBilling $record): bool => $record->hasTagihanProof())
                            ->color('gray')
                            ->icon(fn (PoBilling $record): ?string => $record->hasTagihanProof()
                                ? ($record->isTagihanProofPdf() ? 'heroicon-o-document-text' : 'heroicon-o-photo')
                                : null)
                            ->url(fn (PoBilling $record): ?string => match (true) {
                                $record->hasTagihanProof() && $record->isTagihanProofPdf() => $record->tagihanProofUrl(),
                                ! $record->hasTagihanProof() => static::getUrl('edit', ['record' => $record]),
                                default => null,
                            }, shouldOpenInNewTab: fn (PoBilling $record): bool => $record->hasTagihanProof() && $record->isTagihanProofPdf())
                            ->action(
                                InfolistAction::make('preview_bukti_tagihan')
                                    ->visible(fn (PoBilling $record): bool => $record->hasTagihanProof() && ! $record->isTagihanProofPdf())
                                    ->modalHeading(fn (PoBilling $record): string => 'Lampiran Invoice Vendor · ' . $record->kode_tagihan)
                                    ->modalWidth('3xl')
                                    ->modalSubmitAction(false)
                                    ->modalCancelActionLabel('Tutup')
                                    ->modalContent(fn (PoBilling $record): HtmlString => static::renderProofModalHtml(
                                        (string) $record->tagihanProofUrl(),
                                        (string) $record->tagihanProofDownloadUrl(),
                                        $record->supplier?->nama_supplier ?: $record->kode_tagihan
                                    ))
                            ),
                    ]),

                InfoSection::make('Ringkasan Keuangan & Sisa Hutang')
                    ->icon('heroicon-o-calculator')
                    ->schema([
                        InfoGrid::make(4)
                            ->schema([
                                TextEntry::make('total_barang')
                                    ->label(fn (PoBilling $record): string => ($record->isSubcount() || $record->isVendorJasa()) ? 'Total Jasa (DPP)' : 'Total Barang (DPP)')
                                    ->money('IDR', locale: 'id'),

                                TextEntry::make('ppn')
                                    ->label('PPN')
                                    ->money('IDR', locale: 'id'),

                                TextEntry::make('pph23')
                                    ->label('Potongan PPh 23')
                                    ->money('IDR', locale: 'id')
                                    ->color('danger')
                                    ->visible(fn (PoBilling $record): bool => (float) ($record->pph23 ?? 0) > 0),

                                TextEntry::make('ongkir')
                                    ->label('Ongkos Kirim')
                                    ->money('IDR', locale: 'id')
                                    ->visible(fn (PoBilling $record): bool => (float) ($record->ongkir ?? 0) > 0),

                                TextEntry::make('dp')
                                    ->label('Uang Muka / DP')
                                    ->money('IDR', locale: 'id')
                                    ->helperText(fn (PoBilling $record): ?string => $record->coaDp
                                        ? trim((string) $record->coaDp->kode_akun) . ' - ' . $record->coaDp->nama_akun
                                        : null)
                                    ->visible(fn (PoBilling $record): bool => (float) ($record->dp ?? 0) > 0),

                                TextEntry::make('bukti_dp')
                                    ->label('Bukti Transfer DP')
                                    ->state(fn (PoBilling $record): string => $record->hasDpProof()
                                        ? ($record->isDpProofPdf() ? 'Buka PDF DP' : 'Lihat Foto DP')
                                        : '+ Lampirkan')
                                    ->badge(fn (PoBilling $record): bool => $record->hasDpProof())
                                    ->color('gray')
                                    ->icon(fn (PoBilling $record): ?string => $record->hasDpProof()
                                        ? ($record->isDpProofPdf() ? 'heroicon-o-document-text' : 'heroicon-o-photo')
                                        : null)
                                    ->visible(fn (PoBilling $record): bool => (float) ($record->dp ?? 0) > 0)
                                    ->url(fn (PoBilling $record): ?string => match (true) {
                                        $record->hasDpProof() && $record->isDpProofPdf() => $record->dpProofUrl(),
                                        ! $record->hasDpProof() => static::getUrl('edit', ['record' => $record]),
                                        default => null,
                                    }, shouldOpenInNewTab: fn (PoBilling $record): bool => $record->hasDpProof() && $record->isDpProofPdf())
                                    ->action(
                                        InfolistAction::make('preview_bukti_dp')
                                            ->visible(fn (PoBilling $record): bool => $record->hasDpProof() && ! $record->isDpProofPdf())
                                            ->modalHeading(fn (PoBilling $record): string => 'Bukti Transfer DP · ' . $record->kode_tagihan)
                                            ->modalWidth('3xl')
                                            ->modalSubmitAction(false)
                                            ->modalCancelActionLabel('Tutup')
                                            ->modalContent(fn (PoBilling $record): HtmlString => static::renderProofModalHtml(
                                                (string) $record->dpProofUrl(),
                                                (string) $record->dpProofDownloadUrl(),
                                                'DP Rp ' . number_format((float) $record->dp, 0, ',', '.') . ($record->supplier ? ' · ' . $record->supplier->nama_supplier : '')
                                            ))
                                    ),

                                TextEntry::make('grand_total')
                                    ->label('Total Tagihan (Netto)')
                                    ->money('IDR', locale: 'id')
                                    ->weight('bold'),

                                TextEntry::make('total_payment')
                                    ->label('Total Dibayar')
                                    ->money('IDR', locale: 'id')
                                    ->weight('bold')
                                    ->color('success'),

                                TextEntry::make('sisa_tagihan')
                                    ->label('Sisa Tagihan')
                                    ->money('IDR', locale: 'id')
                                    ->weight('bold')
                                    ->color(fn (PoBilling $record): string => (float) $record->sisa_tagihan > 0 ? 'danger' : 'success'),
                            ]),
                    ]),

                InfoSection::make('Rincian Item Tagihan')
                    ->icon('heroicon-o-list-bullet')
                    ->collapsed()
                    ->schema([
                        RepeatableEntry::make('items')
                            ->label('')
                            ->schema([
                                InfoGrid::make(5)
                                    ->schema([
                                        TextEntry::make('item_name')
                                            ->label('Item / Pekerjaan')
                                            ->weight('medium')
                                            ->columnSpan(['lg' => 2]),

                                        TextEntry::make('qty')
                                            ->label('Qty')
                                            ->numeric(decimalPlaces: 2),

                                        TextEntry::make('harga')
                                            ->label('Harga Satuan')
                                            ->money('IDR', locale: 'id'),

                                        TextEntry::make('subtotal')
                                            ->label('Subtotal')
                                            ->money('IDR', locale: 'id')
                                            ->weight('bold'),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('kode_tagihan')
                    ->label('Kode Tagihan')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('source_type')
                    ->label('Sumber')
                    ->badge()
                    ->formatStateUsing(fn (?string $state, PoBilling $record): string => $record->source_label)
                    ->color(fn (?string $state, PoBilling $record): string => $record->isVendorJasa()
                        ? 'success'
                        : ($record->isSubcount() ? 'warning' : 'info')),

                Tables\Columns\TextColumn::make('dokumen_terima')
                    ->label('LPB / Subcount / COA')
                    ->getStateUsing(function (PoBilling $record): string {
                        if ($record->isVendorJasa()) {
                            return $record->coaBeban
                                ? trim((string) $record->coaBeban->kode_akun) . ' - ' . $record->coaBeban->nama_akun
                                : 'Non-PO';
                        }

                        return $record->isSubcount()
                            ? ($record->subcountIn?->no_subcount ?? '-')
                            : ($record->penerimaanBarang?->no_penerimaan ?? '-');
                    })
                    ->limit(28)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('penerimaanBarang', fn (Builder $q) => $q->where('no_penerimaan', 'like', "%{$search}%"))
                            ->orWhereHas('subcountIn', fn (Builder $q) => $q->where('no_subcount', 'like', "%{$search}%"))
                            ->orWhereHas('coaBeban', fn (Builder $q) => $q->where('nama_akun', 'like', "%{$search}%")->orWhere('kode_akun', 'like', "%{$search}%"));
                    }),

                Tables\Columns\TextColumn::make('dokumen_referensi')
                    ->label('PO / Subcount Out / Inv')
                    ->getStateUsing(fn (PoBilling $record): string => $record->isVendorJasa()
                        ? ($record->invoice_vendor ?: 'Non-PO')
                        : ($record->isSubcount()
                            ? ($record->subcountOut?->surat_jalan_subcount ?? $record->subcountIn?->resolved_subcount_out?->surat_jalan_subcount ?? '-')
                            : ($record->purchaseOrder?->no_po ?? '-')))
                    ->description(function (PoBilling $record): ?string {
                        if ($record->isSubcount()) {
                            $proses = $record->subcountOut?->jenis_proses_label ?? $record->subcountIn?->resolved_subcount_out?->jenis_proses_label;

                            return $proses && $proses !== '-' ? $proses : null;
                        }

                        return $record->purchaseOrder?->purchaseRequest?->nomor_pr
                            ? 'PR: ' . $record->purchaseOrder->purchaseRequest->nomor_pr
                            : null;
                    })
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('purchaseOrder', fn (Builder $q) => $q->where('no_po', 'like', "%{$search}%"))
                            ->orWhereHas('subcountOut', fn (Builder $q) => $q->where('surat_jalan_subcount', 'like', "%{$search}%"));
                    }),

                Tables\Columns\TextColumn::make('supplier.nama_supplier')
                    ->label('Supplier / Vendor')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('grand_total')
                    ->label('Total Tagihan (Netto)')
                    ->money('IDR', locale: 'id')
                    ->description(function (PoBilling $record): ?string {
                        $dp = (float) ($record->dp ?? 0);
                        $pph23 = (float) ($record->pph23 ?? 0);
                        if ($dp <= 0 && $pph23 <= 0) {
                            return null;
                        }
                        $bruto = round((float) $record->total_barang + (float) $record->ppn + (float) $record->ongkir, 2);
                        $parts = ['Bruto Rp ' . number_format($bruto, 0, ',', '.')];
                        if ($pph23 > 0) {
                            $parts[] = 'PPh 23 Rp ' . number_format($pph23, 0, ',', '.');
                        }
                        if ($dp > 0) {
                            $parts[] = 'DP Rp ' . number_format($dp, 0, ',', '.');
                        }

                        return implode(' − ', $parts);
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('pph23')
                    ->label('PPh 23')
                    ->money('IDR', locale: 'id')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('dp')
                    ->label('DP')
                    ->money('IDR', locale: 'id')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('total_payment')
                    ->label('Dibayar (Pelunasan)')
                    ->money('IDR', locale: 'id'),

                Tables\Columns\TextColumn::make('sisa_tagihan')
                    ->label('Sisa Tagihan')
                    ->money('IDR', locale: 'id'),

                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Paid'    => 'success',
                        'Partial' => 'warning',
                        'Unpaid'  => 'danger',
                        default   => 'gray',
                    }),

                Tables\Columns\TextColumn::make('bukti_tagihan')
                    ->label('Lampiran')
                    ->alignCenter()
                    ->placeholder('—')
                    ->formatStateUsing(fn (?string $state, PoBilling $record): ?string => $record->hasTagihanProof()
                        ? ($record->isTagihanProofPdf() ? 'PDF' : 'Foto')
                        : null)
                    ->badge()
                    ->color('gray')
                    ->url(fn (PoBilling $record): ?string => $record->tagihanProofUrl(), shouldOpenInNewTab: true)
                    ->toggleable(),

                Tables\Columns\TextColumn::make('tanggal_transaksi')
                    ->label('Tgl Transaksi')
                    ->date('d M Y')
                    ->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('source_type')
                    ->label('Sumber Tagihan')
                    ->options(PoBilling::SOURCE_OPTIONS),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make()
                        ->label('Lihat & Riwayat Bayar')
                        ->icon('heroicon-o-eye')
                        ->color('info'),

                    Tables\Actions\Action::make('lihat_lampiran')
                        ->label('Lihat Invoice Vendor')
                        ->icon('heroicon-o-paper-clip')
                        ->color('gray')
                        ->visible(fn (PoBilling $record): bool => $record->hasTagihanProof())
                        ->url(fn (PoBilling $record): string => (string) $record->tagihanProofUrl())
                        ->openUrlInNewTab(),

                    Tables\Actions\Action::make('bayar_tagihan')
                        ->label('Bayar Tagihan')
                        ->icon('heroicon-o-banknotes')
                        ->color('success')
                        ->visible(fn (PoBilling $record): bool => (float) $record->sisa_tagihan > 0)
                        ->url(fn (PoBilling $record): string => PoBillPayResource::getUrl('create', ['po_billing_id' => $record->id])),

                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make()
                        ->hidden(fn ($record) => ! app(PoBillingService::class)->canDelete($record))
                        ->using(fn ($record) => app(PoBillingService::class)->deleteBilling($record)),
                ])
                    ->label('Aksi')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('sm')
                    ->color('primary')
                    ->button()
                    ->dropdownPlacement('bottom-end'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    FinanceBulkActions::receivablePayableSummary(),
                    FinanceBulkActions::csvExport(
                        'tagihan-po-billing',
                        ['Kode Tagihan', 'Supplier', 'Tgl Transaksi', 'Grand Total', 'Terbayar', 'Sisa Tagihan', 'Status'],
                        fn (PoBilling $r): array => [
                            (string) $r->kode_tagihan,
                            (string) ($r->supplier?->nama_supplier ?? ''),
                            $r->tanggal_transaksi?->format('Y-m-d') ?? (string) ($r->tanggal_transaksi ?? ''),
                            (float) ($r->grand_total ?? 0),
                            (float) ($r->total_payment ?? 0),
                            (float) ($r->sisa_tagihan ?? 0),
                            (string) ($r->status ?? ''),
                        ],
                    ),
                    FinanceBulkActions::safeDelete(
                        fn (PoBilling $record) => app(PoBillingService::class)->deleteBilling($record),
                        canDelete: fn (PoBilling $record) => app(PoBillingService::class)->canDelete($record),
                        label: 'Hapus Tagihan Terpilih',
                        modalDescription: 'Menghapus tagihan yang belum memiliki riwayat pembayaran dan membersihkan mutasi jurnal terkait. Tagihan yang sudah dibayar akan dilewati.',
                    ),
                ]),
            ]);
    }

    public static function renderProofModalHtml(string $url, string $downloadUrl, string $subtitle = ''): HtmlString
    {
        $safeUrl = e($url);
        $safeDl = e($downloadUrl);
        $safeSub = e($subtitle);

        return new HtmlString(
            '<div style="display:flex;flex-direction:column;gap:12px;">'
            . ($safeSub !== '' ? '<div style="font-size:12px;opacity:0.7;">' . $safeSub . '</div>' : '')
            . '<div style="display:flex;align-items:center;justify-content:center;padding:12px;border-radius:8px;border:1px solid rgba(148,163,184,0.22);background:rgba(15,23,42,0.04);">'
            . '<img src="' . $safeUrl . '" alt="Lampiran Bukti" style="max-width:100%;max-height:66vh;border-radius:6px;object-fit:contain;" />'
            . '</div>'
            . '<div style="display:flex;justify-content:flex-end;gap:12px;font-size:12px;">'
            . '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer" style="text-decoration:underline;opacity:0.85;">Buka di Tab Baru</a>'
            . '<a href="' . $safeDl . '" style="font-weight:600;text-decoration:underline;">Unduh File</a>'
            . '</div>'
            . '</div>'
        );
    }

    public static function getRelations(): array
    {
        return [
            RelationManagers\PaymentsRelationManager::class,
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'penerimaanBarang',
            'purchaseOrder.purchaseRequest',
            'subcountIn.subcountOut',
            'subcountOut',
            'supplier',
            'coaBeban',
            'coaDp',
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListPoBillings::route('/'),
            'create' => Pages\CreatePoBilling::route('/create'),
            'view'   => Pages\ViewPoBilling::route('/{record}'),
            'edit'   => Pages\EditPoBilling::route('/{record}/edit'),
        ];
    }
}
