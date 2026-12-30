<?php

namespace App\Filament\Admin\Resources\OrderConfirmationResource\Schemas;

use App\Models\FinishGoodItem;
use App\Models\FinishGoodItemMaterial;
use App\Models\MasterMaterialPlate;
use App\Models\MasterPrinting;
use App\Models\MesinDieMaking;
use App\Models\MesinFinis;
use App\Models\PracetakPlateArchive;
use App\Services\Costing\FlexoHppCalculatorService;
use App\Services\Pracetak\PracetakCostingService;
use App\Support\MoneyHelper;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Illuminate\Contracts\View\View;
use Illuminate\Support\HtmlString;

class FlexoHppModalSchema
{
    /**
     * Memo kalkulasi per request agar beberapa Placeholder readout dalam satu render tidak menghitung ulang.
     *
     * @var array<string, array<string, mixed>>
     */
    protected static array $liveMemo = [];

    /**
     * Kumpulkan payload kalkulasi dari state modal (mendukung pemanggilan dari root maupun dari dalam Repeater via $prefix = '../../').
     *
     * @return array<string, mixed>
     */
    protected static function collectPayload(Get $get, string $prefix = ''): array
    {
        return [
            'panjang_etiket_jadi' => (float) ($get($prefix . 'panjang_etiket_jadi') ?? 0),
            'lebar_etiket_jadi' => (float) ($get($prefix . 'lebar_etiket_jadi') ?? 0),
            'lebihan_cetak_panjang' => (float) ($get($prefix . 'lebihan_cetak_panjang') ?? FlexoHppCalculatorService::DEFAULT_ALLOWANCE_PANJANG),
            'lebihan_cetak_lebar' => (float) ($get($prefix . 'lebihan_cetak_lebar') ?? FlexoHppCalculatorService::DEFAULT_ALLOWANCE_LEBAR),
            'lebihan_lebar_bahan' => (float) ($get($prefix . 'lebihan_lebar_bahan') ?? FlexoHppCalculatorService::DEFAULT_ALLOWANCE_WEB),
            'jumlah_etiket_sepanjang_repeat' => (int) ($get($prefix . 'jumlah_etiket_sepanjang_repeat') ?? 2),
            'jumlah_etiket_sepanjang_lebar' => (int) ($get($prefix . 'jumlah_etiket_sepanjang_lebar') ?? 2),
            'repeat_cylinder' => (float) ($get($prefix . 'repeat_cylinder') ?? FlexoHppCalculatorService::DEFAULT_REPEAT_CYLINDER),
            'waste_setting' => (float) ($get($prefix . 'waste_setting') ?? FlexoHppCalculatorService::DEFAULT_WASTE_SETTING),
            'waste_tambahan_persen' => (float) ($get($prefix . 'waste_tambahan_persen') ?? FlexoHppCalculatorService::DEFAULT_WASTE_PERSEN),
            'gramatur_kertas' => (float) ($get($prefix . 'gramatur_kertas') ?? FlexoHppCalculatorService::DEFAULT_GRAMATUR),
            'harga_bahan_per_kg' => (float) (MoneyHelper::clean($get($prefix . 'harga_bahan_per_kg')) ?? 0),
            'harga_bahan_per_meter' => (float) (MoneyHelper::clean($get($prefix . 'harga_bahan_per_meter')) ?? 0),
            'basis_harga_bahan' => $get($prefix . 'basis_harga_bahan') ?? 'kg',
            'bom_materials' => is_array($get($prefix . 'bom_materials')) ? $get($prefix . 'bom_materials') : [],
            'master_printing_id' => $get($prefix . 'master_printing_id'),
            'kecepatan_cetak' => (float) ($get($prefix . 'kecepatan_cetak') ?? FlexoHppCalculatorService::DEFAULT_KECEPATAN_CETAK),
            'waktu_setup' => (float) ($get($prefix . 'waktu_setup') ?? FlexoHppCalculatorService::DEFAULT_WAKTU_SETUP),
            'tarif_mesin_per_jam' => (float) (MoneyHelper::clean($get($prefix . 'tarif_mesin_per_jam')) ?? 0),
            'tarif_penyusutan_per_jam' => (float) (MoneyHelper::clean($get($prefix . 'tarif_penyusutan_per_jam')) ?? 0),
            'extra_machines' => is_array($get($prefix . 'extra_machines')) ? $get($prefix . 'extra_machines') : [],
            'biaya_tinta_total' => (float) (MoneyHelper::clean($get($prefix . 'biaya_tinta_total')) ?? 0),
            'biaya_plate' => (float) (MoneyHelper::clean($get($prefix . 'biaya_plate')) ?? 0),
            'plate_mode' => $get($prefix . 'plate_mode') ?? 'manual',
            'plate_charge_mode' => $get($prefix . 'plate_charge_mode') ?? 'include_in_hpp',
            'plate_margin_persen' => (float) ($get($prefix . 'plate_margin_persen') ?? 0),
            'master_material_plate_id' => $get($prefix . 'master_material_plate_id'),
            'plate_archive_id' => $get($prefix . 'plate_archive_id'),
            'plate_jumlah_warna' => (int) ($get($prefix . 'plate_jumlah_warna') ?? 4),
            'plate_margin_potong_cm' => (float) ($get($prefix . 'plate_margin_potong_cm') ?? PracetakCostingService::DEFAULT_MARGIN_PLATE_CM),
            'plate_toleransi_persen' => (float) ($get($prefix . 'plate_toleransi_persen') ?? PracetakCostingService::DEFAULT_TOLERANSI_RUSAK_PERSEN),
            'plate_biaya_design' => (float) (MoneyHelper::clean($get($prefix . 'plate_biaya_design')) ?? 0),
            'plate_biaya_prove' => (float) (MoneyHelper::clean($get($prefix . 'plate_biaya_prove')) ?? 0),
            'plate_tarif_proses' => (float) (MoneyHelper::clean($get($prefix . 'plate_tarif_proses')) ?? 0),
            'biaya_tenaga_kerja' => (float) (MoneyHelper::clean($get($prefix . 'biaya_tenaga_kerja')) ?? 0),
            'overhead_mode' => $get($prefix . 'overhead_mode') ?? 'nominal',
            'overhead_persen' => (float) ($get($prefix . 'overhead_persen') ?? 0),
            'biaya_overhead' => (float) (MoneyHelper::clean($get($prefix . 'biaya_overhead')) ?? 0),
            'margin_persen' => (float) ($get($prefix . 'margin_persen') ?? 0),
        ];
    }

