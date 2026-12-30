<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\MasterSupplierResource;
use App\Filament\Admin\Resources\NpbSettlementResource\Pages;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Models\NpbRequest;
use App\Models\NpbSettlement;
use App\Models\NpbSettlementItem;
use App\Services\Finance\FinanceHrdSyncService;
use App\Services\Finance\NpbService;
use App\Support\Filament\FinanceBulkActions;
use App\Support\MoneyHelper;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Wizard;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Illuminate\Database\Eloquent\Collection;
use Filament\Tables\Actions\Action;
use Filament\Tables\Actions\ActionGroup;
use Filament\Tables\Table;
use Illuminate\Support\HtmlString;

class NpbSettlementResource extends Resource
{
    protected static ?string $model = NpbSettlement::class;
    protected static ?string $navigationGroup = 'Finance';
    protected static ?int $navigationSort = 3;
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Penyelesaian NPB (LPJ)';
    protected static ?string $modelLabel = 'Penyelesaian NPB (LPJ)';
    protected static ?string $pluralModelLabel = 'Penyelesaian NPB (LPJ)';

    protected static function getAllCoaOptions(): array
    {
        return \App\Support\AppCache::coaAllOptions();
    }

    protected static function getPaymentSourceCoaOptions(): array
    {
        return \App\Support\AppCache::coaPaymentSourceOptions();
    }

    protected static function renderLiveSummary(Get $get): HtmlString
    {
        $items = $get('items') ?? [];
        $totAng = 0.0;
        $totReal = 0.0;
        foreach ($items as $it) {
            $totAng += (float) (MoneyHelper::clean($it['nominal_anggaran'] ?? 0) ?? 0);
            $totReal += (float) (MoneyHelper::clean($it['nominal_realisasi'] ?? 0) ?? 0);
        }
        $dana = (float) (MoneyHelper::clean($get('total_dana_dicairkan') ?? 0) ?? 0);
        $selisihAng = $totAng - $totReal;
        $sisaDana = $dana - $totReal;
        $pct = $totAng > 0 ? round(($totReal / $totAng) * 100, 1) : 0;

        $fmt = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.');
        $selColor = $selisihAng >= 0 ? '#059669' : '#dc2626';
        $selBg = $selisihAng >= 0 ? 'rgba(5,150,105,0.09)' : 'rgba(220,38,38,0.09)';
        $selBorder = $selisihAng >= 0 ? 'rgba(5,150,105,0.35)' : 'rgba(220,38,38,0.35)';
        $selLabel = $selisihAng >= 0 ? 'Hemat Anggaran' : 'Over Budget (Melebihi NPB)';

        $sisaColor = $sisaDana >= 0 ? '#2563eb' : '#dc2626';
        $sisaBg = $sisaDana >= 0 ? 'rgba(37,99,235,0.09)' : 'rgba(220,38,38,0.09)';
        $sisaBorder = $sisaDana >= 0 ? 'rgba(37,99,235,0.35)' : 'rgba(220,38,38,0.35)';
        $sisaLabel = $sisaDana >= 0 ? 'Sisa Dana Akhir' : 'Kurang Bayar / Reimburse';

        return new HtmlString(
            '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">'
            . '<div style="padding:12px 14px;border-radius:10px;border:1px solid rgba(100,116,139,0.35);background:rgba(100,116,139,0.08);">'
            . '<div style="font-size:11px;font-weight:700;text-transform:uppercase;opacity:0.75;">Total Anggaran NPB</div>'
            . '<div style="font-size:18px;font-weight:800;margin-top:4px;">' . $fmt($totAng) . '</div></div>'
            . '<div style="padding:12px 14px;border-radius:10px;border:1px solid rgba(79,70,229,0.35);background:rgba(79,70,229,0.08);">'
            . '<div style="font-size:11px;font-weight:700;text-transform:uppercase;opacity:0.75;">Total Realisasi Aktual (' . $pct . '%)</div>'
            . '<div style="font-size:18px;font-weight:800;color:#4f46e5;margin-top:4px;">' . $fmt($totReal) . '</div></div>'
            . '<div style="padding:12px 14px;border-radius:10px;border:1px solid ' . $selBorder . ';background:' . $selBg . ';">'
            . '<div style="font-size:11px;font-weight:700;text-transform:uppercase;color:' . $selColor . ';">' . $selLabel . '</div>'
            . '<div style="font-size:18px;font-weight:800;color:' . $selColor . ';margin-top:4px;">' . ($selisihAng < 0 ? '-' : '') . $fmt(abs($selisihAng)) . '</div></div>'
            . '<div style="padding:12px 14px;border-radius:10px;border:1px solid ' . $sisaBorder . ';background:' . $sisaBg . ';">'
            . '<div style="font-size:11px;font-weight:700;text-transform:uppercase;color:' . $sisaColor . ';">' . $sisaLabel . '</div>'
            . '<div style="font-size:18px;font-weight:800;color:' . $sisaColor . ';margin-top:4px;">' . ($sisaDana < 0 ? '-' : '') . $fmt(abs($sisaDana)) . '</div></div>'
            . '</div>'
        );
    }

