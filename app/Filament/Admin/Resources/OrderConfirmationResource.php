<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\OrderConfirmationResource\Pages;
use App\Filament\Admin\Resources\OrderConfirmationResource\Schemas\FlexoHppModalSchema;
use App\Models\ApprovalForm;
use App\Models\ApprovalFormItem;
use App\Models\Customer;
use App\Models\FinishGoodItem;
use App\Models\OrderConfirmation;
use App\Services\Costing\FlexoHppCalculatorService;
use App\Services\Marketing\MarketingWorkflowService;
use App\Support\TaxType;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\RawJs;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class OrderConfirmationResource extends Resource
{
    protected static ?string $model = OrderConfirmation::class;
    protected static ?string $navigationGroup = 'Marketing';
    protected static ?int $navigationSort = 4;
    protected static ?string $navigationIcon = 'heroicon-o-document-check';
    protected static ?string $navigationLabel = 'Order Confirmation';
    protected static ?string $modelLabel = 'Order Confirmation';
    protected static ?string $pluralModelLabel = 'Order Confirmations';

    public static function cleanNumeric(mixed $value): float
    {
        return \App\Support\MoneyHelper::clean($value) ?? 0.0;
    }

    public static function formatCurrency(mixed $value, int $precision = 2): string
    {
        $num = static::cleanNumeric($value);
        return \App\Support\MoneyHelper::format($num, $precision) ?? '0';
    }

    public static function parseHppData(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        if (is_string($value) && trim($value) !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : null;
        }
        return null;
    }

    public static function updateTotals(Get $get, Set $set, bool $isInsideRow = false): void
    {
        $prefix = $isInsideRow ? '../../' : '';
        $items = $get($prefix . 'items') ?? [];
        $subtotal = 0;
        $biayaPlateTotal = 0;
        foreach ($items as $item) {
            $qty = static::cleanNumeric($item['qty'] ?? 0);
            $harga = static::cleanNumeric($item['harga'] ?? 0);
            $subtotal += ($qty * $harga);

            if (($item['plate_charge_mode'] ?? 'include_in_hpp') === 'separate_charge') {
                $biayaPlateTotal += static::cleanNumeric($item['biaya_plate_terpisah'] ?? 0);
            }
        }
        $diskon = static::cleanNumeric($get($prefix . 'diskon'));
        $set($prefix . 'subtotal', \App\Support\MoneyHelper::format($subtotal, 2) ?? '0');
        $set($prefix . 'biaya_plate_total', \App\Support\MoneyHelper::format($biayaPlateTotal, 2) ?? '0');
        $set($prefix . 'grand_total', \App\Support\MoneyHelper::format(max(0, $subtotal + $biayaPlateTotal - $diskon), 2) ?? '0');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Tabs::make('Order Confirmation Tabs')
                ->tabs([
                    // Tab 1: Informasi Dokumen & Customer
                    Forms\Components\Tabs\Tab::make('Informasi Dokumen')
                        ->icon('heroicon-o-document-text')
                        ->schema([
                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\Select::make('approval_form_id')
                                    ->label('Referensi Approval Form (Opsional)')
                                    ->relationship('approvalForm', 'form_no')
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                        if (!$state) {
                                            $set('items', []);
                                            return;
                                        }
                                        $af = ApprovalForm::with(['customer', 'items.finishGoodItem'])->find($state);
                                        if ($af) {
                                            $set('customer_id', $af->customer_id);
                                            $set('tax_type', TaxType::normalize($af->customer?->default_tax_type));
                                            $set('order_id', $af->order_id);
                                            $set('lead_time', $af->lead_time ?: '21 Hari Kerja');
                                            if (!$get('doc_no') && $af->customer) {
                                                $set('doc_no', OrderConfirmation::generateDocNo($af->customer));
                                            }
                                            if ($af->customer) {
                                                $set('disetujui_customer', $af->customer->nama_customer);
                                            }

                                            // Reset item terlebih dahulu agar jumlah card persis sesuai item Approval Form
                                            $set('items', []);

                                            // Otomatis tarik semua item pesanan dari Approval Form beserta Qty Pcs yang dipesan
                                            if ($af->items && $af->items->isNotEmpty()) {
                                                $newItems = [];
                                                foreach ($af->items as $item) {
                                                    $fgId = $item->finish_good_item_id;
                                                    if (!$fgId) {
                                                        $fgId = FinishGoodItem::where('nama_barang', $item->item_name)
                                                            ->where('customer_id', $af->customer_id)
                                                            ->value('id');
                                                    }

                                                    $uuid = (string) \Illuminate\Support\Str::uuid();
                                                    $targetQty = (float) $item->qty ?: 100000;
                                                    $fg = $fgId ? FinishGoodItem::find($fgId) : null;
                                                    $panjang = $fg?->panjang ? (float) $fg->panjang : 17.8;
                                                    if ($panjang > 50) $panjang /= 10.0;
                                                    $lebar = $fg?->lebar ? (float) $fg->lebar : 11.9;
                                                    if ($lebar > 50) $lebar /= 10.0;
                                                    $gramatur = $fg?->gramasi ? (float) $fg->gramasi : FlexoHppCalculatorService::DEFAULT_GRAMATUR;

                                                    $calc = app(FlexoHppCalculatorService::class)->calculate([
                                                        'panjang_etiket_jadi' => $panjang,
                                                        'lebar_etiket_jadi' => $lebar,
                                                        'gramatur_kertas' => $gramatur,
                                                    ], $targetQty);

                                                    $calcPrice = (float) $calc['harga_jual_indikatif'] > 0 ? (float) $calc['harga_jual_indikatif'] : (float) $calc['hpp_per_etiket'];
                                                    $itemQty = (float) $item->qty;
                                                    $rowTotal = $itemQty * $calcPrice;

                                                    $newItems[$uuid] = [
                                                        'approval_form_item_id' => $item->id,
                                                        'finish_good_item_id'   => $fgId,
                                                        'item_name'             => $item->item_name,
                                                        'jenis'                 => $item->jenis,
                                                        'komponen'              => $item->komponen,
                                                        'isi'                   => $item->isi,
                                                        'kertas'                => $item->kertas,
                                                        'warna'                 => $item->warna,
                                                        'finishing'             => $item->finishing,
                                                        'qty'                   => $itemQty,
                                                        'harga'                 => \App\Support\MoneyHelper::format($calcPrice, 2) ?? '0',
                                                        'total'                 => \App\Support\MoneyHelper::format($rowTotal, 2) ?? '0',
                                                        'satuan'                => $item->satuan ?: 'Pcs',
                                                        'hpp_per_pcs'           => $calc['hpp_per_etiket'],
                                                        'harga_jual_indikatif'  => $calc['harga_jual_indikatif'],
                                                        'total_biaya_order'     => $calc['total_biaya_order'],
                                                        'biaya_bahan'           => $calc['biaya_bahan'],
                                                        'biaya_proses'          => $calc['biaya_proses_cetak_total'],
                                                        'kebutuhan_kertas_kg'   => $calc['berat_bahan_teoritis'],
                                                        'kebutuhan_kertas_meter'=> $calc['total_panjang_bahan'],
                                                        'kalkulasi_hpp_data'    => json_encode($calc),
                                                    ];
                                                }
                                                $set('items', $newItems);
                                                static::updateTotals($get, $set);
                                            }
                                        }
                                    }),

                                Forms\Components\Select::make('customer_id')
                                    ->label('Customer')
                                    ->relationship('customer', 'nama_customer')
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                        if (!$state) return;
                                        $cust = Customer::find($state);
                                        if ($cust) {
                                            $set('tax_type', TaxType::normalize($cust->default_tax_type));
                                            if (!$get('doc_no')) {
                                                $set('doc_no', OrderConfirmation::generateDocNo($cust));
                                            }
                                            if (!$get('order_id')) {
                                                $set('order_id', ApprovalForm::generateOrderId($cust));
                                            }
                                            if (!$get('disetujui_customer')) {
                                                $set('disetujui_customer', $cust->nama_customer);
                                            }
                                        }
                                    }),

                                Forms\Components\TextInput::make('doc_no')
                                    ->label('Doc No')
                                    ->placeholder('SC-26-VII-C006-003')
                                    ->required()
                                    ->unique(ignoreRecord: true),
                            ]),

                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\TextInput::make('order_id')
                                    ->label('Order ID')
                                    ->placeholder('OR-26-VII-C006-003')
                                    ->required(),

                                Forms\Components\DatePicker::make('tanggal')
                                    ->label('Tanggal')
                                    ->default(now())
                                    ->required(),

                                Forms\Components\TextInput::make('lead_time')
                                    ->label('Lead Time')
                                    ->default('21 Hari Kerja')
                                    ->required(),
                            ]),

                            Forms\Components\Grid::make(3)->schema([
                                Forms\Components\Select::make('tax_type')
                                    ->label('Status Pajak (PPN / NPN)')
                                    ->options(TaxType::options())
                                    ->default(TaxType::PPN)
                                    ->native(false)
                                    ->required()
                                    ->helperText('Diwariskan otomatis ke Sales Order, SPK, stok produksi, & Invoice.'),

                                Forms\Components\Select::make('status')
                                    ->label('Status Order')
                                    ->options([
                                        'draft'            => 'Draft (Penyusunan)',
                                        'sent_to_customer' => 'Terkirim ke Customer',
                                        'deal'             => 'Customer Deal (Disetujui)',
                                        'converted_to_so'  => 'Masuk Sales Order & SPK',
                                        'rejected'         => 'Ditolak / Batal',
                                    ])
                                    ->default('draft')
                                    ->required(),

                                Forms\Components\Select::make('sales_order_id')
                                    ->label('Terkait Sales Order')
                                    ->relationship('salesOrder', 'no_sales_order')
                                    ->disabled()
                                    ->placeholder('Akan terisi otomatis saat Customer Deal'),
                            ]),

                            Forms\Components\Placeholder::make('design_preview')
                                ->label('Lampiran Desain dari Approval Form')
                                ->content(function (Get $get, ?OrderConfirmation $record) {
                                    $afId = $get('approval_form_id') ?: $record?->approval_form_id;
                                    if (!$afId) return null;

                                    $af = ApprovalForm::find($afId);
                                    if (!$af || !$af->file_design) {
                                        return new \Illuminate\Support\HtmlString('<span class="text-xs text-gray-500 italic">Approval form ini belum memiliki lampiran file desain.</span>');
                                    }

                                    $url = asset('storage/' . $af->file_design);
                                    return new \Illuminate\Support\HtmlString('
                                        <div style="margin-top: 6px; padding: 12px 16px; background: rgba(255, 255, 255, 0.04); border: 1px solid rgba(255, 255, 255, 0.1); border-radius: 12px; display: flex; align-items: center; gap: 16px;">
                                            <div style="width: 100px; height: 100px; min-width: 100px; max-width: 100px; min-height: 100px; max-height: 100px; flex-shrink: 0; border-radius: 8px; border: 1px solid rgba(255, 255, 255, 0.2); background: #ffffff; padding: 4px; display: flex; align-items: center; justify-content: center; overflow: hidden; box-shadow: 0 2px 6px rgba(0,0,0,0.25);">
                                                <img src="' . e($url) . '" alt="Desain Approval Form" style="max-width: 100%; max-height: 100%; width: auto; height: auto; object-fit: contain; display: block;">
                                            </div>
                                            <div style="flex: 1; min-width: 0;">
                                                <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                                                    <span style="display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 700; background: rgba(59, 130, 246, 0.2); color: #60a5fa; border: 1px solid rgba(59, 130, 246, 0.3);">
                                                        Ref Approval Form: ' . e($af->form_no) . '
                                                    </span>
                                                </div>
                                                <p style="font-size: 12px; line-height: 1.45; color: #9ca3af; margin: 0 0 6px 0;">
                                                    Foto desain dari Approval Form otomatis dilampirkan pada lembar cetak Order Confirmation untuk customer.
                                                </p>
                                                <a href="' . e($url) . '" target="_blank" style="display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 600; color: #f59e0b; text-decoration: none;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" style="width: 13px; height: 13px;" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                                    </svg>
                                                    Lihat Gambar Penuh &nearr;
                                                </a>
                                            </div>
                                        </div>
                                    ');
                                })
                                ->visible(fn (Get $get, ?OrderConfirmation $record) => !empty($get('approval_form_id') ?: $record?->approval_form_id))
                                ->columnSpanFull(),
                        ]),

                    // Tab 2: Item Pesanan, Harga & Total
                    Forms\Components\Tabs\Tab::make('Item & Penawaran Harga')
                        ->icon('heroicon-o-currency-dollar')
                        ->schema([
                            Forms\Components\Repeater::make('items')
                                ->relationship('items')
                                ->label('Daftar Item & Harga Satuan')
                                ->itemLabel(function (array $state): ?string {
                                    if (empty($state['item_name'])) {
                                        return 'Item Penawaran';
                                    }
                                    $qtyVal = static::cleanNumeric($state['qty'] ?? 0);
                                    $hargaVal = static::cleanNumeric($state['harga'] ?? 0);
                                    $hppVal = static::cleanNumeric($state['hpp_per_pcs'] ?? 0);

                                    $label = "{$state['item_name']} - " . number_format($qtyVal, 0, '.', ',') . " Pcs";
                                    if ($hargaVal > 0) {
                                        $label .= " | Harga: Rp " . (\App\Support\MoneyHelper::format($hargaVal, 2) ?? '0') . "/pcs";
                                    }
                                    if ($hppVal > 0) {
                                        $label .= " (HPP: Rp " . (\App\Support\MoneyHelper::format($hppVal, 2) ?? '0') . " | Kertas: " . number_format((float)($state['kebutuhan_kertas_kg'] ?? 0), 1) . " kg)";
                                    }
                                    return $label;
                                })
                                ->collapsible()
                                ->addActionLabel('+ Tambah Item Penawaran')
                                ->deletable(true)
                                ->deleteAction(
                                    fn (Forms\Components\Actions\Action $action) => $action
                                        ->requiresConfirmation(false)
                                        ->tooltip('Hapus item penawaran')
                                )
                                ->afterStateUpdated(function (Get $get, Set $set) {
                                    static::updateTotals($get, $set);
                                })
                                ->schema([
                                    Forms\Components\Hidden::make('approval_form_item_id'),
                                    Forms\Components\Hidden::make('satuan')->default('Pcs'),
                                    Forms\Components\Hidden::make('hpp_per_pcs'),
                                    Forms\Components\Hidden::make('harga_jual_indikatif'),
                                    Forms\Components\Hidden::make('total_biaya_order'),
                                    Forms\Components\Hidden::make('biaya_bahan'),
                                    Forms\Components\Hidden::make('biaya_bom_pendukung')->default(0),
                                    Forms\Components\Hidden::make('biaya_proses'),
                                    Forms\Components\Hidden::make('biaya_mesin')->default(0),
                                    Forms\Components\Hidden::make('biaya_penyusutan')->default(0),
                                    Forms\Components\Hidden::make('biaya_overhead')->default(0),
                                    Forms\Components\Hidden::make('plate_charge_mode')->default('include_in_hpp'),
                                    Forms\Components\Hidden::make('biaya_plate_terpisah')->default(0),
                                    Forms\Components\Hidden::make('plate_archive_id'),
                                    Forms\Components\Hidden::make('kebutuhan_kertas_kg'),
                                    Forms\Components\Hidden::make('kebutuhan_kertas_meter'),
                                    Forms\Components\Hidden::make('kalkulasi_hpp_data')
                                        ->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state) : $state)
                                        ->dehydrateStateUsing(fn ($state) => static::parseHppData($state)),

                                    Forms\Components\Grid::make(3)->schema([
                                        Forms\Components\Select::make('finish_good_item_id')
                                            ->label('Pilih dari Finish Good (opsional)')
                                            ->relationship('finishGoodItem', 'nama_barang')
                                            ->getOptionLabelFromRecordUsing(fn (FinishGoodItem $record): string => $record->nama_barang . ' [' . \App\Support\TaxType::label($record->resolved_tax_type) . ']')
                                            ->searchable()
                                            ->preload()
                                            ->live()
                                            ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                if (!$state) return;
                                                $fg = FinishGoodItem::find($state);
                                                if ($fg) {
                                                    if (empty($get('../../approval_form_id'))) {
                                                        $set('../../tax_type', $fg->resolved_tax_type);
                                                    }
                                                    $currentItemName = trim((string) ($get('item_name') ?? ''));
                                                    if ($currentItemName === '' && strtoupper(trim((string) $fg->nama_barang)) !== 'KERTAS IVORY') {
                                                        $set('item_name', $fg->nama_barang);
                                                    }
                                                    $set('jenis', $fg->jenis);
                                                    $set('komponen', $fg->komponen);
                                                    $set('isi', $fg->isi);
                                                    $set('kertas', $fg->spesifikasi_kertas);
                                                    $set('warna', $fg->warna);
                                                    $set('finishing', $fg->finishing);

                                                    // Ambil Qty Pcs dari Approval Form jika referensi Approval Form dipilih di Tab 1
                                                    $afId = $get('../../approval_form_id');
                                                    if ($afId) {
                                                        $afItem = ApprovalFormItem::where('approval_form_id', $afId)
                                                            ->where(function ($query) use ($fg) {
                                                                $query->where('finish_good_item_id', $fg->id)
                                                                    ->orWhere('item_name', $fg->nama_barang);
                                                            })
                                                            ->first();

                                                        if ($afItem) {
                                                            $set('approval_form_item_id', $afItem->id);
                                                            if (!empty($afItem->item_name) && strtoupper(trim($afItem->item_name)) !== 'KERTAS IVORY') {
                                                                $set('item_name', $afItem->item_name);
                                                            }
                                                            $set('qty', (float) $afItem->qty);
                                                            if ($afItem->satuan) {
                                                                $set('satuan', $afItem->satuan);
                                                            }
                                                        }
                                                    }

                                                    // Hitung otomatis kalkulasi HPP awal berdasarkan spesifikasi produk, BOM, dan mesin default
                                                    $targetQty = (float) static::cleanNumeric($get('qty') ?? 100000);
                                                    if ($targetQty <= 0) $targetQty = 100000;

                                                    $panjang = $fg->panjang ? (float) $fg->panjang : 17.8;
                                                    if ($panjang > 50) $panjang /= 10.0;
                                                    $lebar = $fg->lebar ? (float) $fg->lebar : 11.9;
                                                    if ($lebar > 50) $lebar /= 10.0;
                                                    $gramatur = $fg->gramasi ? (float) $fg->gramasi : FlexoHppCalculatorService::DEFAULT_GRAMATUR;

                                                    $bomPayload = FlexoHppCalculatorService::buildBomMaterialsPayload($fg);
                                                    $defaultMesin = FlexoHppCalculatorService::resolveDefaultPrintingMachine();

                                                    $calculator = app(FlexoHppCalculatorService::class);
                                                    $initInput = [
                                                        'panjang_etiket_jadi' => $panjang,
                                                        'lebar_etiket_jadi' => $lebar,
                                                        'gramatur_kertas' => $gramatur,
                                                        'bom_materials' => $bomPayload,
                                                        'master_printing_id' => $defaultMesin?->id,
                                                        'kecepatan_cetak' => ($defaultMesin && (float) $defaultMesin->kecepatan_standar > 0)
                                                            ? (float) $defaultMesin->kecepatan_standar
                                                            : FlexoHppCalculatorService::DEFAULT_KECEPATAN_CETAK,
                                                        'waktu_setup' => ($defaultMesin && (float) $defaultMesin->waktu_setup_default > 0)
                                                            ? (float) $defaultMesin->waktu_setup_default
                                                            : FlexoHppCalculatorService::DEFAULT_WAKTU_SETUP,
                                                        'tarif_mesin_per_jam' => $defaultMesin ? (float) $defaultMesin->tarif_operasional_per_jam : 0,
                                                        'tarif_penyusutan_per_jam' => $defaultMesin ? (float) $defaultMesin->penyusutan_per_jam : 0,
                                                    ];

                                                    $calc = $calculator->calculate($initInput, $targetQty);
                                                    $calc['target_order'] = $targetQty;
                                                    $calc['finish_good_item_id'] = $fg->id;
                                                    $calc['bom_materials'] = $bomPayload;
                                                    $calc['extra_machines'] = [];

                                                    $set('kalkulasi_hpp_data', json_encode($calc));
                                                    $set('hpp_per_pcs', $calc['hpp_per_etiket']);
                                                    $set('harga_jual_indikatif', $calc['harga_jual_indikatif']);
                                                    $set('total_biaya_order', $calc['total_biaya_order']);
                                                    $set('biaya_bahan', $calc['biaya_bahan']);
                                                    $set('biaya_bom_pendukung', $calc['biaya_bom_pendukung']);
                                                    $set('biaya_proses', $calc['biaya_proses_cetak_total']);
                                                    $set('biaya_mesin', $calc['biaya_mesin']);
                                                    $set('biaya_penyusutan', $calc['biaya_penyusutan']);
                                                    $set('biaya_overhead', $calc['biaya_overhead']);
                                                    $set('kebutuhan_kertas_kg', $calc['berat_bahan_teoritis']);
                                                    $set('kebutuhan_kertas_meter', $calc['total_panjang_bahan']);

                                                    $currentHarga = static::cleanNumeric($get('harga'));
                                                    $priceToApply = ($currentHarga > 0) ? $currentHarga : (float) $calc['harga_jual_indikatif'];
                                                    $set('harga', \App\Support\MoneyHelper::format($priceToApply, 2) ?? '0');

                                                    $qty = static::cleanNumeric($get('qty'));
                                                    $rowTotal = $qty * $priceToApply;
                                                    $set('total', \App\Support\MoneyHelper::format($rowTotal, 2) ?? '0');

                                                    static::updateTotals($get, $set, isInsideRow: true);
                                                }
                                            }),

                                        Forms\Components\TextInput::make('item_name')
                                            ->label('Nama Item')
                                            ->placeholder('Contoh: barbara Metalize')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                if (!$state) return;
                                                $afId = $get('../../approval_form_id');
                                                if ($afId && (!$get('qty') || (float)$get('qty') === 0.0)) {
                                                    $afItem = ApprovalFormItem::where('approval_form_id', $afId)
                                                        ->where('item_name', 'like', '%' . trim($state) . '%')
                                                        ->first();

                                                    if ($afItem) {
                                                        $set('approval_form_item_id', $afItem->id);
                                                        $set('qty', (float) $afItem->qty);
                                                        if ($afItem->satuan) {
                                                            $set('satuan', $afItem->satuan);
                                                        }
                                                        $harga = static::cleanNumeric($get('harga'));
                                                        $rowTotal = (float) $afItem->qty * $harga;
                                                        $set('total', \App\Support\MoneyHelper::format($rowTotal, 2) ?? '0');
                                                        static::updateTotals($get, $set, isInsideRow: true);
                                                    }
                                                }
                                            })
                                            ->columnSpan(['lg' => 2]),
                                    ]),

                                    Forms\Components\Actions::make([
                                        Forms\Components\Actions\Action::make('open_hpp_calculator')
                                            ->label(function (Get $get) {
                                                $name = trim((string) $get('item_name'));
                                                return $name !== '' ? "Kalkulasi HPP ({$name})" : 'Kalkulasi HPP';
                                            })
                                            ->icon('heroicon-o-calculator')
                                            ->button()
                                            ->outlined()
                                            ->color('primary')
                                            ->modalHeading(fn (Get $get) => 'Kalkulasi HPP & Kertas: ' . ($get('item_name') ?: 'Item Penawaran'))
                                            ->modalDescription('Atur layout cetak (cm), kertas & BOM, mesin, plate, serta margin untuk menghitung HPP dan harga jual.')
                                            ->modalWidth('6xl')
                                            ->modalSubmitActionLabel('Simpan & Terapkan')
                                            ->modalSubmitAction(fn ($action) => $action->color('primary'))
                                            ->fillForm(function (Get $get): array {
                                                $existing = static::parseHppData($get('kalkulasi_hpp_data'));
                                                $targetOrder = (float) static::cleanNumeric($get('qty') ?? 100000);
                                                if ($targetOrder <= 0) $targetOrder = 100000;

                                                if (!empty($existing) && is_array($existing)) {
                                                    // Normalisasi backward-compatibility jika ada data lama yang tersimpan dalam format MM
                                                    if (isset($existing['panjang_etiket_jadi']) && (float) $existing['panjang_etiket_jadi'] > 50) {
                                                        $existing['panjang_etiket_jadi'] = (float) $existing['panjang_etiket_jadi'] / 10.0;
                                                    }
                                                    if (isset($existing['lebar_etiket_jadi']) && (float) $existing['lebar_etiket_jadi'] > 50) {
                                                        $existing['lebar_etiket_jadi'] = (float) $existing['lebar_etiket_jadi'] / 10.0;
                                                    }
                                                    if (isset($existing['repeat_cylinder']) && (float) $existing['repeat_cylinder'] > 100) {
                                                        $existing['repeat_cylinder'] = (float) $existing['repeat_cylinder'] / 10.0;
                                                    }
                                                    if (isset($existing['lebihan_cetak_panjang']) && (float) $existing['lebihan_cetak_panjang'] > 1.5) {
                                                        $existing['lebihan_cetak_panjang'] = (float) $existing['lebihan_cetak_panjang'] / 10.0;
                                                    }
                                                    if (isset($existing['lebihan_cetak_lebar']) && (float) $existing['lebihan_cetak_lebar'] > 1.5) {
                                                        $existing['lebihan_cetak_lebar'] = (float) $existing['lebihan_cetak_lebar'] / 10.0;
                                                    }
                                                    if (isset($existing['lebihan_lebar_bahan']) && (float) $existing['lebihan_lebar_bahan'] > 10) {
                                                        $existing['lebihan_lebar_bahan'] = (float) $existing['lebihan_lebar_bahan'] / 10.0;
                                                    }
                                                    if (isset($existing['lebar_bahan']) && (float) $existing['lebar_bahan'] > 100) {
                                                        $existing['lebar_bahan'] = (float) $existing['lebar_bahan'] / 10.0;
                                                    }
                                                    if (isset($existing['panjang_cetak_pitch']) && (float) $existing['panjang_cetak_pitch'] > 50) {
                                                        $existing['panjang_cetak_pitch'] = (float) $existing['panjang_cetak_pitch'] / 10.0;
                                                    }
                                                    if (isset($existing['panjang_kebutuhan_per_repeat']) && (float) $existing['panjang_kebutuhan_per_repeat'] > 100) {
                                                        $existing['panjang_kebutuhan_per_repeat'] = (float) $existing['panjang_kebutuhan_per_repeat'] / 10.0;
                                                    }
                                                    if (isset($existing['sisa_repeat']) && (float) $existing['sisa_repeat'] > 25) {
                                                        $existing['sisa_repeat'] = (float) $existing['sisa_repeat'] / 10.0;
                                                    }

                                                    $existing['target_order'] = $targetOrder;
                                                    $fgId = $get('finish_good_item_id');
                                                    $existing['finish_good_item_id'] = $fgId;

                                                    if (! isset($existing['bom_materials']) || ! is_array($existing['bom_materials'])) {
                                                        $fg = $fgId ? FinishGoodItem::with('materials.material.satuan')->find($fgId) : null;
                                                        $existing['bom_materials'] = FlexoHppCalculatorService::buildBomMaterialsPayload($fg);
                                                    }
                                                    if (! isset($existing['extra_machines']) || ! is_array($existing['extra_machines'])) {
                                                        $existing['extra_machines'] = [];
                                                    }
                                                    if (! isset($existing['tarif_penyusutan_per_jam'])) {
                                                        $existing['tarif_penyusutan_per_jam'] = 0;
                                                    }
                                                    if (! isset($existing['overhead_mode'])) {
                                                        $existing['overhead_mode'] = 'nominal';
                                                    }
                                                    if (! isset($existing['overhead_persen'])) {
                                                        $existing['overhead_persen'] = 0;
                                                    }
                                                    if (! isset($existing['biaya_bom_pendukung'])) {
                                                        $existing['biaya_bom_pendukung'] = 0;
                                                    }
                                                    if (! isset($existing['biaya_bom_per_etiket'])) {
                                                        $existing['biaya_bom_per_etiket'] = 0;
                                                    }
                                                    if (! isset($existing['biaya_penyusutan'])) {
                                                        $existing['biaya_penyusutan'] = 0;
                                                    }
                                                    if (!isset($existing['apply_harga_to_item'])) {
                                                        $existing['apply_harga_to_item'] = true;
                                                    }
                                                    if (!isset($existing['basis_harga_bahan'])) {
                                                        $existing['basis_harga_bahan'] = 'kg';
                                                    }
                                                    if (!isset($existing['harga_bahan_per_meter']) || (float) (\App\Support\MoneyHelper::clean($existing['harga_bahan_per_meter']) ?? 0) <= 0) {
                                                        $lebarBahanCm = (float) ($existing['lebar_bahan'] ?? 0);
                                                        $gramatur = (float) ($existing['gramatur_kertas'] ?? FlexoHppCalculatorService::DEFAULT_GRAMATUR);
                                                        $hargaPerKg = (float) (\App\Support\MoneyHelper::clean($existing['harga_bahan_per_kg'] ?? FlexoHppCalculatorService::DEFAULT_HARGA_BAHAN) ?? FlexoHppCalculatorService::DEFAULT_HARGA_BAHAN);
                                                        if ($lebarBahanCm > 0) {
                                                            $existing['harga_bahan_per_meter'] = round(($lebarBahanCm / 100.0) * ($gramatur / 1000.0) * $hargaPerKg, 2);
                                                        }
                                                    }
                                                    return $existing;
                                                }

                                                $fgId = $get('finish_good_item_id');
                                                $fg = $fgId ? FinishGoodItem::with('materials.material.satuan')->find($fgId) : null;

                                                $panjang = $fg?->panjang ? (float) $fg->panjang : 17.8;
                                                if ($panjang > 50) $panjang /= 10.0;
                                                $lebar = $fg?->lebar ? (float) $fg->lebar : 11.9;
                                                if ($lebar > 50) $lebar /= 10.0;
                                                $gramatur = $fg?->gramasi ? (float) $fg->gramasi : FlexoHppCalculatorService::DEFAULT_GRAMATUR;

                                                $warnaCount = 4;
                                                $rawWarna = $get('warna') ?: $fg?->warna;
                                                if ($rawWarna && preg_match('/\d+/', (string) $rawWarna, $m)) {
                                                    $warnaCount = max(1, (int) $m[0]);
                                                }

                                                $activeArchive = $fgId
                                                    ? \App\Models\PracetakPlateArchive::where('finish_good_item_id', $fgId)
                                                        ->whereIn('status_kondisi', ['tersimpan', 'dipakai_printing'])
                                                        ->latest('id')
                                                        ->first()
                                                    : null;

                                                $defaultPlate = \App\Models\MasterMaterialPlate::where('status', 'aktif')->orderBy('id')->first();
                                                $defaultMesin = FlexoHppCalculatorService::resolveDefaultPrintingMachine();
                                                $bomPayload = FlexoHppCalculatorService::buildBomMaterialsPayload($fg);

                                                $calculator = app(FlexoHppCalculatorService::class);
                                                $initialCalc = $calculator->calculate([
                                                    'panjang_etiket_jadi' => $panjang,
                                                    'lebar_etiket_jadi' => $lebar,
                                                    'lebihan_cetak_panjang' => FlexoHppCalculatorService::DEFAULT_ALLOWANCE_PANJANG,
                                                    'lebihan_cetak_lebar' => FlexoHppCalculatorService::DEFAULT_ALLOWANCE_LEBAR,
                                                    'lebihan_lebar_bahan' => FlexoHppCalculatorService::DEFAULT_ALLOWANCE_WEB,
                                                    'jumlah_etiket_sepanjang_repeat' => 2,
                                                    'repeat_cylinder' => FlexoHppCalculatorService::DEFAULT_REPEAT_CYLINDER,
                                                    'jumlah_etiket_sepanjang_lebar' => 2,
                                                    'waste_setting' => FlexoHppCalculatorService::DEFAULT_WASTE_SETTING,
                                                    'waste_tambahan_persen' => FlexoHppCalculatorService::DEFAULT_WASTE_PERSEN,
                                                    'gramatur_kertas' => $gramatur,
                                                    'harga_bahan_per_kg' => FlexoHppCalculatorService::DEFAULT_HARGA_BAHAN,
                                                    'bom_materials' => $bomPayload,
                                                    'master_printing_id' => $defaultMesin?->id,
                                                    'kecepatan_cetak' => ($defaultMesin && (float) $defaultMesin->kecepatan_standar > 0)
                                                        ? (float) $defaultMesin->kecepatan_standar
                                                        : FlexoHppCalculatorService::DEFAULT_KECEPATAN_CETAK,
                                                    'waktu_setup' => ($defaultMesin && (float) $defaultMesin->waktu_setup_default > 0)
                                                        ? (float) $defaultMesin->waktu_setup_default
                                                        : FlexoHppCalculatorService::DEFAULT_WAKTU_SETUP,
                                                    'tarif_mesin_per_jam' => $defaultMesin ? (float) $defaultMesin->tarif_operasional_per_jam : 0,
                                                    'tarif_penyusutan_per_jam' => $defaultMesin ? (float) $defaultMesin->penyusutan_per_jam : 0,
                                                    'extra_machines' => [],
                                                    'biaya_tinta_total' => 0,
                                                    'biaya_plate' => 0,
                                                    'plate_mode' => $activeArchive ? 'repeat' : ($defaultPlate ? 'new' : 'manual'),
                                                    'plate_archive_id' => $activeArchive?->id,
                                                    'master_material_plate_id' => $defaultPlate?->id,
                                                    'plate_jumlah_warna' => $warnaCount,
                                                    'plate_charge_mode' => 'include_in_hpp',
                                                    'biaya_tenaga_kerja' => 0,
                                                    'overhead_mode' => 'nominal',
                                                    'overhead_persen' => 0,
                                                    'biaya_overhead' => 0,
                                                    'margin_persen' => 0,
                                                ], $targetOrder);

                                                $initialCalc['target_order'] = $targetOrder;
                                                $initialCalc['finish_good_item_id'] = $fgId;
                                                $initialCalc['bom_materials'] = $bomPayload;
                                                $initialCalc['extra_machines'] = [];
                                                $initialCalc['apply_harga_to_item'] = true;
                                                $initialCalc['basis_harga_bahan'] = 'kg';
                                                return $initialCalc;
                                            })
                                            ->form(FlexoHppModalSchema::getFormSchema())
                                            ->action(function (array $data, Set $set, Get $get) {
                                                $targetOrder = (float) static::cleanNumeric($get('qty') ?? 100000);
                                                if ($targetOrder <= 0) $targetOrder = 100000;

                                                $calculator = app(FlexoHppCalculatorService::class);
                                                $calc = $calculator->calculate($data, $targetOrder);

                                                $hargaMode = $data['harga_mode'] ?? 'indikatif';
                                                $fixManual = static::cleanNumeric($data['fix_hpp_manual'] ?? 0);

                                                if ($hargaMode === 'custom' && $fixManual > 0) {
                                                    $calc['hpp_per_etiket'] = $fixManual;
                                                    $calc['harga_jual_indikatif'] = $fixManual;
                                                    $priceToApply = $fixManual;
                                                } elseif ($hargaMode === 'hpp') {
                                                    $calc['harga_jual_indikatif'] = $calc['hpp_per_etiket'];
                                                    $priceToApply = (float) $calc['hpp_per_etiket'];
                                                } else {
                                                    $priceToApply = ($calc['harga_jual_indikatif'] > 0)
                                                        ? (float) $calc['harga_jual_indikatif']
                                                        : (float) $calc['hpp_per_etiket'];
                                                }

                                                $fullData = array_merge($data, $calc);

                                                $set('kalkulasi_hpp_data', json_encode($fullData));
                                                $set('hpp_per_pcs', $calc['hpp_per_etiket']);
                                                $set('harga_jual_indikatif', $calc['harga_jual_indikatif']);
                                                $set('total_biaya_order', $calc['total_biaya_order']);
                                                $set('biaya_bahan', $calc['biaya_bahan']);
                                                $set('biaya_bom_pendukung', $calc['biaya_bom_pendukung']);
                                                $set('biaya_proses', $calc['biaya_proses_cetak_total']);
                                                $set('biaya_mesin', $calc['biaya_mesin']);
                                                $set('biaya_penyusutan', $calc['biaya_penyusutan']);
                                                $set('biaya_overhead', $calc['biaya_overhead']);
                                                $set('plate_charge_mode', $calc['plate_charge_mode']);
                                                $set('biaya_plate_terpisah', $calc['biaya_plate_terpisah']);
                                                $set('plate_archive_id', $calc['plate_archive_id']);
                                                $set('kebutuhan_kertas_kg', $calc['berat_bahan_teoritis']);
                                                $set('kebutuhan_kertas_meter', $calc['total_panjang_bahan']);

                                                $shouldApply = $data['apply_harga_to_item'] ?? true;
                                                if ($shouldApply && $priceToApply > 0) {
                                                    $set('harga', \App\Support\MoneyHelper::format($priceToApply, 2) ?? '0');
                                                    $qty = static::cleanNumeric($get('qty'));
                                                    $rowTotal = $qty * $priceToApply;
                                                    $set('total', \App\Support\MoneyHelper::format($rowTotal, 2) ?? '0');
                                                }

                                                static::updateTotals($get, $set, isInsideRow: true);

                                                $plateInfo = $calc['plate_mode'] === 'repeat'
                                                    ? ' | Plate: Repeat Order (Rp 0)'
                                                    : ($calc['plate_charge_mode'] === 'separate_charge'
                                                        ? ' | Plate Terpisah: Rp ' . (\App\Support\MoneyHelper::format($calc['biaya_plate_terpisah'], 0) ?? '0')
                                                        : ((float) $calc['biaya_plate'] > 0 ? ' | Plate Masuk HPP: Rp ' . (\App\Support\MoneyHelper::format($calc['biaya_plate'], 0) ?? '0') : ''));

                                                Notification::make()
                                                    ->title('Kalkulasi HPP, Kertas & Plate Berhasil Disimpan')
                                                    ->body("HPP: Rp " . (\App\Support\MoneyHelper::format($calc['hpp_per_etiket'], 2) ?? '0') . " / pcs | Harga: Rp " . (\App\Support\MoneyHelper::format($priceToApply, 2) ?? '0') . $plateInfo)
                                                    ->success()
                                                    ->send();
                                            }),

                                        Forms\Components\Actions\Action::make('sync_harga_to_hpp')
                                            ->label('Samakan Harga = HPP')
                                            ->icon('heroicon-m-arrows-right-left')
                                            ->button()
                                            ->outlined()
                                            ->color('success')
                                            ->action(function (Get $get, Set $set) {
                                                $hpp = static::cleanNumeric($get('hpp_per_pcs'));
                                                if ($hpp <= 0) {
                                                    Notification::make()
                                                        ->title('HPP Belum Tersedia')
                                                        ->body('Silakan kalkulasi HPP produk terlebih dahulu.')
                                                        ->warning()
                                                        ->send();
                                                    return;
                                                }

                                                $set('harga', \App\Support\MoneyHelper::format($hpp, 2) ?? '0');
                                                $set('harga_jual_indikatif', $hpp);
                                                $qty = static::cleanNumeric($get('qty'));
                                                $rowTotal = $qty * $hpp;
                                                $set('total', \App\Support\MoneyHelper::format($rowTotal, 2) ?? '0');
                                                static::updateTotals($get, $set, isInsideRow: true);

                                                Notification::make()
                                                    ->title('Harga Disamakan dengan HPP')
                                                    ->body('Harga satuan berhasil diatur menjadi Rp ' . (\App\Support\MoneyHelper::format($hpp, 2) ?? '0'))
                                                    ->success()
                                                    ->send();
                                            }),

                                        Forms\Components\Actions\Action::make('fix_hpp_to_harga')
                                            ->label('Jadikan Fix HPP = Harga')
                                            ->icon('heroicon-m-lock-closed')
                                            ->button()
                                            ->outlined()
                                            ->color('info')
                                            ->action(function (Get $get, Set $set) {
                                                $harga = static::cleanNumeric($get('harga'));
                                                if ($harga <= 0) {
                                                    Notification::make()
                                                        ->title('Harga Satuan Belum Diisi')
                                                        ->body('Silakan masukkan harga satuan terlebih dahulu.')
                                                        ->warning()
                                                        ->send();
                                                    return;
                                                }

                                                $set('hpp_per_pcs', $harga);
                                                $set('harga_jual_indikatif', $harga);
                                                $hppData = static::parseHppData($get('kalkulasi_hpp_data'));
                                                if (is_array($hppData)) {
                                                    $hppData['harga_mode'] = 'custom';
                                                    $hppData['fix_hpp_manual'] = $harga;
                                                    $hppData['hpp_per_etiket'] = $harga;
                                                    $hppData['harga_jual_indikatif'] = $harga;
                                                    $set('kalkulasi_hpp_data', json_encode($hppData));
                                                }

                                                static::updateTotals($get, $set, isInsideRow: true);

                                                Notification::make()
                                                    ->title('HPP Disesuaikan')
                                                    ->body('Nilai HPP berhasil ditetapkan sama dengan Harga (Rp ' . (\App\Support\MoneyHelper::format($harga, 2) ?? '0') . ')')
                                                    ->success()
                                                    ->send();
                                            }),
                                    ]),

                                    Forms\Components\Placeholder::make('hpp_summary_badge')
                                        ->hiddenLabel()
                                        ->content(function (Get $get) {
                                            $hpp = (float) ($get('hpp_per_pcs') ?? 0);
                                            $kertasKg = (float) ($get('kebutuhan_kertas_kg') ?? 0);
                                            $kertasMeter = (float) ($get('kebutuhan_kertas_meter') ?? 0);
                                            $hargaIndikatif = (float) ($get('harga_jual_indikatif') ?? 0);

                                            if ($hpp <= 0 && $kertasKg <= 0) {
                                                return new \Illuminate\Support\HtmlString('
                                                    <div style="margin-top: 4px; padding: 8px 12px; border: 1px dashed rgba(156, 163, 175, 0.35); border-radius: 6px; font-size: 11px; color: #9ca3af;">
                                                        HPP & Kebutuhan Kertas belum dikalkulasi. Klik tombol <strong>HPP Produk</strong> di atas untuk menghitung otomatis.
                                                    </div>
                                                ');
                                            }

                                            $hppData = static::parseHppData($get('kalkulasi_hpp_data')) ?? [];
                                            $plateMode = $hppData['plate_mode'] ?? 'manual';
                                            $plateChargeMode = $get('plate_charge_mode') ?: ($hppData['plate_charge_mode'] ?? 'include_in_hpp');
                                            $plateSep = (float) ($get('biaya_plate_terpisah') ?? $hppData['biaya_plate_terpisah'] ?? 0);
                                            $plateHpp = (float) ($hppData['biaya_plate'] ?? 0);
                                            $biayaMesin = (float) ($get('biaya_mesin') ?? $hppData['biaya_mesin'] ?? 0);
                                            $biayaSusut = (float) ($get('biaya_penyusutan') ?? $hppData['biaya_penyusutan'] ?? 0);
                                            $biayaBom = (float) ($get('biaya_bom_pendukung') ?? $hppData['biaya_bom_pendukung'] ?? 0);

                                            $extraSnippets = '';
                                            if ($biayaBom > 0) {
                                                $extraSnippets .= '<span>BOM Pendukung: <strong>Rp ' . number_format($biayaBom, 0, ',', '.') . '</strong></span>';
                                            }
                                            if ($biayaMesin > 0 || $biayaSusut > 0) {
                                                $extraSnippets .= '<span>Mesin + Penyusutan: <strong>Rp ' . number_format($biayaMesin + $biayaSusut, 0, ',', '.') . '</strong></span>';
                                            }

                                            $plateSnippet = '';
                                            if ($plateMode === 'repeat') {
                                                $plateSnippet = '<span style="color: #3b82f6;">Plate: <strong>Repeat Order (Rp 0)</strong></span>';
                                            } elseif ($plateChargeMode === 'separate_charge' && $plateSep > 0) {
                                                $plateSnippet = '<span style="color: #3b82f6;">Plate Terpisah: <strong>Rp ' . number_format($plateSep, 0, ',', '.') . '</strong></span>';
                                            } elseif ($plateHpp > 0) {
                                                $plateSnippet = '<span style="color: #3b82f6;">Plate (Include HPP): <strong>Rp ' . number_format($plateHpp, 0, ',', '.') . '</strong></span>';
                                            }

                                            return new \Illuminate\Support\HtmlString(
                                                '<div style="margin-top: 4px; padding: 8px 14px; border-radius: 8px; border: 1px solid rgba(16,185,129,0.3); background: rgba(16,185,129,0.08); font-size: 12px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; font-variant-numeric: tabular-nums;">'
                                                . '<div style="display: flex; flex-wrap: wrap; align-items: center; gap: 14px;">'
                                                . '<span style="color: #10b981;">Kertas: <strong>' . number_format($kertasKg, 2, ',', '.') . ' kg (' . number_format($kertasMeter, 0, ',', '.') . ' m)</strong></span>'
                                                . $extraSnippets
                                                . '<span style="color: #f59e0b;">HPP Pokok: <strong>Rp ' . number_format($hpp, 2, ',', '.') . ' / pcs</strong></span>'
                                                . '<span style="color: #3b82f6;">Indikatif Jual: <strong>Rp ' . number_format($hargaIndikatif, 2, ',', '.') . ' / pcs</strong></span>'
                                                . $plateSnippet
                                                . '</div>'
                                                . '<span style="font-size: 11px; font-weight: 600; color: #10b981;">HPP Terkalkulasi</span>'
                                                . '</div>'
                                            );
                                        })
                                        ->columnSpanFull(),

                                    Forms\Components\Grid::make(4)->schema([
                                        Forms\Components\TextInput::make('jenis')
                                            ->label('Jenis')
                                            ->placeholder('SKM / SKT'),

                                        Forms\Components\TextInput::make('komponen')
                                            ->label('Komponen')
                                            ->placeholder('Etiket / Inner'),

                                        Forms\Components\TextInput::make('isi')
                                            ->label('Isi (Batang)')
                                            ->placeholder('20'),

                                        Forms\Components\TextInput::make('kertas')
                                            ->label('Kertas')
                                            ->placeholder('Metalize / Ivory'),
                                    ]),

                                    Forms\Components\Grid::make(5)->schema([
                                        Forms\Components\TextInput::make('warna')
                                            ->label('Warna')
                                            ->placeholder('5'),

                                        Forms\Components\TextInput::make('finishing')
                                            ->label('Finishing')
                                            ->placeholder('Spot UV, Cutting')
                                            ->columnSpan(['lg' => 2]),

                                        Forms\Components\TextInput::make('qty')
                                            ->label('Qty (Pcs)')
                                            ->quantityMask(0)
                                            ->default(0)
                                            ->live(debounce: 500)
                                            ->afterStateUpdated(function (Get $get, Set $set) {
                                                $qty = static::cleanNumeric($get('qty'));
                                                $harga = static::cleanNumeric($get('harga'));
                                                $rowTotal = $qty * $harga;
                                                $set('total', \App\Support\MoneyHelper::format($rowTotal, 2) ?? '0');

                                                // Update HPP jika sudah pernah dikalkulasi dan bukan mode custom fix
                                                $hppData = static::parseHppData($get('kalkulasi_hpp_data'));
                                                if (!empty($hppData) && is_array($hppData) && $qty > 0) {
                                                    if (($hppData['harga_mode'] ?? 'indikatif') !== 'custom') {
                                                        $calculator = app(FlexoHppCalculatorService::class);
                                                        $recalc = $calculator->calculate($hppData, $qty);
                                                        $full = array_merge($hppData, $recalc);
                                                        $full['target_order'] = $qty;
                                                        $set('kalkulasi_hpp_data', json_encode($full));
                                                        $set('hpp_per_pcs', $recalc['hpp_per_etiket']);
                                                        $set('harga_jual_indikatif', $recalc['harga_jual_indikatif']);
                                                        $set('total_biaya_order', $recalc['total_biaya_order']);
                                                        $set('biaya_bahan', $recalc['biaya_bahan']);
                                                        $set('biaya_proses', $recalc['biaya_proses_cetak_total']);
                                                        $set('kebutuhan_kertas_kg', $recalc['berat_bahan_teoritis']);
                                                        $set('kebutuhan_kertas_meter', $recalc['total_panjang_bahan']);
                                                    }
                                                }

                                                static::updateTotals($get, $set, isInsideRow: true);
                                            })
                                            ->required(),

                                        Forms\Components\TextInput::make('harga')
                                            ->label('Harga (Rp/pcs)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->live(debounce: 500)
                                            ->afterStateUpdated(function (Get $get, Set $set) {
                                                $qty = static::cleanNumeric($get('qty'));
                                                $harga = static::cleanNumeric($get('harga'));
                                                $rowTotal = $qty * $harga;
                                                $set('total', \App\Support\MoneyHelper::format($rowTotal, 2) ?? '0');

                                                static::updateTotals($get, $set, isInsideRow: true);
                                            })
                                            ->required(),
                                    ]),

                                    Forms\Components\Grid::make(1)->schema([
                                        Forms\Components\TextInput::make('total')
                                            ->label('Total Harga (Rp)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->disabled()
                                            ->dehydrated(true),
                                    ]),
                                ])
                                ->columnSpanFull()
                                ->defaultItems(0),

                            // RINGKASAN BIAYA (SUBTOTAL, BIAYA PLATE TERPISAH, DISKON, GRAND TOTAL)
                            Forms\Components\Section::make('Ringkasan Biaya')
                                ->schema([
                                    Forms\Components\Grid::make(4)->schema([
                                        Forms\Components\TextInput::make('subtotal')
                                            ->label('Subtotal Produk (Rp)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->disabled()
                                            ->dehydrated(true)
                                            ->default(0),

                                        Forms\Components\TextInput::make('biaya_plate_total')
                                            ->label('Biaya Plate Terpisah (Rp)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->disabled()
                                            ->dehydrated(true)
                                            ->default(0)
                                            ->helperText('Otomatis dari kalkulator HPP (mode Tagih Terpisah)'),

                                        Forms\Components\TextInput::make('diskon')
                                            ->label('Diskon (Rp)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->live(debounce: 500)
                                            ->afterStateUpdated(function (Get $get, Set $set) {
                                                static::updateTotals($get, $set);
                                            }),

                                        Forms\Components\TextInput::make('grand_total')
                                            ->label('Total Akhir (Rp)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->disabled()
                                            ->dehydrated(true)
                                            ->default(0),
                                    ]),
                                ])
                                ->compact(),
                        ]),

                    // Tab 3: Terms & Kesepakatan
                    Forms\Components\Tabs\Tab::make('Terms & Conditions')
                        ->icon('heroicon-o-scale')
                        ->schema([
                            Forms\Components\Textarea::make('terms_conditions')
                                ->label('Terms & Conditions')
                                ->rows(5)
                                ->default(OrderConfirmation::defaultTermsConditions())
                                ->columnSpanFull(),

                            Forms\Components\Grid::make(2)->schema([
                                Forms\Components\TextInput::make('disetujui_customer')
                                    ->label('Disetujui Customer (Nama Terang)')
                                    ->placeholder('Nama Penanggung Jawab Customer')
                                    ->default(function (Forms\Get $get) {
                                        $afId = $get('approval_form_id');
                                        if ($afId) {
                                            $af = ApprovalForm::with('customer')->find($afId);
                                            if ($af?->customer) {
                                                return $af->customer->nama_customer;
                                            }
                                        }
                                        $custId = $get('customer_id');
                                        if ($custId) {
                                            $cust = Customer::find($custId);
                                            return $cust?->nama_customer;
                                        }
                                        return null;
                                    }),

                                Forms\Components\TextInput::make('diketahui_ttc')
                                    ->label('Diketahui TTC (Nama / PT)')
                                    ->default('PT. Teknografi Tri Cawanaska'),
                            ]),
                        ]),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('doc_no')
                    ->label('Doc No')
                    ->searchable()
                    ->copyable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('order_id')
                    ->label('Order ID')
                    ->searchable(),

                Tables\Columns\TextColumn::make('customer.nama_customer')
                    ->label('Customer')
                    ->searchable(),

                Tables\Columns\TextColumn::make('tax_type')
                    ->label('Pajak')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => TaxType::label($state))
                    ->color(fn (?string $state): string => TaxType::badgeColor($state)),

                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('grand_total')
                    ->label('Total (Rp)')
                    ->money('IDR')
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'draft'            => 'gray',
                        'sent_to_customer' => 'info',
                        'deal'             => 'success',
                        'partial_so'       => 'warning',
                        'converted_to_so'  => 'primary',
                        'rejected'         => 'danger',
                        default            => 'secondary',
                    })
                    ->formatStateUsing(fn (string $state): string => match ($state) {
                        'draft'            => 'DRAFT',
                        'sent_to_customer' => 'TERKIRIM KE CUSTOMER',
                        'deal'             => 'CUSTOMER DEAL',
                        'partial_so'       => 'SEBAGIAN SO TERBIT',
                        'converted_to_so'  => 'SEMUA SO TERBIT',
                        'rejected'         => 'DITOLAK / BATAL',
                        default            => strtoupper($state),
                    }),

                Tables\Columns\TextColumn::make('so_progress')
                    ->label('Progres SO')
                    ->badge()
                    ->getStateUsing(fn (OrderConfirmation $record) => $record->so_conversion_status['label'])
                    ->color(fn (OrderConfirmation $record) => $record->so_conversion_status['color']),

                \App\Support\Filament\DigitalApprovalUi::approvalBadgeColumn('primary', 'Approval'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('customer_id')
                    ->label('Customer')
                    ->relationship('customer', 'nama_customer'),

                Tables\Filters\SelectFilter::make('tax_type')
                    ->label('Status Pajak')
                    ->options(TaxType::shortOptions()),

                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'draft'            => 'Draft',
                        'sent_to_customer' => 'Terkirim ke Customer',
                        'deal'             => 'Customer Deal',
                        'partial_so'       => 'Sebagian SO Terbit',
                        'converted_to_so'  => 'Semua SO Terbit',
                        'rejected'         => 'Ditolak',
                    ]),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('preview_pdf')
                        ->label('Preview PDF')
                        ->icon('heroicon-o-eye')
                        ->color('info')
                        ->url(fn (OrderConfirmation $record) => route('order-confirmation.preview', $record))
                        ->openUrlInNewTab(),

                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('primary')
                        ->url(fn (OrderConfirmation $record) => route('order-confirmation.download', $record)),

                    Tables\Actions\Action::make('approve_oc')
                        ->label('Approve OC (TTD)')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn (OrderConfirmation $record): bool => ! $record->isDigitallyApproved()
                            && app(\App\Services\Signature\DigitalSignatureService::class)->canApprove(auth()->user(), 'approve_order::confirmation'))
                        ->modalHeading(fn (OrderConfirmation $record): string => "Approve Order Confirmation ({$record->doc_no})")
                        ->modalDescription('Persetujuan ini otomatis memasang tanda tangan digital Anda pada kotak "Diketahui" di PDF Order Confirmation.')
                        ->modalSubmitActionLabel('Setujui & Pasang TTD')
                        ->modalSubmitAction(fn ($action) => $action->color('primary'))
                        ->form([
                            \App\Support\Filament\DigitalApprovalUi::signaturePreviewPlaceholder(),
                            Forms\Components\Textarea::make('approval_note')
                                ->label('Catatan Approval (Opsional)')
                                ->rows(2)
                                ->maxLength(500),
                        ])
                        ->action(function (OrderConfirmation $record, array $data): void {
                            app(\App\Services\Signature\DigitalSignatureService::class)->approve(
                                $record,
                                auth()->user(),
                                'approve_order::confirmation',
                                $data['approval_note'] ?? null,
                                'primary'
                            );

                            if (blank($record->diketahui_ttc)) {
                                $record->updateQuietly(['diketahui_ttc' => 'PT. Teknografi Tri Cawanaska']);
                            }

                            Notification::make()
                                ->title("Order Confirmation {$record->doc_no} disetujui")
                                ->body('Tanda tangan digital Anda otomatis aktif pada dokumen PDF.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('revoke_oc_approval')
                        ->label('Batalkan Approval')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('warning')
                        ->visible(fn (OrderConfirmation $record): bool => $record->isDigitallyApproved()
                            && app(\App\Services\Signature\DigitalSignatureService::class)->canApprove(auth()->user(), 'approve_order::confirmation'))
                        ->requiresConfirmation()
                        ->modalHeading('Batalkan Approval Order Confirmation')
                        ->modalDescription('Tanda tangan digital akan dicabut dari dokumen PDF sampai disetujui ulang.')
                        ->form([
                            Forms\Components\Textarea::make('revoke_reason')
                                ->label('Alasan Pembatalan')
                                ->required()
                                ->rows(2)
                                ->maxLength(500),
                        ])
                        ->action(function (OrderConfirmation $record, array $data): void {
                            app(\App\Services\Signature\DigitalSignatureService::class)->revoke(
                                $record,
                                auth()->user(),
                                'approve_order::confirmation',
                                $data['revoke_reason'] ?? null,
                                'primary'
                            );

                            Notification::make()
                                ->title("Approval OC {$record->doc_no} dibatalkan")
                                ->body('TTD digital pada dokumen PDF telah dicabut.')
                                ->warning()
                                ->send();
                        }),

                    // ACTION DEAL -> LANJUT KE CREATE SALES ORDER
                    Tables\Actions\Action::make('deal_convert')
                        ->label('Deal -> Create SO')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Customer Deal & Lanjut Buat Sales Order')
                        ->modalDescription('Apakah Customer telah menyetujui Order Confirmation ini? Status Order Confirmation akan ditandai DEAL dan Anda akan langsung diarahkan ke form pembuatan Sales Order untuk melengkapi data komersial dan BOM.')
                        ->modalSubmitActionLabel('Ya, Lanjut ke Form Sales Order')
                        ->visible(fn (OrderConfirmation $record) => !in_array($record->status, ['converted_to_so', 'rejected']))
                        ->action(function (OrderConfirmation $record) {
                            $marketingService = app(\App\Services\Marketing\MarketingWorkflowService::class);
                            $progress = $marketingService->getOrderConfirmationProgress($record);

                            if ($progress['unconverted_count'] === 0 && $record->sales_order_id && $record->salesOrder) {
                                Notification::make()
                                    ->title('Semua Item Sales Order Sudah Dibuat')
                                    ->body("Semua item dalam Order Confirmation ini sudah terhubung ke Sales Order. Mengarahkan ke halaman edit Sales Order terakhir ({$record->salesOrder->no_sales_order})...")
                                    ->warning()
                                    ->send();

                                return redirect(SalesOrderResource::getUrl('edit', ['record' => $record->sales_order_id]));
                            }

                            $record->update(['status' => 'deal']);

                            Notification::make()
                                ->title('Status Order Confirmation: Customer Deal')
                                ->body('Silakan periksa dan lengkapi data Sales Order (mata uang, syarat pembayaran, toleransi, dll) sebelum disimpan.')
                                ->success()
                                ->send();

                            return redirect(SalesOrderResource::getUrl('create', ['oc_id' => $record->id]));
                        }),

                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make(),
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
                    Tables\Actions\DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'customer',
                'items',
                'salesOrders',
                'digitalApprovals',
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListOrderConfirmations::route('/'),
            'create' => Pages\CreateOrderConfirmation::route('/create'),
            'edit'   => Pages\EditOrderConfirmation::route('/{record}/edit'),
        ];
    }
}