    /**
     * Hitung kalkulasi live ter-memo untuk tampilan readout di seluruh tab.
     *
     * @return array<string, mixed>
     */
    protected static function calculateLive(Get $get, string $prefix = ''): array
    {
        $target = (float) ($get($prefix . 'target_order') ?: 100000);
        if ($target <= 0) {
            $target = 100000;
        }

        $payload = self::collectPayload($get, $prefix);
        $hash = md5($target . '|' . json_encode($payload));

        if (! isset(self::$liveMemo[$hash])) {
            if (count(self::$liveMemo) > 20) {
                self::$liveMemo = [];
            }
            self::$liveMemo[$hash] = app(FlexoHppCalculatorService::class)->calculate($payload, $target);
        }

        return self::$liveMemo[$hash];
    }

    /**
     * Helper untuk memicu kalkulasi ulang secara live saat field input di modal diubah.
     */
    public static function triggerLiveRecalculate(Get $get, Set $set, ?float $targetOrder = null, string $prefix = ''): void
    {
        $target = $targetOrder ?? (float) ($get($prefix . 'target_order') ?: 100000);
        if ($target <= 0) {
            $target = 100000;
        }

        self::$liveMemo = [];
        $calculator = app(FlexoHppCalculatorService::class);
        $result = $calculator->calculate(self::collectPayload($get, $prefix), $target);

        $set($prefix . 'lebar_bahan', $result['lebar_bahan']);
        $set($prefix . 'panjang_cetak_pitch', $result['panjang_cetak_pitch']);
        $set($prefix . 'panjang_kebutuhan_per_repeat', $result['panjang_kebutuhan_per_repeat']);
        $set($prefix . 'sisa_repeat', $result['sisa_repeat']);
        $set($prefix . 'status_panjang_repeat', $result['status_panjang_repeat']);

        $set($prefix . 'etiket_per_repeat', $result['etiket_per_repeat']);
        $set($prefix . 'repeat_yang_dibutuhkan', $result['repeat_yang_dibutuhkan']);
        $set($prefix . 'panjang_produksi_teoritis', $result['panjang_produksi_teoritis']);
        $set($prefix . 'total_panjang_bahan', $result['total_panjang_bahan']);
        $set($prefix . 'berat_bahan_teoritis', $result['berat_bahan_teoritis']);

        if (($get($prefix . 'basis_harga_bahan') ?? 'kg') === 'meter') {
            $set($prefix . 'harga_bahan_per_kg', MoneyHelper::format($result['harga_bahan_per_kg'], 2) ?? '0');
        } else {
            $set($prefix . 'harga_bahan_per_meter', MoneyHelper::format($result['harga_bahan_per_meter'], 2) ?? '0');
        }

        $set($prefix . 'biaya_bahan', $result['biaya_bahan']);
        $set($prefix . 'biaya_bahan_per_etiket', $result['biaya_bahan_per_etiket']);
        $set($prefix . 'biaya_bom_pendukung', $result['biaya_bom_pendukung']);
        $set($prefix . 'biaya_bom_per_etiket', $result['biaya_bom_per_etiket']);

        $set($prefix . 'plate_estimasi_sheet', $result['plate_estimasi_sheet']);
        $set($prefix . 'plate_harga_per_sheet', $result['plate_harga_per_sheet']);
        $set($prefix . 'plate_estimasi_material', $result['plate_estimasi_material']);
        $set($prefix . 'plate_estimasi_proses', $result['plate_estimasi_proses']);
        if (($get($prefix . 'plate_mode') ?? 'manual') !== 'manual') {
            $set($prefix . 'biaya_plate', MoneyHelper::format($result['biaya_plate'], 2) ?? '0');
        }
        $set($prefix . 'biaya_plate_terpisah', $result['biaya_plate_terpisah']);

        $set($prefix . 'waktu_cetak', $result['waktu_cetak']);
        $set($prefix . 'total_waktu_mesin', $result['total_waktu_mesin']);
        $set($prefix . 'biaya_mesin', $result['biaya_mesin']);
        $set($prefix . 'biaya_penyusutan', $result['biaya_penyusutan']);
        $set($prefix . 'biaya_proses_cetak_total', $result['biaya_proses_cetak_total']);
        $set($prefix . 'biaya_proses_per_etiket', $result['biaya_proses_per_etiket']);

        if (($get($prefix . 'overhead_mode') ?? 'nominal') === 'persen') {
            $set($prefix . 'biaya_overhead', MoneyHelper::format($result['biaya_overhead'], 2) ?? '0');
        }

        $set($prefix . 'total_biaya_order', $result['total_biaya_order']);
        $set($prefix . 'hpp_per_etiket', $result['hpp_per_etiket']);
        $set($prefix . 'harga_jual_indikatif', $result['harga_jual_indikatif']);
        $set($prefix . 'terbilang_total_biaya', $result['terbilang_total_biaya']);
    }