    protected static function hydrateFromNpb(?int $npbId, string $periodeRealisasi, Set $set): void
    {
        if (! $npbId) {
            return;
        }
        $npb = NpbRequest::with('items')->find($npbId);
        if (! $npb) {
            return;
        }

        $label = match ($periodeRealisasi) {
            'PROYEKSI' => $npb->periode_proyeksi ?: 'Periode Proyeksi',
            'GABUNGAN' => trim($npb->periode_utama . ($npb->periode_proyeksi ? ' - ' . $npb->periode_proyeksi : '')),
            default    => $npb->periode_utama,
        };

        $set('label_periode', $label);
        $danaCair = (float) $npb->nominal_dicairkan > 0
            ? round((float) $npb->nominal_dicairkan + (float) $npb->total_dana_tersedia, 2)
            : round((float) $npb->total_kebutuhan_utama, 2);
        $set('total_dana_dicairkan', MoneyHelper::format($danaCair, 2));
        $items = app(NpbService::class)->buildSettlementItemsFromNpb($npb, $periodeRealisasi);
        $keyed = [];
        foreach ($items as $row) {
            $row['nominal_anggaran'] = MoneyHelper::format($row['nominal_anggaran'], 2);
            $row['nominal_realisasi'] = MoneyHelper::format($row['nominal_realisasi'], 2);
            $keyed[(string) \Illuminate\Support\Str::uuid()] = $row;
        }
        $set('items', $keyed);
    }