    /**
     * Schema Form Modal Kalkulator HPP Full Costing (Bahan, BOM, Mesin, Penyusutan, Plate, Overhead).
     *
     * @return array<int, mixed>
     */
    public static function getFormSchema(): array
    {
        return [
            Hidden::make('target_order'),
            Hidden::make('finish_good_item_id'),
            Hidden::make('basis_harga_bahan')->default('kg'),
            Hidden::make('terbilang_total_biaya'),
            Hidden::make('lebar_bahan'),
            Hidden::make('panjang_cetak_pitch'),
            Hidden::make('panjang_kebutuhan_per_repeat'),
            Hidden::make('sisa_repeat'),
            Hidden::make('status_panjang_repeat'),
            Hidden::make('etiket_per_repeat'),
            Hidden::make('repeat_yang_dibutuhkan'),
            Hidden::make('panjang_produksi_teoritis'),
            Hidden::make('total_panjang_bahan'),
            Hidden::make('berat_bahan_teoritis'),
            Hidden::make('biaya_bahan'),
            Hidden::make('biaya_bahan_per_etiket'),
            Hidden::make('biaya_bom_pendukung'),
            Hidden::make('biaya_bom_per_etiket'),
            Hidden::make('plate_estimasi_sheet'),
            Hidden::make('plate_harga_per_sheet'),
            Hidden::make('plate_estimasi_material'),
            Hidden::make('plate_estimasi_proses'),
            Hidden::make('biaya_plate_terpisah'),
            Hidden::make('waktu_cetak'),
            Hidden::make('total_waktu_mesin'),
            Hidden::make('biaya_mesin'),
            Hidden::make('biaya_penyusutan'),
            Hidden::make('biaya_proses_cetak_total'),
            Hidden::make('biaya_proses_per_etiket'),
            Hidden::make('total_biaya_order'),
            Hidden::make('hpp_per_etiket'),
            Hidden::make('harga_jual_indikatif'),

            Placeholder::make('header_info')
                ->hiddenLabel()
                ->content(function (Get $get): View {
                    $calc = self::calculateLive($get);
                    $printingId = $get('master_printing_id');
                    $printingName = $printingId
                        ? (MasterPrinting::whereKey($printingId)->value('nama_mesin') ?? FlexoHppCalculatorService::DEFAULT_MESIN)
                        : FlexoHppCalculatorService::DEFAULT_MESIN;

                    $bomRows = is_array($get('bom_materials')) ? $get('bom_materials') : [];
                    $zeroBom = collect($bomRows)->filter(fn ($r) => (float) ($r['qty_per_etiket'] ?? 0) <= 0)->count();

                    return view('filament.admin.partials.hpp-modal.live-summary-bar', [
                        'calc' => $calc,
                        'printingName' => $printingName,
                        'bomCount' => count($bomRows),
                        'zeroBomCount' => $zeroBom,
                        'marginPersen' => (float) ($get('margin_persen') ?? 0),
                    ]);
                })
                ->columnSpanFull(),

            Tabs::make('HppTabs')
                ->contained(false)
                ->tabs([
                    Tabs\Tab::make('1. Layout')
                        ->icon('heroicon-o-view-columns')
                        ->schema([
                            Section::make('Ukuran Etiket & Susunan Repeat')
                                ->description('Isi ukuran etiket jadi (cm) serta jumlah susunan per repeat dan lane.')
                                ->compact()
                                ->schema([
                                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                                        TextInput::make('panjang_etiket_jadi')
                                            ->label('Panjang Etiket (cm)')
                                            ->numeric()
                                            ->helperText('Arah jalan bahan')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('lebar_etiket_jadi')
                                            ->label('Lebar Etiket (cm)')
                                            ->numeric()
                                            ->helperText('Melintang web')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('jumlah_etiket_sepanjang_repeat')
                                            ->label('Etiket / Repeat')
                                            ->numeric()
                                            ->default(2)
                                            ->helperText('Sepanjang keliling')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('jumlah_etiket_sepanjang_lebar')
                                            ->label('Jumlah Lane / Jalur')
                                            ->numeric()
                                            ->default(2)
                                            ->helperText('Baris melintang web')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                    ]),
                                ]),

                            Section::make('Cylinder & Allowance Mesin')
                                ->description(fn (Get $get): string => 'Repeat '
                                    . number_format((float) ($get('repeat_cylinder') ?? FlexoHppCalculatorService::DEFAULT_REPEAT_CYLINDER), 2, ',', '.')
                                    . ' cm · Pitch +'
                                    . number_format((float) ($get('lebihan_cetak_panjang') ?? FlexoHppCalculatorService::DEFAULT_ALLOWANCE_PANJANG), 2, ',', '.')
                                    . ' cm · Lebar +'
                                    . number_format((float) ($get('lebihan_cetak_lebar') ?? FlexoHppCalculatorService::DEFAULT_ALLOWANCE_LEBAR), 2, ',', '.')
                                    . ' cm · Tepi Web +'
                                    . number_format((float) ($get('lebihan_lebar_bahan') ?? FlexoHppCalculatorService::DEFAULT_ALLOWANCE_WEB), 1, ',', '.')
                                    . ' cm')
                                ->collapsible()
                                ->collapsed()
                                ->compact()
                                ->schema([
                                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                                        TextInput::make('repeat_cylinder')
                                            ->label('Repeat Cylinder (cm)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_REPEAT_CYLINDER)
                                            ->helperText('Standar Zonten: 41.28 cm')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('lebihan_cetak_panjang')
                                            ->label('Lebihan Panjang (cm)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_ALLOWANCE_PANJANG)
                                            ->helperText('Default: 0.3 cm')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('lebihan_cetak_lebar')
                                            ->label('Lebihan Lebar (cm)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_ALLOWANCE_LEBAR)
                                            ->helperText('Default: 0.3 cm')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('lebihan_lebar_bahan')
                                            ->label('Lebihan Tepi Web (cm)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_ALLOWANCE_WEB)
                                            ->helperText('Default: 2.0 cm')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                    ]),
                                ]),

                            Placeholder::make('layout_analysis_readout')
                                ->hiddenLabel()
                                ->content(function (Get $get): View {
                                    $calc = self::calculateLive($get);
                                    $sisa = (float) ($calc['sisa_repeat'] ?? 0);
                                    $fits = $sisa >= 0;

                                    return view('filament.admin.partials.hpp-modal.readout-strip', [
                                        'title' => 'Hasil Analisis Layout Cylinder',
                                        'badgeText' => $fits ? 'Muat di Cylinder' : 'Melebihi Repeat (Oversize)',
                                        'badgeTone' => $fits ? 'emerald' : 'rose',
                                        'columns' => 4,
                                        'metrics' => [
                                            [
                                                'label' => 'Lebar Bahan / Web',
                                                'value' => number_format((float) ($calc['lebar_bahan'] ?? 0), 2, ',', '.') . ' cm',
                                            ],
                                            [
                                                'label' => 'Panjang Cetak / Pitch',
                                                'value' => number_format((float) ($calc['panjang_cetak_pitch'] ?? 0), 2, ',', '.') . ' cm',
                                            ],
                                            [
                                                'label' => 'Kebutuhan / Repeat',
                                                'value' => number_format((float) ($calc['panjang_kebutuhan_per_repeat'] ?? 0), 2, ',', '.') . ' cm',
                                            ],
                                            [
                                                'label' => 'Sisa Repeat',
                                                'value' => number_format($sisa, 2, ',', '.') . ' cm',
                                                'tone' => $fits ? 'pos' : 'neg',
                                            ],
                                        ],
                                    ]);
                                }),
                        ]),

                    Tabs\Tab::make('2. Kertas & BOM')
                        ->icon('heroicon-o-document-text')
                        ->schema([
                            Section::make('Kertas Utama (Flexo)')
                                ->description('Isi gramatur, harga kertas per kg atau per meter, dan toleransi waste.')
                                ->compact()
                                ->schema([
                                    Grid::make(['default' => 1, 'sm' => 3])->schema([
                                        TextInput::make('gramatur_kertas')
                                            ->label('Gramatur (GSM)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_GRAMATUR)
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('harga_bahan_per_kg')
                                            ->label('Harga Bahan / Kg')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(FlexoHppCalculatorService::DEFAULT_HARGA_BAHAN)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function (Get $get, Set $set) {
                                                $set('basis_harga_bahan', 'kg');
                                                self::triggerLiveRecalculate($get, $set);
                                            }),

                                        TextInput::make('harga_bahan_per_meter')
                                            ->label('Harga Bahan / Meter')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function (Get $get, Set $set) {
                                                $set('basis_harga_bahan', 'meter');
                                                self::triggerLiveRecalculate($get, $set);
                                            }),
                                    ]),

                                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                                        TextInput::make('waste_setting')
                                            ->label('Waste Setting Awal (meter)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_WASTE_SETTING)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('waste_tambahan_persen')
                                            ->label('Waste Produksi (%)')
                                            ->numeric()
                                            ->suffix('%')
                                            ->default(FlexoHppCalculatorService::DEFAULT_WASTE_PERSEN)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                    ]),

                                    Placeholder::make('kertas_readout')
                                        ->hiddenLabel()
                                        ->content(function (Get $get): View {
                                            $calc = self::calculateLive($get);

                                            return view('filament.admin.partials.hpp-modal.readout-strip', [
                                                'title' => 'Kebutuhan & Biaya Kertas (Otomatis)',
                                                'columns' => 6,
                                                'metrics' => [
                                                    [
                                                        'label' => 'Etiket / Repeat',
                                                        'value' => number_format((int) ($calc['etiket_per_repeat'] ?? 0), 0, ',', '.') . ' pcs',
                                                    ],
                                                    [
                                                        'label' => 'Total Repeat',
                                                        'value' => number_format((int) ($calc['repeat_yang_dibutuhkan'] ?? 0), 0, ',', '.') . 'x',
                                                    ],
                                                    [
                                                        'label' => 'Panjang Web',
                                                        'value' => number_format((float) ($calc['total_panjang_bahan'] ?? 0), 1, ',', '.') . ' m',
                                                        'sub' => 'Teoritis ' . number_format((float) ($calc['panjang_produksi_teoritis'] ?? 0), 1, ',', '.') . ' m',
                                                    ],
                                                    [
                                                        'label' => 'Berat Kertas',
                                                        'value' => number_format((float) ($calc['berat_bahan_teoritis'] ?? 0), 2, ',', '.') . ' kg',
                                                    ],
                                                    [
                                                        'label' => 'Total Biaya Kertas',
                                                        'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_bahan'] ?? 0, 2) ?? '0'),
                                                    ],
                                                    [
                                                        'label' => 'Kertas / Etiket',
                                                        'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_bahan_per_etiket'] ?? 0, 2) ?? '0'),
                                                        'tone' => 'accent',
                                                    ],
                                                ],
                                            ]);
                                        }),
                                ]),

                            Section::make('Material BOM Pendukung')
                                ->description('Tinta, lem, foil, laminasi, dus, dan bahan pendukung lain dari Master Finish Good. Kertas utama otomatis dikecualikan agar tidak dobel hitung.')
                                ->compact()
                                ->headerActions([
                                    Action::make('reload_bom_materials')
                                        ->label('Tarik Ulang BOM')
                                        ->icon('heroicon-o-arrow-path')
                                        ->color('gray')
                                        ->outlined()
                                        ->size('sm')
                                        ->visible(fn (Get $get) => filled($get('finish_good_item_id')))
                                        ->action(function (Get $get, Set $set): void {
                                            $fg = FinishGoodItem::with('materials.material.satuan')->find($get('finish_good_item_id'));
                                            $rows = FlexoHppCalculatorService::buildBomMaterialsPayload($fg);
                                            $set('bom_materials', $rows);
                                            self::triggerLiveRecalculate($get, $set);
                                        }),
                                ])
                                ->schema([
                                    Placeholder::make('bom_legacy_warning')
                                        ->hiddenLabel()
                                        ->visible(function (Get $get): bool {
                                            $rows = is_array($get('bom_materials')) ? $get('bom_materials') : [];

                                            return collect($rows)->contains(fn ($r) => (float) ($r['qty_per_etiket'] ?? 0) <= 0);
                                        })
                                        ->content(new HtmlString(
                                            '<div class="hpp-ui"><div class="hpp-alert hpp-alert-amber">'
                                            . '<strong>Perhatian BOM:</strong> Ada material BOM dengan Qty per 1 etiket = 0. Buka baris material di bawah untuk mengisi simulasi Qty atau lengkapi di Master Finish Good.'
                                            . '</div></div>'
                                        )),

                                    Repeater::make('bom_materials')
                                        ->hiddenLabel()
                                        ->default([])
                                        ->collapsible()
                                        ->collapsed(true)
                                        ->addActionLabel('Tambah Material Manual')
                                        ->itemLabel(function (array $state, Get $get): string {
                                            $nama = $state['nama_material'] ?? 'Material';
                                            $qty = (float) ($state['qty_per_etiket'] ?? 0);
                                            $satuan = $state['satuan'] ?? 'unit';

                                            if (! empty($state['is_kertas_utama'])) {
                                                return "{$nama} · Kertas Utama (via Flexo)";
                                            }

                                            $inc = array_key_exists('include_in_hpp', $state) ? (bool) $state['include_in_hpp'] : true;
                                            if (! $inc) {
                                                return "{$nama} · Dikecualikan";
                                            }

                                            $qtyTxt = $qty > 0
                                                ? FinishGoodItemMaterial::formatPrecisionQty($qty) . " {$satuan}/pcs"
                                                : 'Qty = 0';

                                            $target = max(1.0, (float) ($get('target_order') ?: 100000));
                                            $waste = max(0.0, (float) ($state['waste'] ?? 0));
                                            $harga = max(0.0, (float) (MoneyHelper::clean($state['harga_satuan'] ?? 0) ?? 0));
                                            $sub = $target * $qty * (1.0 + ($waste / 100.0)) * $harga;
                                            $subTxt = $sub > 0 ? ' · Rp ' . (MoneyHelper::format($sub, 0) ?? '0') : '';

                                            return "{$nama} ({$qtyTxt}){$subTxt}";
                                        })
                                        ->live()
                                        ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set))
                                        ->schema([
                                            Hidden::make('master_item_id'),
                                            Hidden::make('is_kertas_utama')->default(false),
                                            Hidden::make('harga_source'),

                                            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 5])->schema([
                                                TextInput::make('nama_material')
                                                    ->label('Nama Material')
                                                    ->required()
                                                    ->columnSpan(['lg' => 2]),

                                                TextInput::make('qty_per_etiket')
                                                    ->label('Qty / Etiket')
                                                    ->numeric()
                                                    ->step('0.000001')
                                                    ->minValue(0)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set, null, '../../')),

                                                TextInput::make('waste')
                                                    ->label('Waste (%)')
                                                    ->numeric()
                                                    ->suffix('%')
                                                    ->minValue(0)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set, null, '../../')),

                                                TextInput::make('satuan')
                                                    ->label('Satuan')
                                                    ->default('unit'),
                                            ]),

                                            Grid::make(['default' => 1, 'sm' => 3])->schema([
                                                TextInput::make('harga_satuan')
                                                    ->label('Harga Referensi / Satuan')
                                                    ->prefix('Rp')
                                                    ->currencyMask(2)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set, null, '../../')),

                                                Toggle::make('include_in_hpp')
                                                    ->label('Hitung ke HPP')
                                                    ->default(true)
                                                    ->disabled(fn (Get $get) => (bool) ($get('is_kertas_utama') ?? false))
                                                    ->dehydrated(true)
                                                    ->live()
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set, null, '../../'))
                                                    ->helperText(fn (Get $get) => (bool) ($get('is_kertas_utama') ?? false)
                                                        ? 'Sudah dihitung pada Kertas Flexo.'
                                                        : 'Matikan jika bahan ditanggung customer.'),

                                                Placeholder::make('bom_row_total')
                                                    ->label('Kebutuhan & Subtotal')
                                                    ->content(function (Get $get): HtmlString {
                                                        $target = max(1.0, (float) ($get('../../target_order') ?: 100000));
                                                        $qty = max(0.0, (float) ($get('qty_per_etiket') ?? 0));
                                                        $waste = max(0.0, (float) ($get('waste') ?? 0));
                                                        $harga = max(0.0, (float) (MoneyHelper::clean($get('harga_satuan') ?? 0) ?? 0));
                                                        $satuan = (string) ($get('satuan') ?? 'unit');
                                                        $isMainPaper = (bool) ($get('is_kertas_utama') ?? false);
                                                        $inc = ! $isMainPaper && (bool) ($get('include_in_hpp') ?? true);

                                                        $bruto = $target * $qty * (1.0 + ($waste / 100.0));
                                                        $sub = $inc ? ($bruto * $harga) : 0.0;

                                                        return new HtmlString(
                                                            '<div class="hpp-ui" style="font-size: 12px; line-height: 1.5; color: var(--hpp-text-sec);">'
                                                            . 'Bruto: <strong style="color: var(--hpp-text);">' . FinishGoodItemMaterial::formatPrecisionQty($bruto) . ' ' . e($satuan) . '</strong><br>'
                                                            . 'Subtotal: <strong style="color: var(--hpp-text);">Rp ' . (MoneyHelper::format($sub, 2) ?? '0') . '</strong>'
                                                            . '</div>'
                                                        );
                                                    }),
                                            ]),
                                        ]),

                                    Placeholder::make('bom_summary_readout')
                                        ->hiddenLabel()
                                        ->content(function (Get $get): View {
                                            $calc = self::calculateLive($get);

                                            return view('filament.admin.partials.hpp-modal.readout-strip', [
                                                'columns' => 2,
                                                'metrics' => [
                                                    [
                                                        'label' => 'Total Material BOM Pendukung',
                                                        'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_bom_pendukung'] ?? 0, 2) ?? '0'),
                                                    ],
                                                    [
                                                        'label' => 'Biaya BOM Pendukung / Etiket',
                                                        'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_bom_per_etiket'] ?? 0, 2) ?? '0'),
                                                        'tone' => 'accent',
                                                    ],
                                                ],
                                            ]);
                                        }),
                                ]),
                        ]),

                    Tabs\Tab::make('3. Mesin & Plate')
                        ->icon('heroicon-o-cog-6-tooth')
                        ->schema([
                            Section::make('Mesin Printing Utama')
                                ->description('Pilih mesin dari Master Printing untuk mengisi kecepatan, setup, tarif operasional, dan penyusutan otomatis.')
                                ->compact()
                                ->schema([
                                    Select::make('master_printing_id')
                                        ->label('Mesin Printing')
                                        ->options(function () {
                                            return MasterPrinting::query()
                                                ->orderBy('nama_mesin')
                                                ->get()
                                                ->mapWithKeys(function (MasterPrinting $m): array {
                                                    $ops = MoneyHelper::format($m->tarif_operasional_per_jam, 0) ?? '0';
                                                    $dep = MoneyHelper::format($m->penyusutan_per_jam, 0) ?? '0';

                                                    return [
                                                        $m->id => "{$m->nama_mesin} ({$m->jenis_mesin} · Ops Rp {$ops}/jam · Susut Rp {$dep}/jam)",
                                                    ];
                                                });
                                        })
                                        ->searchable()
                                        ->preload()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                            if ($state) {
                                                $mesin = MasterPrinting::find($state);
                                                if ($mesin) {
                                                    if ((float) $mesin->kecepatan_standar > 0) {
                                                        $set('kecepatan_cetak', (float) $mesin->kecepatan_standar);
                                                    }
                                                    if ((float) $mesin->waktu_setup_default > 0) {
                                                        $set('waktu_setup', (float) $mesin->waktu_setup_default);
                                                    }
                                                    $set('tarif_mesin_per_jam', MoneyHelper::format($mesin->tarif_operasional_per_jam, 2) ?? '0');
                                                    $set('tarif_penyusutan_per_jam', MoneyHelper::format($mesin->penyusutan_per_jam, 2) ?? '0');
                                                }
                                            }
                                            self::triggerLiveRecalculate($get, $set);
                                        }),

                                    Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                                        TextInput::make('kecepatan_cetak')
                                            ->label('Kecepatan (m/menit)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_KECEPATAN_CETAK)
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('waktu_setup')
                                            ->label('Waktu Setup (menit)')
                                            ->numeric()
                                            ->default(FlexoHppCalculatorService::DEFAULT_WAKTU_SETUP)
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('tarif_mesin_per_jam')
                                            ->label('Operasional / Jam')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->helperText('Listrik, maint., operator')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('tarif_penyusutan_per_jam')
                                            ->label('Penyusutan / Jam')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->helperText('Depresiasi aset mesin')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                    ]),

                                    Grid::make(['default' => 1, 'sm' => 2])->schema([
                                        TextInput::make('biaya_tenaga_kerja')
                                            ->label('Tenaga Kerja Tambahan (Opsional)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('biaya_tinta_total')
                                            ->label('Tinta / Bahan Manual Tambahan (Opsional)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->helperText('Isi 0 jika tinta sudah masuk di BOM Tab 2.')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                    ]),
                                ]),

                            Section::make('Proses Mesin Lanjutan (Die Making & Finishing)')
                                ->description(function (Get $get): string {
                                    $rows = is_array($get('extra_machines')) ? $get('extra_machines') : [];
                                    if (empty($rows)) {
                                        return 'Opsional: tambahkan mesin pond, emboss, foil, atau finishing jika digunakan.';
                                    }

                                    return count($rows) . ' mesin lanjutan aktif masuk ke perhitungan operasional dan penyusutan.';
                                })
                                ->collapsible()
                                ->collapsed(fn (Get $get): bool => empty($get('extra_machines')))
                                ->compact()
                                ->schema([
                                    Repeater::make('extra_machines')
                                        ->hiddenLabel()
                                        ->default([])
                                        ->addActionLabel('Tambah Mesin Lanjutan')
                                        ->collapsible()
                                        ->itemLabel(function (array $state): string {
                                            $nama = $state['nama_mesin'] ?? 'Mesin Lanjutan';
                                            $jam = round((float) ($state['durasi_jam'] ?? 0), 2);
                                            $station = match ($state['station'] ?? 'manual') {
                                                'die_making' => 'Die Making',
                                                'finishing' => 'Finishing',
                                                default => 'Proses Lain',
                                            };

                                            return "{$station}: {$nama} ({$jam} jam)";
                                        })
                                        ->live()
                                        ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set))
                                        ->schema([
                                            Grid::make(['default' => 1, 'sm' => 3])->schema([
                                                Select::make('station')
                                                    ->label('Stasiun Proses')
                                                    ->options([
                                                        'die_making' => 'Die Making',
                                                        'finishing' => 'Finishing',
                                                        'manual' => 'Proses Lain (Manual)',
                                                    ])
                                                    ->default('die_making')
                                                    ->native(false)
                                                    ->live()
                                                    ->afterStateUpdated(function (Set $set): void {
                                                        $set('machine_id', null);
                                                    }),

                                                Select::make('machine_id')
                                                    ->label('Mesin Master')
                                                    ->visible(fn (Get $get) => in_array($get('station'), ['die_making', 'finishing'], true))
                                                    ->options(function (Get $get): array {
                                                        $station = $get('station');
                                                        if ($station === 'die_making') {
                                                            return MesinDieMaking::orderBy('nama_mesin')->get()->mapWithKeys(function (MesinDieMaking $m): array {
                                                                $ops = MoneyHelper::format($m->tarif_operasional_per_jam, 0) ?? '0';
                                                                $dep = MoneyHelper::format($m->penyusutan_per_jam, 0) ?? '0';

                                                                return [$m->id => "{$m->nama_mesin} (Ops Rp {$ops} · Susut Rp {$dep}/jam)"];
                                                            })->all();
                                                        }

                                                        if ($station === 'finishing') {
                                                            return MesinFinis::orderBy('nama_mesin')->get()->mapWithKeys(function (MesinFinis $m): array {
                                                                $ops = MoneyHelper::format($m->tarif_operasional_per_jam, 0) ?? '0';
                                                                $dep = MoneyHelper::format($m->penyusutan_per_jam, 0) ?? '0';

                                                                return [$m->id => "{$m->nama_mesin} (Ops Rp {$ops} · Susut Rp {$dep}/jam)"];
                                                            })->all();
                                                        }

                                                        return [];
                                                    })
                                                    ->searchable()
                                                    ->preload()
                                                    ->live()
                                                    ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                                        $station = $get('station');
                                                        $machine = match ($station) {
                                                            'die_making' => MesinDieMaking::find($state),
                                                            'finishing' => MesinFinis::find($state),
                                                            default => null,
                                                        };

                                                        if ($machine) {
                                                            $target = max(1.0, (float) ($get('../../target_order') ?: 100000));
                                                            $kap = (float) ($machine->kecepatan_standar > 0 ? $machine->kecepatan_standar : $machine->kapasitas);
                                                            $setup = (float) ($machine->waktu_setup_default ?? 30);
                                                            $estJam = $kap > 0 ? round(($target / $kap) + ($setup / 60.0), 2) : round($setup / 60.0, 2);

                                                            $set('nama_mesin', $machine->nama_mesin);
                                                            $set('kapasitas_per_jam', $kap);
                                                            $set('waktu_setup_menit', $setup);
                                                            $set('durasi_jam', max(0.25, $estJam));
                                                            $set('tarif_operasional_per_jam', MoneyHelper::format($machine->tarif_operasional_per_jam, 2) ?? '0');
                                                            $set('tarif_penyusutan_per_jam', MoneyHelper::format($machine->penyusutan_per_jam, 2) ?? '0');
                                                        }

                                                        self::triggerLiveRecalculate($get, $set, null, '../../');
                                                    }),

                                                TextInput::make('nama_mesin')
                                                    ->label('Nama Mesin / Proses')
                                                    ->required()
                                                    ->placeholder('Contoh: Auto Die-Cut Bobst'),
                                            ]),

                                            Grid::make(['default' => 1, 'sm' => 2, 'lg' => 4])->schema([
                                                TextInput::make('kapasitas_per_jam')
                                                    ->label('Kapasitas (pcs/jam)')
                                                    ->numeric()
                                                    ->minValue(0)
                                                    ->default(0),

                                                TextInput::make('durasi_jam')
                                                    ->label('Durasi (jam)')
                                                    ->numeric()
                                                    ->step('0.01')
                                                    ->minValue(0)
                                                    ->default(1)
                                                    ->required()
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set, null, '../../')),

                                                TextInput::make('tarif_operasional_per_jam')
                                                    ->label('Operasional / Jam')
                                                    ->prefix('Rp')
                                                    ->currencyMask(2)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set, null, '../../')),

                                                TextInput::make('tarif_penyusutan_per_jam')
                                                    ->label('Penyusutan / Jam')
                                                    ->prefix('Rp')
                                                    ->currencyMask(2)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set, null, '../../')),
                                            ]),

                                            Hidden::make('waktu_setup_menit')->default(0),
                                        ]),
                                ]),

                            Section::make('Biaya Plate & Prepress')
                                ->description('Hitung kebutuhan plate dari stok prepress, pilih arsip repeat order, atau masukkan nominal manual.')
                                ->collapsible()
                                ->compact()
                                ->schema([
                                    Radio::make('plate_mode')
                                        ->label('Status Plate')
                                        ->options([
                                            'new'    => 'Plate Baru (hitung otomatis dari Master Material Plate)',
                                            'repeat' => 'Repeat Order (pakai Arsip Plate di Rak, biaya Rp 0)',
                                            'manual' => 'Input Manual (masukkan nominal langsung)',
                                        ])
                                        ->default('manual')
                                        ->live()
                                        ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                    Select::make('plate_archive_id')
                                        ->label('Arsip Plate di Rak')
                                        ->options(function () {
                                            return PracetakPlateArchive::with('customer')
                                                ->whereIn('status_kondisi', ['tersimpan', 'dipakai_printing'])
                                                ->orderByDesc('id')
                                                ->get()
                                                ->mapWithKeys(fn (PracetakPlateArchive $a) => [$a->id => $a->display_label]);
                                        })
                                        ->searchable()
                                        ->preload()
                                        ->visible(fn (Get $get) => $get('plate_mode') === 'repeat'),

                                    Grid::make(1)
                                        ->visible(fn (Get $get) => $get('plate_mode') === 'new')
                                        ->schema([
                                            Select::make('master_material_plate_id')
                                                ->label('Master Material Plate')
                                                ->options(function () {
                                                    return MasterMaterialPlate::with('stock')
                                                        ->where('status', 'aktif')
                                                        ->orderBy('nama_material')
                                                        ->get()
                                                        ->mapWithKeys(function (MasterMaterialPlate $p) {
                                                            $stok = number_format((float) ($p->stock?->stok_sheet_utuh ?? 0), 2, '.', ',');
                                                            $avg = (float) ($p->stock?->harga_rata_rata ?? 0) > 0
                                                                ? (float) $p->stock->harga_rata_rata
                                                                : (float) $p->harga_beli;

                                                            return [
                                                                $p->id => "{$p->kode_material} · {$p->nama_material} ({$p->ukuran_sheet} · Stok {$stok} sh · Rp " . (MoneyHelper::format($avg, 0) ?? '0') . '/sh)',
                                                            ];
                                                        });
                                                })
                                                ->searchable()
                                                ->preload()
                                                ->live()
                                                ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                            Grid::make(['default' => 1, 'sm' => 3])->schema([
                                                TextInput::make('plate_jumlah_warna')
                                                    ->label('Jumlah Warna Plate')
                                                    ->numeric()
                                                    ->default(4)
                                                    ->minValue(1)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                                TextInput::make('plate_margin_potong_cm')
                                                    ->label('Margin Potong (cm)')
                                                    ->numeric()
                                                    ->default(PracetakCostingService::DEFAULT_MARGIN_PLATE_CM)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                                TextInput::make('plate_toleransi_persen')
                                                    ->label('Toleransi Afkir (%)')
                                                    ->numeric()
                                                    ->suffix('%')
                                                    ->default(PracetakCostingService::DEFAULT_TOLERANSI_RUSAK_PERSEN)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                            ]),

                                            Grid::make(['default' => 1, 'sm' => 3])->schema([
                                                TextInput::make('plate_biaya_design')
                                                    ->label('Biaya Design / Layout')
                                                    ->prefix('Rp')
                                                    ->currencyMask(2)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                                TextInput::make('plate_biaya_prove')
                                                    ->label('Biaya Prove Sampel')
                                                    ->prefix('Rp')
                                                    ->currencyMask(2)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                                TextInput::make('plate_tarif_proses')
                                                    ->label('Tarif Proses CTP / Plate')
                                                    ->prefix('Rp')
                                                    ->currencyMask(2)
                                                    ->default(0)
                                                    ->live(onBlur: true)
                                                    ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                            ]),

                                            Placeholder::make('plate_auto_readout')
                                                ->hiddenLabel()
                                                ->content(function (Get $get): View {
                                                    $calc = self::calculateLive($get);

                                                    return view('filament.admin.partials.hpp-modal.readout-strip', [
                                                        'title' => 'Estimasi HPP Plate Baru (Otomatis)',
                                                        'columns' => 5,
                                                        'metrics' => [
                                                            [
                                                                'label' => 'Kebutuhan Plate',
                                                                'value' => number_format((float) ($calc['plate_estimasi_sheet'] ?? 0), 4, ',', '.') . ' sh',
                                                            ],
                                                            [
                                                                'label' => 'Harga / Sheet',
                                                                'value' => 'Rp ' . (MoneyHelper::format($calc['plate_harga_per_sheet'] ?? 0, 0) ?? '0'),
                                                            ],
                                                            [
                                                                'label' => 'Material Plate',
                                                                'value' => 'Rp ' . (MoneyHelper::format($calc['plate_estimasi_material'] ?? 0, 0) ?? '0'),
                                                            ],
                                                            [
                                                                'label' => 'Proses Prepress',
                                                                'value' => 'Rp ' . (MoneyHelper::format($calc['plate_estimasi_proses'] ?? 0, 0) ?? '0'),
                                                            ],
                                                            [
                                                                'label' => 'Total HPP Plate',
                                                                'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_plate'] ?? 0, 0) ?? '0'),
                                                                'tone' => 'accent',
                                                            ],
                                                        ],
                                                    ]);
                                                }),
                                        ]),

                                    TextInput::make('biaya_plate')
                                        ->label('Biaya Plate / Cliché')
                                        ->prefix('Rp')
                                        ->currencyMask(2)
                                        ->default(0)
                                        ->visible(fn (Get $get) => ($get('plate_mode') ?? 'manual') === 'manual')
                                        ->live(onBlur: true)
                                        ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                    Radio::make('plate_charge_mode')
                                        ->label('Pembebanan Biaya Plate ke Harga Jual')
                                        ->options([
                                            'include_in_hpp'  => 'Lebur ke HPP Produk / Pcs (diamortisasi ke Qty Order)',
                                            'separate_charge' => 'Tagih Terpisah sebagai Biaya Plate Baru di Ringkasan OC & PDF',
                                        ])
                                        ->default('include_in_hpp')
                                        ->visible(fn (Get $get) => ($get('plate_mode') ?? 'manual') !== 'repeat')
                                        ->live()
                                        ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                    Grid::make(['default' => 1, 'sm' => 2])
                                        ->visible(fn (Get $get) => ($get('plate_mode') ?? 'manual') !== 'repeat' && $get('plate_charge_mode') === 'separate_charge')
                                        ->schema([
                                            TextInput::make('plate_margin_persen')
                                                ->label('Margin Khusus Biaya Plate (%)')
                                                ->suffix('%')
                                                ->numeric()
                                                ->default(0)
                                                ->live(onBlur: true)
                                                ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                            Placeholder::make('plate_separate_readout')
                                                ->hiddenLabel()
                                                ->content(function (Get $get): View {
                                                    $calc = self::calculateLive($get);

                                                    return view('filament.admin.partials.hpp-modal.readout-strip', [
                                                        'columns' => 2,
                                                        'metrics' => [
                                                            [
                                                                'label' => 'HPP Plate',
                                                                'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_plate'] ?? 0, 2) ?? '0'),
                                                            ],
                                                            [
                                                                'label' => 'Tagihan Plate di OC',
                                                                'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_plate_terpisah'] ?? 0, 2) ?? '0'),
                                                                'tone' => 'accent',
                                                            ],
                                                        ],
                                                    ]);
                                                }),
                                        ]),
                                ]),

                            Placeholder::make('mesin_proses_readout')
                                ->hiddenLabel()
                                ->content(function (Get $get): View {
                                    $calc = self::calculateLive($get);

                                    return view('filament.admin.partials.hpp-modal.readout-strip', [
                                        'title' => 'Ringkasan Waktu, Operasional & Penyusutan Mesin',
                                        'columns' => 6,
                                        'metrics' => [
                                            [
                                                'label' => 'Waktu Cetak',
                                                'value' => number_format((float) ($calc['waktu_cetak'] ?? 0), 2, ',', '.') . ' mnt',
                                            ],
                                            [
                                                'label' => 'Total Waktu',
                                                'value' => number_format((float) ($calc['total_waktu_mesin'] ?? 0), 2, ',', '.') . ' mnt',
                                            ],
                                            [
                                                'label' => 'Operasional Mesin',
                                                'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_mesin'] ?? 0, 2) ?? '0'),
                                            ],
                                            [
                                                'label' => 'Penyusutan Mesin',
                                                'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_penyusutan'] ?? 0, 2) ?? '0'),
                                            ],
                                            [
                                                'label' => 'Total Proses + Plate',
                                                'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_proses_cetak_total'] ?? 0, 2) ?? '0'),
                                            ],
                                            [
                                                'label' => 'Proses / Etiket',
                                                'value' => 'Rp ' . (MoneyHelper::format($calc['biaya_proses_per_etiket'] ?? 0, 2) ?? '0'),
                                                'tone' => 'accent',
                                            ],
                                        ],
                                    ]);
                                }),
                        ]),

                    Tabs\Tab::make('4. Ringkasan & Harga')
                        ->icon('heroicon-o-banknotes')
                        ->schema([
                            Section::make('Overhead Pabrik & Margin')
                                ->compact()
                                ->schema([
                                    Grid::make(['default' => 1, 'sm' => 3])->schema([
                                        Radio::make('overhead_mode')
                                            ->label('Metode Overhead')
                                            ->options([
                                                'nominal' => 'Nominal Tetap (Rp)',
                                                'persen' => 'Persentase (%) dari Biaya Produksi',
                                            ])
                                            ->default('nominal')
                                            ->live()
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('overhead_persen')
                                            ->label('Persentase Overhead (%)')
                                            ->suffix('%')
                                            ->numeric()
                                            ->minValue(0)
                                            ->default(0)
                                            ->visible(fn (Get $get) => ($get('overhead_mode') ?? 'nominal') === 'persen')
                                            ->helperText(function (Get $get): string {
                                                $calc = self::calculateLive($get);

                                                return 'Hasil overhead: Rp ' . (MoneyHelper::format($calc['biaya_overhead'] ?? 0, 2) ?? '0');
                                            })
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('biaya_overhead')
                                            ->label('Overhead / Biaya Lain')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->visible(fn (Get $get) => ($get('overhead_mode') ?? 'nominal') === 'nominal')
                                            ->helperText('Sewa, listrik umum, pengawasan QC')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),

                                        TextInput::make('margin_persen')
                                            ->label('Margin Keuntungan (%)')
                                            ->suffix('%')
                                            ->numeric()
                                            ->default(0)
                                            ->helperText('Markup atas HPP (contoh: 15)')
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(fn (Get $get, Set $set) => self::triggerLiveRecalculate($get, $set)),
                                    ]),
                                ]),

                            Placeholder::make('hpp_breakdown_table')
                                ->hiddenLabel()
                                ->columnSpanFull()
                                ->content(function (Get $get): View {
                                    $calc = self::calculateLive($get);

                                    return view('filament.admin.partials.hpp-modal.breakdown-summary', [
                                        'calc' => $calc,
                                        'marginPersen' => (float) ($get('margin_persen') ?? 0),
                                    ]);
                                }),

                            Section::make('Penerapan Harga ke Penawaran')
                                ->compact()
                                ->schema([
                                    Radio::make('harga_mode')
                                        ->label('Strategi Harga Satuan')
                                        ->options([
                                            'indikatif' => 'Gunakan Harga Jual Indikatif (+Margin) ke Harga (Rp/pcs)',
                                            'hpp'       => 'Samakan Harga (Rp/pcs) dengan HPP Pokok (Margin 0%)',
                                            'custom'    => 'Setting Fix HPP / Harga Satuan Manual',
                                        ])
                                        ->default('indikatif')
                                        ->live(),

                                    TextInput::make('fix_hpp_manual')
                                        ->label('Nilai Fix HPP / Harga Satuan (Rp/pcs)')
                                        ->prefix('Rp')
                                        ->currencyMask(2)
                                        ->visible(fn (Get $get) => $get('harga_mode') === 'custom')
                                        ->required(fn (Get $get) => $get('harga_mode') === 'custom')
                                        ->helperText('Diterapkan sekaligus ke HPP Pokok dan Harga (Rp/pcs).'),

                                    Checkbox::make('apply_harga_to_item')
                                        ->label('Terapkan harga terpilih langsung ke kolom "Harga (Rp/pcs)" pada item penawaran')
                                        ->default(true),
                                ]),
                        ]),
                ])
                ->columnSpanFull(),
        ];
    }
}