    public static function form(Form $form): Form
    {
        $allCoa = fn () => static::getAllCoaOptions();
        $sourceCoa = fn () => static::getPaymentSourceCoaOptions();

        return $form
            ->schema([
                Wizard::make([
                    Wizard\Step::make('Referensi NPB & Periode')
                        ->icon('heroicon-o-document-check')
                        ->description('Pilih NPB rujukan, periode & mode jurnal')
                        ->schema([
                            Grid::make(4)
                                ->schema([
                                    TextInput::make('nomor_penyelesaian')
                                        ->label('Nomor LPJ / Penyelesaian')
                                        ->default('AUTO')
                                        ->required()
                                        ->maxLength(60),

                                    Select::make('npb_request_id')
                                        ->label('Referensi NPB')
                                        ->options(function () {
                                            return NpbRequest::orderByDesc('id')
                                                ->get()
                                                ->mapWithKeys(fn (NpbRequest $r) => [
                                                    $r->id => $r->nomor_pengajuan . ' - ' . $r->periode_utama . ' (' . (NpbRequest::STATUS_OPTIONS[$r->status] ?? $r->status) . ')',
                                                ])
                                                ->toArray();
                                        })
                                        ->default(fn () => request()->query('npb_request_id'))
                                        ->searchable()
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                            static::hydrateFromNpb($state ? (int) $state : null, $get('periode_realisasi') ?: 'UTAMA', $set);
                                        })
                                        ->columnSpan(['lg' => 2]),

                                    DatePicker::make('tanggal_penyelesaian')
                                        ->label('Tanggal Penyelesaian')
                                        ->default(now())
                                        ->required(),
                                ]),

                            Grid::make(4)
                                ->schema([
                                    Select::make('periode_realisasi')
                                        ->label('Periode Realisasi')
                                        ->options(NpbSettlement::PERIODE_OPTIONS)
                                        ->default('UTAMA')
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                            $npbId = $get('npb_request_id');
                                            if ($npbId) {
                                                static::hydrateFromNpb((int) $npbId, (string) $state, $set);
                                            }
                                        }),

                                    TextInput::make('label_periode')
                                        ->label('Label Periode (Untuk Cetak PDF)')
                                        ->placeholder('Contoh: November 2026')
                                        ->required(),

                                    TextInput::make('total_dana_dicairkan')
                                        ->label('Total Dana Tersedia + Dicairkan (Rp)')
                                        ->prefix('Rp')
                                        ->currencyMask(2)
                                        ->default(0)
                                        ->live(onBlur: true)
                                        ->required(),

                                    Select::make('status')
                                        ->label('Status LPJ')
                                        ->options(NpbSettlement::STATUS_OPTIONS)
                                        ->default('DRAFT')
                                        ->disabled()
                                        ->dehydrated(),
                                ]),

                            Grid::make(2)
                                ->schema([
                                    Select::make('posting_mode')
                                        ->label('Integrasi Pembukuan (Buku Besar)')
                                        ->options(NpbSettlement::POSTING_MODE_OPTIONS)
                                        ->default('MANUAL_LINK_ONLY')
                                        ->required()
                                        ->helperText('Pilih "Dokumen LPJ Saja" jika mutasi BRI/BCA sudah/akan diinput manual di Transaksi Bank agar saldo bank tidak terhitung dobel. Pilih "Auto-Posting" untuk membuat jurnal otomatis (termasuk Pinjaman PT Indigama).'),

                                    Select::make('tindak_lanjut_sisa')
                                        ->label('Tindak Lanjut Sisa / Kekurangan Dana')
                                        ->options(NpbSettlement::TINDAK_LANJUT_OPTIONS)
                                        ->default('CARRY_OVER')
                                        ->required(),
                                ]),
                        ]),

                    Wizard\Step::make('Rincian Realisasi')
                        ->icon('heroicon-o-receipt-percent')
                        ->description('Realisasi aktual, sumber bayar & bukti')
                        ->schema([
                            Section::make('Rincian Realisasi & Bukti Pendukung per Pos Biaya')
                                ->description('Isi nominal realisasi aktual, metode pembayaran (Bank/Kas TTC atau Talangan PT Indigama), dan lampirkan bukti transfer/nota. Anda juga dapat menambah pos insidental tambahan di luar anggaran.')
                                ->headerActions([
                                    FormAction::make('pullRealisasiHrd')
                                        ->label('Tarik Realisasi Payroll & Borongan HRD')
                                        ->icon('heroicon-o-arrows-right-left')
                                        ->color('success')
                                        ->form([
                                            Select::make('periode_hrd')
                                                ->label('Periode Payroll HRD')
                                                ->options(fn () => app(FinanceHrdSyncService::class)->getAvailablePeriods())
                                                ->default(fn (Get $get) => app(FinanceHrdSyncService::class)->parseLabelToPeriode($get('label_periode')) ?: now()->format('Y-m'))
                                                ->required(),
                                        ])
                                        ->action(function (array $data, Set $set, Get $get) {
                                            $summary = app(FinanceHrdSyncService::class)->getPeriodSummary($data['periode_hrd']);
                                            $items = $get('items') ?? [];
                                            $updated = 0;

                                            foreach ($items as $k => $it) {
                                                $u = strtolower((string) ($it['uraian'] ?? ''));
                                                if (str_contains($u, 'borong') || str_contains($u, 'freelance')) {
                                                    if ($summary['total_borongan'] > 0) {
                                                        $items[$k]['nominal_realisasi'] = MoneyHelper::format($summary['total_borongan'], 2);
                                                        $items[$k]['keterangan'] = "Aktual HRD Borongan {$data['periode_hrd']} ({$summary['borongan_count']} batch)";
                                                        $updated++;
                                                    }
                                                } elseif (str_contains($u, 'bpjs')) {
                                                    if ($summary['total_bpjs_setor'] > 0) {
                                                        $items[$k]['nominal_realisasi'] = MoneyHelper::format($summary['total_bpjs_setor'], 2);
                                                        $items[$k]['keterangan'] = "Aktual HRD BPJS {$data['periode_hrd']} (Kary 2% Rp " . number_format($summary['total_bpjs_karyawan'], 0, ',', '.') . " + PT 3.7% Rp " . number_format($summary['total_bpjs_perusahaan'], 0, ',', '.') . ")";
                                                        $updated++;
                                                    }
                                                } elseif (str_contains($u, 'gaji') || str_contains($u, 'payroll')) {
                                                    if ($summary['total_thp'] > 0) {
                                                        $items[$k]['nominal_realisasi'] = MoneyHelper::format($summary['total_thp'], 2);
                                                        $items[$k]['keterangan'] = "Aktual THP HRD {$data['periode_hrd']} ({$summary['slip_count']} org · Paid: {$summary['paid_count']} · Pot.Kasbon Rp " . number_format($summary['total_potongan_kasbon'], 0, ',', '.') . ")";
                                                        $updated++;
                                                    }
                                                }
                                            }

                                            $set('items', $items);
                                            Notification::make()
                                                ->title("Realisasi HRD ({$data['periode_hrd']}) Ditarik")
                                                ->body("{$updated} pos realisasi Gaji/BPJS/Borongan berhasil diperbarui sesuai data aktual HRD.")
                                                ->success()
                                                ->send();
                                        }),

                                    FormAction::make('reloadFromNpb')
                                        ->label('Tarik Ulang Pos dari NPB')
                                        ->icon('heroicon-o-arrow-path')
                                        ->color('info')
                                        ->requiresConfirmation()
                                        ->action(function (Set $set, Get $get) {
                                            $npbId = $get('npb_request_id');
                                            if (! $npbId) {
                                                Notification::make()->title('Pilih Referensi NPB terlebih dahulu')->warning()->send();
                                                return;
                                            }
                                            static::hydrateFromNpb((int) $npbId, $get('periode_realisasi') ?: 'UTAMA', $set);
                                            Notification::make()->title('Seluruh pos dari NPB berhasil dimuat ulang')->success()->send();
                                        }),
                                ])
                                ->schema([
                                    Repeater::make('items')
                                        ->label('')
                                        ->relationship('items')
                                        ->orderColumn('urutan')
                                        ->defaultItems(0)
                                        ->addActionLabel('+ Tambah Pos Realisasi (Insidental / Tambahan)')
                                        ->itemLabel(fn (array $state): ?string => trim(($state['uraian'] ?? 'Pos Realisasi') . ' [' . ($state['status_item'] ?? 'TEREALISASI') . ']'))
                                        ->collapsible()
                                        ->schema([
                                            Hidden::make('npb_item_id'),

                                            Grid::make(6)
                                                ->schema([
                                                    Select::make('kategori')
                                                        ->label('Kategori')
                                                        ->options(NpbRequest::KATEGORI_OPTIONS)
                                                        ->default('A_KEWAJIBAN_TETAP')
                                                        ->required()
                                                        ->columnSpan(['lg' => 2]),

                                                    TextInput::make('uraian')
                                                        ->label('Uraian Pos Biaya')
                                                        ->required()
                                                        ->maxLength(255)
                                                        ->columnSpan(['lg' => 2]),

                                                    Select::make('karakter')
                                                        ->label('Karakter')
                                                        ->options(['Bulanan' => 'Bulanan', 'Insidental' => 'Insidental'])
                                                        ->default('Bulanan')
                                                        ->required(),

                                                    Select::make('status_item')
                                                        ->label('Status Pos')
                                                        ->options(NpbSettlementItem::STATUS_ITEM_OPTIONS)
                                                        ->default('TEREALISASI')
                                                        ->required(),
                                                ]),

                                            Grid::make(4)
                                                ->schema([
                                                    TextInput::make('nominal_anggaran')
                                                        ->label('Anggaran NPB (Rp)')
                                                        ->prefix('Rp')
                                                        ->currencyMask(2)
                                                        ->default(0)
                                                        ->live(onBlur: true)
                                                        ->required(),

                                                    TextInput::make('nominal_realisasi')
                                                        ->label('Realisasi Aktual (Rp)')
                                                        ->prefix('Rp')
                                                        ->currencyMask(2)
                                                        ->default(0)
                                                        ->live(onBlur: true)
                                                        ->required(),

                                                    DatePicker::make('tanggal_realisasi')
                                                        ->label('Tanggal Bayar')
                                                        ->default(now()),

                                                    Select::make('metode_pembayaran')
                                                        ->label('Metode / Sumber Bayar')
                                                        ->options(NpbSettlementItem::METODE_OPTIONS)
                                                        ->default('BANK_TTC')
                                                        ->required()
                                                        ->live()
                                                        ->afterStateUpdated(function ($state, Set $set) {
                                                            if ($state === 'TALANGAN_INDIGAMA') {
                                                                $coaId = MasterCOA::whereIn('kode_akun', ['201.105', '2144'])
                                                                    ->orderByRaw("FIELD(kode_akun, '201.105', '2144')")
                                                                    ->value('id')
                                                                    ?? MasterCOA::where('nama_akun', 'like', '%INDIGAMA%')->orderBy('kode_akun')->value('id');
                                                                $set('coa_sumber_id', $coaId);
                                                            } elseif ($state === 'KAS_TTC') {
                                                                $coaId = MasterCOA::whereIn('kode_akun', ['101.001', '1116'])
                                                                    ->orderByRaw("FIELD(kode_akun, '101.001', '1116')")
                                                                    ->value('id');
                                                                $set('coa_sumber_id', $coaId);
                                                            } elseif ($state === 'BANK_TTC') {
                                                                $coaId = MasterCOA::whereIn('kode_akun', ['101.102', '101.103', '101.101', '101.003', '1111'])
                                                                    ->orderByRaw("FIELD(kode_akun, '101.102', '101.103', '101.101', '101.003', '1111')")
                                                                    ->value('id');
                                                                $set('coa_sumber_id', $coaId);
                                                            }
                                                        }),
                                                ]),

                                            Grid::make(5)
                                                ->schema([
                                                    Select::make('supplier_id')
                                                        ->label('Vendor / Supplier (Opsional)')
                                                        ->options(function ($state) {
                                                            $opts = \App\Support\AppCache::financeVendorOptions();
                                                            if ($state && ! isset($opts[(int) $state])) {
                                                                $cur = MasterSupplier::find((int) $state);
                                                                if ($cur) {
                                                                    $opts[$cur->id] = $cur->display_label;
                                                                }
                                                            }

                                                            return $opts;
                                                        })
                                                        ->searchable()
                                                        ->nullable()
                                                        ->live()
                                                        ->afterStateUpdated(function ($state, Set $set, Get $get) {
                                                            if (! $state || filled($get('coa_beban_id'))) {
                                                                return;
                                                            }
                                                            $sup = MasterSupplier::find((int) $state);
                                                            if ($sup?->default_coa_beban_id) {
                                                                $set('coa_beban_id', $sup->default_coa_beban_id);
                                                            }
                                                        })
                                                        ->createOptionForm(fn () => MasterSupplierResource::quickCreateOptionForm(MasterSupplier::KATEGORI_JASA))
                                                        ->createOptionUsing(fn (array $data): int => MasterSupplierResource::quickCreateOptionUsing($data, MasterSupplier::KATEGORI_JASA)),

                                                    Select::make('coa_beban_id')
                                                        ->label('Akun COA Beban / Aset (Debit)')
                                                        ->options($allCoa)
                                                        ->searchable()
                                                        ->optionsLimit(500)
                                                        ->nullable(),

                                                    Select::make('coa_sumber_id')
                                                        ->label('Akun Pembayar / 201.105 Indigama (Kredit)')
                                                        ->options($sourceCoa)
                                                        ->searchable()
                                                        ->optionsLimit(40)
                                                        ->nullable(),

                                                    TextInput::make('no_referensi_bukti')
                                                        ->label('No. Bukti / Ref Transfer')
                                                        ->placeholder('Contoh: TRF-BRI-001 / INV-PLN')
                                                        ->maxLength(120),

                                                    TextInput::make('keterangan')
                                                        ->label('Catatan Selisih / Uraian')
                                                        ->placeholder('Alasan selisih / penundaan')
                                                        ->maxLength(255),
                                                ]),

                                            FileUpload::make('lampiran_bukti')
                                                ->label('Upload Bukti Transfer / Nota / Kwitansi (Opsional: PDF/JPG/PNG)')
                                                ->directory('npb-bukti')
                                                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                                                ->maxSize(5120)
                                                ->openable()
                                                ->downloadable(),
                                        ])
                                        ->columns(1),

                                    Placeholder::make('rekon_step2')
                                        ->label('')
                                        ->content(fn (Get $get) => static::renderLiveSummary($get)),
                                ]),
                        ]),

                    Wizard\Step::make('Ringkasan & Otorisasi')
                        ->icon('heroicon-o-check-badge')
                        ->description('Rekonsiliasi dana, catatan & penandatangan')
                        ->schema([
                            Section::make('Ringkasan Rekonsiliasi Anggaran vs Realisasi (Live)')
                                ->schema([
                                    Placeholder::make('rekon_live')
                                        ->label('')
                                        ->content(fn (Get $get) => static::renderLiveSummary($get)),
                                ]),

                            Section::make('Catatan & Penandatangan LPJ')
                                ->schema([
                                    Textarea::make('catatan')
                                        ->label('Catatan Pertanggungjawaban')
                                        ->rows(3),

                                    Grid::make(3)
                                        ->schema([
                                            TextInput::make('disusun_oleh')->label('Disusun oleh')->default('Bagian Keuangan'),
                                            TextInput::make('diperiksa_oleh')->label('Diperiksa oleh')->default('Kepala'),
                                            TextInput::make('disetujui_oleh')->label('Disetujui oleh')->default('Owner'),
                                        ]),
                                ]),
                        ]),
                ])
                    ->nextAction(fn (FormAction $action) => $action->label('Lanjut'))
                    ->previousAction(fn (FormAction $action) => $action->label('Sebelumnya'))
                    ->skippable()
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nomor_penyelesaian')
                    ->label('No. Penyelesaian (LPJ)')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->color('primary'),

                Tables\Columns\TextColumn::make('npbRequest.nomor_pengajuan')
                    ->label('No. NPB')
                    ->searchable()
                    ->badge()
                    ->color('info'),

                Tables\Columns\TextColumn::make('label_periode')
                    ->label('Periode')
                    ->searchable(),

                Tables\Columns\TextColumn::make('total_anggaran')
                    ->label('Anggaran NPB')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->alignRight(),

                Tables\Columns\TextColumn::make('total_realisasi')
                    ->label('Realisasi Aktual')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->alignRight()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('selisih_anggaran')
                    ->label('Selisih Anggaran')
                    ->formatStateUsing(fn ($state) => ((float) $state < 0 ? '-' : '+') . 'Rp ' . number_format(abs((float) $state), 0, ',', '.'))
                    ->color(fn ($state) => (float) $state >= 0 ? 'success' : 'danger')
                    ->weight('bold')
                    ->alignRight(),

                Tables\Columns\TextColumn::make('sisa_dana')
                    ->label('Sisa Dana')
                    ->formatStateUsing(fn ($state) => ((float) $state < 0 ? '-' : '') . 'Rp ' . number_format(abs((float) $state), 0, ',', '.'))
                    ->color(fn ($state) => (float) $state >= 0 ? 'info' : 'danger')
                    ->weight('bold')
                    ->alignRight(),

                Tables\Columns\IconColumn::make('is_posted_to_ledger')
                    ->label('Jurnal GL')
                    ->boolean()
                    ->tooltip(fn ($state): string => $state ? 'Sudah diposting ke Buku Besar' : 'Belum / Mode LPJ Tracking Saja'),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (string $state) => NpbSettlement::STATUS_OPTIONS[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        'DRAFT'     => 'gray',
                        'SUBMITTED' => 'info',
                        'VERIFIED'  => 'warning',
                        'APPROVED'  => 'success',
                        default     => 'gray',
                    }),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options(NpbSettlement::STATUS_OPTIONS),
            ])
            ->actions([
                Action::make('previewPdf')
                    ->label('PDF')
                    ->icon('heroicon-o-printer')
                    ->color('info')
                    ->url(fn (NpbSettlement $record) => route('finance.npb-settlement.preview', $record))
                    ->openUrlInNewTab(),

                ActionGroup::make([
                    Action::make('downloadPdf')
                        ->label('Download PDF LPJ')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn (NpbSettlement $record) => route('finance.npb-settlement.download', $record))
                        ->openUrlInNewTab(),

                    Action::make('submit')
                        ->label('Ajukan Verifikasi')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('info')
                        ->visible(fn (NpbSettlement $r) => $r->status === 'DRAFT')
                        ->requiresConfirmation()
                        ->action(function (NpbSettlement $record) {
                            $record->update(['status' => 'SUBMITTED']);
                            Notification::make()->title("LPJ {$record->nomor_penyelesaian} diajukan")->success()->send();
                        }),

                    Action::make('verify')
                        ->label('Verifikasi (Kepala)')
                        ->icon('heroicon-o-eye')
                        ->color('warning')
                        ->visible(fn (NpbSettlement $r) => in_array($r->status, ['DRAFT', 'SUBMITTED'], true))
                        ->requiresConfirmation()
                        ->action(function (NpbSettlement $record) {
                            $record->update(['status' => 'VERIFIED']);
                            Notification::make()->title("LPJ {$record->nomor_penyelesaian} terverifikasi")->success()->send();
                        }),

                    Action::make('approve')
                        ->label('Approve & Tutup LPJ')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->visible(fn (NpbSettlement $r) => $r->status !== 'APPROVED')
                        ->modalHeading('Approve & Tutup LPJ NPB')
                        ->modalDescription(fn (NpbSettlement $r) => $r->posting_mode === 'AUTO_JOURNAL'
                            ? 'LPJ akan disetujui, tanda tangan digital Anda dipasang di PDF, status NPB diperbarui, dan pos terealisasi diposting ke Buku Besar.'
                            : 'LPJ akan disetujui, tanda tangan digital Anda dipasang di PDF, dan status NPB diperbarui tanpa memposting jurnal ulang ke Buku Besar.')
                        ->modalSubmitActionLabel('Approve & Pasang TTD')
                        ->form([
                            \App\Support\Filament\DigitalApprovalUi::signaturePreviewPlaceholder(),
                        ])
                        ->action(function (NpbSettlement $record) {
                            $actor = auth()->user();
                            $record->update([
                                'status'         => 'APPROVED',
                                'disetujui_oleh' => $record->disetujui_oleh ?: ($actor?->name ?: 'Owner'),
                                'disetujui_at'   => now(),
                            ]);

                            $sigService = app(\App\Services\Signature\DigitalSignatureService::class);
                            if ($actor && $sigService->canApprove($actor, 'approve_npb::settlement')) {
                                $sigService->approve($record, $actor, 'approve_npb::settlement', null, 'primary', false);
                            }

                            $svc = app(NpbService::class);
                            $svc->recalculateSettlement($record->refresh());

                            $msg = "LPJ {$record->nomor_penyelesaian} disetujui & NPB diperbarui.";
                            if ($record->posting_mode === 'AUTO_JOURNAL') {
                                $posted = $svc->postSettlementToLedger($record->refresh());
                                $msg .= " ({$posted} pos diposting ke Buku Besar)";
                            }

                            Notification::make()->title($msg)->success()->send();
                        }),

                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make()
                        ->using(fn (NpbSettlement $record) => app(NpbService::class)->deleteSettlementWithLedgerCleanup($record)),
                ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    FinanceBulkActions::amountSummary('total_realisasi', 'Ringkas Realisasi LPJ Terpilih', 'Total Realisasi'),
                    Tables\Actions\BulkAction::make('verifySelectedSettlements')
                        ->label('Verifikasi Kepala Terpilih')
                        ->icon('heroicon-o-eye')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => auth()->user()?->can('update_npb::settlement') ?? false)
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $verified = 0;
                            foreach ($records as $record) {
                                if (in_array($record->status, ['DRAFT', 'SUBMITTED'], true)) {
                                    $record->update(['status' => 'VERIFIED']);
                                    $verified++;
                                }
                            }
                            Notification::make()
                                ->title("{$verified} LPJ berhasil diverifikasi")
                                ->success()
                                ->send();
                        }),
                    FinanceBulkActions::safeDelete(
                        fn (NpbSettlement $record) => app(NpbService::class)->deleteSettlementWithLedgerCleanup($record),
                        label: 'Hapus LPJ Terpilih',
                        modalDescription: 'Menghapus LPJ terpilih sekaligus membersihkan jurnal Buku Besar terkait dan menyinkronkan status NPB induk.',
                    ),
                ]),
            ]);
    }

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with(['npbRequest']);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListNpbSettlements::route('/'),
            'create' => Pages\CreateNpbSettlement::route('/create'),
            'edit'   => Pages\EditNpbSettlement::route('/{record}/edit'),
        ];
    }
}
