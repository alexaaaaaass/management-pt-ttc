<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\OperasionalPayResource\Pages;
use App\Models\MasterCOA;
use App\Models\MasterDepartemen;
use App\Models\MasterSupplier;
use App\Models\OperasionalPay;
use App\Services\Finance\TreasuryService;
use App\Services\HR\EmployeeSelfService;
use App\Support\AppCache;
use App\Support\Filament\FinanceBulkActions;
use App\Support\MoneyHelper;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Infolist;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class OperasionalPayResource extends Resource
{
    protected static ?string $model = OperasionalPay::class;

    protected static ?string $navigationGroup = 'Finance';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationIcon = 'heroicon-o-credit-card';

    protected static ?string $modelLabel = 'Transaksi Operasional Keluar';

    protected static ?string $pluralModelLabel = 'Transaksi Operasional Keluar';

    public static function getNavigationLabel(): string
    {
        return 'Operasional & Komisi';
    }

    public static function getNavigationBadge(): ?string
    {
        $pending = AppCache::badgeOperasionalPending();

        return $pending > 0 ? (string) $pending : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function cashBankCoaOptions(?int $includeId = null): array
    {
        $query = MasterCOA::query()
            ->where(function (Builder $q) use ($includeId) {
                $q->where(function (Builder $sub) {
                    $sub->where('status', 'aktif')
                        ->where(function (Builder $c) {
                            $c->where('account_class', 'like', '%Cash%')
                                ->orWhere('account_class', 'like', '%Bank%')
                                ->orWhere('kode_akun', 'like', '101.0%')
                                ->orWhere('kode_akun', 'like', '101.1%')
                                ->orWhere('kode_akun', 'like', '111%');
                        })
                        ->where(function (Builder $p) {
                            $p->where('posting', 'Yes')
                                ->orWhereNull('posting')
                                ->orWhere('posting', '');
                        });
                });
                if ($includeId) {
                    $q->orWhere('id', $includeId);
                }
            })
            ->orderBy('kode_akun');

        return $query->get()
            ->mapWithKeys(fn (MasterCOA $coa) => [$coa->id => trim($coa->kode_akun) . ' - ' . $coa->nama_akun])
            ->all();
    }

    public static function expenseAndAssetCoaOptions(?int $includeId = null): array
    {
        $query = MasterCOA::query()
            ->where(function (Builder $q) use ($includeId) {
                $q->where(function (Builder $sub) {
                    $sub->where('status', 'aktif')
                        ->where(function (Builder $p) {
                            $p->where('posting', 'Yes')
                                ->orWhereNull('posting')
                                ->orWhere('posting', '');
                        });
                });
                if ($includeId) {
                    $q->orWhere('id', $includeId);
                }
            })
            ->orderByRaw("CASE
                WHEN kode_akun LIKE '6%' THEN 0
                WHEN kode_akun LIKE '5%' THEN 1
                WHEN kode_akun LIKE '102.%' THEN 2
                ELSE 3
            END")
            ->orderBy('kode_akun');

        return $query->get()
            ->mapWithKeys(fn (MasterCOA $coa) => [$coa->id => trim($coa->kode_akun) . ' - ' . $coa->nama_akun])
            ->all();
    }

    public static function canApproveOrReject(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->hasRole('super_admin') || $user->can('update_operasional::pay');
    }

    public static function renderApprovalModalSummary(OperasionalPay $record): HtmlString
    {
        return new HtmlString(
            view('filament.admin.partials.operasional-approval-summary', [
                'record' => $record,
            ])->render()
        );
    }

    public static function approveFormSchema(OperasionalPay $record): array
    {
        return [
            Placeholder::make('ringkasan_pengajuan')
                ->hiddenLabel()
                ->content(fn () => static::renderApprovalModalSummary($record)),

            Grid::make(2)
                ->schema([
                    DatePicker::make('tanggal_transaksi')
                        ->label('Tanggal Pencairan')
                        ->default(now())
                        ->required(),

                    TextInput::make('nominal')
                        ->label('Nominal Disetujui')
                        ->prefix('Rp')
                        ->currencyMask(2)
                        ->default((float) $record->nominal)
                        ->required()
                        ->helperText('Dapat disesuaikan jika harga realisasi berbeda.'),
                ]),

            Grid::make(2)
                ->schema([
                    Select::make('account_kas_id')
                        ->label('Sumber Dana — Kas / Bank (Kredit)')
                        ->options(fn () => static::cashBankCoaOptions($record->account_kas_id))
                        ->default(fn () => $record->account_kas_id ?: OperasionalPay::defaultKasKecilCoaId())
                        ->searchable()
                        ->preload()
                        ->required(),

                    Select::make('account_beban_id')
                        ->label('Pos COA Beban / Aset (Debit)')
                        ->options(fn () => static::expenseAndAssetCoaOptions($record->account_beban_id))
                        ->default(fn () => $record->account_beban_id ?: OperasionalPay::suggestedCoaIdForKategori($record->jenis))
                        ->searchable()
                        ->preload()
                        ->required()
                        ->helperText('Disarankan dari kategori; bebas diubah.'),
                ]),

            Grid::make(2)
                ->schema([
                    Select::make('supplier_id')
                        ->label('Vendor Terdaftar (Opsional)')
                        ->options(fn () => AppCache::financeVendorOptions())
                        ->default($record->supplier_id)
                        ->searchable()
                        ->nullable()
                        ->placeholder('Kosongkan bila non-vendor'),

                    TextInput::make('approval_notes')
                        ->label('Catatan Finance (Opsional)')
                        ->placeholder('Catatan pencairan atau penyesuaian...'),
                ]),

            FileUpload::make('bukti_struk')
                ->label('Bukti Bayar / Struk (Opsional)')
                ->disk('public')
                ->directory('operasional-bukti')
                ->visibility('public')
                ->default($record->bukti_struk)
                ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                ->maxSize(5120)
                ->openable()
                ->downloadable(),
        ];
    }

    public static function form(Form $form): Form
    {
        $linkedKaryawan = fn () => app(EmployeeSelfService::class)->getKaryawanForUser(auth()->user());

        return $form
            ->schema([
                Section::make('Transaksi Operasional Keluar')
                    ->description('Catat pengeluaran operasional langsung atau transaksi biaya non-vendor. Jurnal Double-Entry diposting otomatis saat disimpan.')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                DatePicker::make('tanggal_transaksi')
                                    ->label('Tanggal Transaksi')
                                    ->required()
                                    ->default(now()),

                                Select::make('jenis')
                                    ->label('Kategori Pengeluaran')
                                    ->options(OperasionalPay::kategoriOptions(includeKomisi: true))
                                    ->searchable()
                                    ->live()
                                    ->required()
                                    ->placeholder('Pilih kategori pengeluaran...')
                                    ->afterStateUpdated(function ($state, Set $set): void {
                                        $suggested = OperasionalPay::suggestedCoaIdForKategori($state);
                                        if ($suggested) {
                                            $set('account_beban_id', $suggested);
                                        }
                                    }),

                                Select::make('departemen_id')
                                    ->label('Departemen / Divisi (Opsional)')
                                    ->options(fn () => MasterDepartemen::query()
                                        ->where('status', 1)
                                        ->orderBy('nama_departemen')
                                        ->pluck('nama_departemen', 'id')
                                        ->all())
                                    ->searchable()
                                    ->preload()
                                    ->nullable()
                                    ->placeholder('Umum / Semua Divisi'),
                            ]),

                        Grid::make(2)
                            ->schema([
                                Select::make('account_kas_id')
                                    ->label('Akun COA Kas / Bank Pembayar (Kredit)')
                                    ->options(fn (?OperasionalPay $record) => static::cashBankCoaOptions($record?->account_kas_id))
                                    ->default(fn () => OperasionalPay::defaultKasKecilCoaId())
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                Select::make('account_beban_id')
                                    ->label('Akun COA Beban / Aset (Debit)')
                                    ->options(fn (?OperasionalPay $record) => static::expenseAndAssetCoaOptions($record?->account_beban_id))
                                    ->searchable()
                                    ->preload()
                                    ->required()
                                    ->helperText('Otomatis disarankan saat pilih kategori; bebas diubah ke COA Beban/Inventaris mana saja.'),
                            ]),

                        Grid::make(3)
                            ->schema([
                                TextInput::make('penerima_nama')
                                    ->label('Toko / Penerima Dana (Opsional)')
                                    ->maxLength(150)
                                    ->placeholder('Contoh: Toko Listrik Jaya, Indomaret, Tokopedia'),

                                Select::make('karyawan_id')
                                    ->label('Karyawan Pemohon / PIC')
                                    ->relationship('karyawan', 'nama')
                                    ->default(fn () => $linkedKaryawan()?->id)
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                TextInput::make('nominal')
                                    ->label('Nominal Total')
                                    ->prefix('Rp')
                                    ->currencyMask(2)
                                    ->placeholder('0')
                                    ->required()
                                    ->helperText('Terisi otomatis jika rincian item di bawah ditambahkan.'),
                            ]),

                        Textarea::make('keterangan')
                            ->label('Uraian / Keperluan')
                            ->rows(2)
                            ->required()
                            ->placeholder('Contoh: Beli 4 lampu LED 18W ruang cetak, ATK kantor, bensin pengiriman, dll...'),

                        FileUpload::make('bukti_struk')
                            ->label('Foto Struk / Nota / Kwitansi (Opsional)')
                            ->disk('public')
                            ->directory('operasional-bukti')
                            ->visibility('public')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(5120)
                            ->imagePreviewHeight('160')
                            ->openable()
                            ->downloadable()
                            ->helperText('JPG, PNG, WEBP, atau PDF (maks. 5 MB).'),
                    ]),

                Section::make('Rincian Item Belanja (Opsional)')
                    ->description('Tambahkan jika dalam 1 nota/struk terdapat beberapa barang agar tercatat rapi di detail & Voucher PDF.')
                    ->collapsed(fn (?OperasionalPay $record): bool => ! ($record && $record->items()->exists()))
                    ->schema([
                        Repeater::make('items')
                            ->relationship('items')
                            ->hiddenLabel()
                            ->defaultItems(0)
                            ->addActionLabel('+ Tambah Item Belanja')
                            ->reorderable(false)
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $total = PengajuanOperasionalResource::computeItemsTotal($state);
                                if ($total > 0) {
                                    $set('nominal', MoneyHelper::format($total, 2));
                                }
                            })
                            ->schema([
                                Grid::make(12)
                                    ->schema([
                                        TextInput::make('nama_item')
                                            ->label('Nama Barang / Jasa')
                                            ->required()
                                            ->maxLength(200)
                                            ->columnSpan(['default' => 12, 'md' => 4]),

                                        TextInput::make('qty')
                                            ->label('Qty')
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(0.01)
                                            ->step('any')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                                $qty = max(0.0, (float) (MoneyHelper::clean($state) ?? 0));
                                                $harga = max(0.0, (float) (MoneyHelper::clean($get('harga_satuan')) ?? 0));
                                                $set('subtotal', MoneyHelper::format(round($qty * $harga, 2), 2));
                                                $total = PengajuanOperasionalResource::computeItemsTotal($get('../../items'));
                                                if ($total > 0) {
                                                    $set('../../nominal', MoneyHelper::format($total, 2));
                                                }
                                            })
                                            ->columnSpan(['default' => 6, 'md' => 2]),

                                        TextInput::make('satuan')
                                            ->label('Satuan')
                                            ->default('pcs')
                                            ->datalist(array_keys(OperasionalPay::SATUAN_OPTIONS))
                                            ->required()
                                            ->maxLength(30)
                                            ->columnSpan(['default' => 6, 'md' => 2]),

                                        TextInput::make('harga_satuan')
                                            ->label('Harga Satuan')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                                $qty = max(0.0, (float) (MoneyHelper::clean($get('qty')) ?? 0));
                                                $harga = max(0.0, (float) (MoneyHelper::clean($state) ?? 0));
                                                $set('subtotal', MoneyHelper::format(round($qty * $harga, 2), 2));
                                                $total = PengajuanOperasionalResource::computeItemsTotal($get('../../items'));
                                                if ($total > 0) {
                                                    $set('../../nominal', MoneyHelper::format($total, 2));
                                                }
                                            })
                                            ->columnSpan(['default' => 6, 'md' => 2]),

                                        TextInput::make('subtotal')
                                            ->label('Subtotal')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->disabled()
                                            ->dehydrated(true)
                                            ->columnSpan(['default' => 6, 'md' => 2]),

                                        TextInput::make('catatan')
                                            ->label('Catatan Item (Opsional)')
                                            ->maxLength(255)
                                            ->columnSpan(12),
                                    ]),
                            ]),
                    ]),

                Section::make('Detail Tambahan — Vendor, Mesin, Kendaraan & Referensi (Opsional)')
                    ->collapsed()
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                Select::make('supplier_id')
                                    ->label('Vendor Terdaftar (Opsional)')
                                    ->options(function (?OperasionalPay $record): array {
                                        $opts = AppCache::financeVendorOptions();
                                        if ($record?->supplier_id && ! array_key_exists($record->supplier_id, $opts)) {
                                            $s = MasterSupplier::find($record->supplier_id);
                                            if ($s) {
                                                $opts[$s->id] = $s->display_label;
                                            }
                                        }

                                        return $opts;
                                    })
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->placeholder('Kosongkan untuk belanja non-vendor')
                                    ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                        if (! $state || filled($get('account_beban_id'))) {
                                            return;
                                        }
                                        $coaId = MasterSupplier::where('id', $state)->value('default_coa_beban_id');
                                        if ($coaId) {
                                            $set('account_beban_id', $coaId);
                                        }
                                    })
                                    ->createOptionAction(fn (FormAction $action) => $action
                                        ->modalHeading('Tambah Vendor Barang & Jasa Baru')
                                        ->modalSubmitActionLabel('Simpan Vendor')
                                        ->modalWidth('lg'))
                                    ->createOptionForm(MasterSupplierResource::quickCreateOptionForm(MasterSupplier::KATEGORI_JASA))
                                    ->createOptionUsing(fn (array $data): int => MasterSupplierResource::quickCreateOptionUsing($data, MasterSupplier::KATEGORI_JASA)),

                                TextInput::make('gudang')
                                    ->label('Gudang / Lokasi')
                                    ->default('TTC')
                                    ->datalist(['TTC', 'UGRMS']),

                                TextInput::make('kode')
                                    ->label('Ref. Nota / Order ID')
                                    ->placeholder('Opsional — mis. OR-26-...'),
                            ]),

                        Grid::make(3)
                            ->schema([
                                Select::make('mesin')
                                    ->label('Alokasi Unit Mesin')
                                    ->options([
                                        'Printing Flexo'       => 'Printing Flexo (Mesin Cetak)',
                                        'Diecut Flexo'         => 'Diecut Flexo (Mesin Pond / Potong)',
                                        'CTP / Plat Flexo'     => 'CTP / Plat Flexo (Unit Pembuatan Plat)',
                                        'Kendaraan / Armada'   => 'Kendaraan / Armada Operasional',
                                        'Umum / Gedung Kantor' => 'Umum / Fasilitas Pabrik & Kantor',
                                    ])
                                    ->searchable()
                                    ->nullable()
                                    ->placeholder('Pilih Mesin / Unit (Opsional)'),

                                TextInput::make('nopol')
                                    ->label('No. Polisi Kendaraan')
                                    ->placeholder('Contoh: L 1234 AB'),

                                TextInput::make('odometer')
                                    ->label('Odometer / KM'),
                            ]),

                        Grid::make(2)
                            ->visibleOn('edit')
                            ->schema([
                                TextInput::make('kode_transaksi')
                                    ->label('Kode Transaksi')
                                    ->disabled(),

                                Select::make('status')
                                    ->options([
                                        'ACTIVE'   => 'ACTIVE',
                                        'INACTIVE' => 'INACTIVE',
                                    ])
                                    ->default('ACTIVE'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('kode_transaksi')
                    ->label('Kode')
                    ->searchable()
                    ->weight('medium')
                    ->description(fn (OperasionalPay $record): ?string => $record->tanggal_transaksi?->format('d M Y'))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('tanggal_transaksi', $direction)),

                Tables\Columns\TextColumn::make('departemen.nama_departemen')
                    ->label('Divisi & Kategori')
                    ->placeholder('Umum')
                    ->weight('medium')
                    ->description(fn (OperasionalPay $record): ?string => $record->jenis ?: null)
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('keterangan')
                    ->label('Uraian & Item')
                    ->limit(38)
                    ->tooltip(fn (OperasionalPay $record): string => $record->items_count > 0
                        ? $record->items_summary . ($record->keterangan ? ' — ' . $record->keterangan : '')
                        : (string) ($record->keterangan ?? ''))
                    ->description(function (OperasionalPay $record): ?string {
                        $parts = [];
                        if ($record->items_count > 0) {
                            $parts[] = $record->items_count . ' item: ' . Str::limit($record->items_summary, 36);
                        }
                        if ($record->display_penerima !== '-') {
                            $parts[] = $record->display_penerima;
                        }

                        return ! empty($parts) ? implode(' · ', $parts) : null;
                    })
                    ->searchable(),

                Tables\Columns\TextColumn::make('accountBeban.nama_akun')
                    ->label('Pos COA')
                    ->placeholder('Menunggu ACC')
                    ->limit(28)
                    ->tooltip(fn (OperasionalPay $record): ?string => $record->accountBeban
                        ? trim($record->accountBeban->kode_akun) . ' - ' . $record->accountBeban->nama_akun
                            . ($record->accountKas ? ' (via ' . $record->accountKas->nama_akun . ')' : '')
                        : null)
                    ->description(fn (OperasionalPay $record): ?string => $record->accountKas
                        ? 'via ' . Str::limit($record->accountKas->nama_akun, 28)
                        : null)
                    ->searchable(),

                Tables\Columns\TextColumn::make('nominal')
                    ->label('Nominal')
                    ->formatStateUsing(function ($state) {
                        $val = (float) $state;

                        return 'Rp ' . (fmod(round($val, 2), 1.0) != 0.0
                            ? number_format($val, 2, ',', '.')
                            : number_format($val, 0, ',', '.'));
                    })
                    ->alignRight()
                    ->weight('medium')
                    ->sortable(),

                Tables\Columns\TextColumn::make('approval_status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => OperasionalPay::APPROVAL_STATUS_LABELS[$state ?? OperasionalPay::APPROVAL_APPROVED] ?? ($state ?: '-'))
                    ->color(fn (?string $state): string => match ($state) {
                        OperasionalPay::APPROVAL_PENDING  => 'warning',
                        OperasionalPay::APPROVAL_REJECTED => 'danger',
                        default                           => 'success',
                    })
                    ->tooltip(fn (OperasionalPay $record): ?string => $record->isRejected()
                        ? 'Ditolak: ' . ($record->rejected_reason ?: '-')
                        : null),

                Tables\Columns\TextColumn::make('display_penerima')
                    ->label('Toko / Penerima')
                    ->limit(24)
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->where(function (Builder $q) use ($search) {
                            $q->where('penerima_nama', 'like', "%{$search}%")
                                ->orWhereHas('supplier', fn (Builder $s) => $s->where('nama_supplier', 'like', "%{$search}%"));
                        });
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('accountKas.nama_akun')
                    ->label('Akun Pembayar')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('bukti_struk')
                    ->label('Struk')
                    ->formatStateUsing(fn (?string $state): ?string => filled($state) ? 'Lihat' : null)
                    ->placeholder('—')
                    ->badge(fn (OperasionalPay $record): bool => filled($record->bukti_struk))
                    ->color(fn (OperasionalPay $record): string => filled($record->bukti_struk) ? 'success' : 'gray')
                    ->url(fn (OperasionalPay $record): ?string => filled($record->bukti_struk) ? Storage::disk('public')->url($record->bukti_struk) : null)
                    ->openUrlInNewTab()
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('karyawan.nama')
                    ->label('PIC / Pemohon')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('mesin')
                    ->label('Unit Mesin')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('kode')
                    ->label('Ref. Order ID')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('departemen_id')
                    ->label('Divisi')
                    ->options(fn () => MasterDepartemen::query()
                        ->orderBy('nama_departemen')
                        ->pluck('nama_departemen', 'id')
                        ->all())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('jenis')
                    ->label('Kategori Pengeluaran')
                    ->options(OperasionalPay::kategoriOptions(includeKomisi: true))
                    ->searchable(),

                Tables\Filters\SelectFilter::make('account_kas_id')
                    ->label('Akun Pembayar')
                    ->options(fn () => static::cashBankCoaOptions()),

                Tables\Filters\SelectFilter::make('supplier_id')
                    ->label('Vendor Barang & Jasa')
                    ->options(fn () => AppCache::financeVendorOptions())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('mesin')
                    ->label('Unit Mesin')
                    ->options([
                        'Printing Flexo'       => 'Printing Flexo',
                        'Diecut Flexo'         => 'Diecut Flexo',
                        'CTP / Plat Flexo'     => 'CTP / Plat Flexo',
                        'Kendaraan / Armada'   => 'Kendaraan / Armada',
                        'Umum / Gedung Kantor' => 'Umum / Gedung Kantor',
                    ]),

                Tables\Filters\TernaryFilter::make('bukti_struk')
                    ->label('Kelengkapan Struk / Nota')
                    ->placeholder('Semua Transaksi')
                    ->trueLabel('Sudah Ada Struk')
                    ->falseLabel('Belum Ada Struk')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('bukti_struk')->where('bukti_struk', '!=', ''),
                        false: fn (Builder $query) => $query->where(fn (Builder $q) => $q->whereNull('bukti_struk')->orWhere('bukti_struk', '')),
                    ),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    FinanceBulkActions::amountSummary('nominal', 'Hitung Total Operasional Terpilih', 'Total Nominal'),
                    FinanceBulkActions::csvExport(
                        'operasional-keluar',
                        ['Kode', 'Tanggal', 'Divisi', 'Status ACC', 'Kategori', 'Toko / Penerima', 'PIC', 'COA Beban', 'COA Kas/Bank', 'Nominal', 'Keterangan'],
                        fn (OperasionalPay $r): array => [
                            $r->kode_transaksi,
                            $r->tanggal_transaksi?->format('Y-m-d') ?? '',
                            (string) ($r->departemen?->nama_departemen ?? 'Umum'),
                            OperasionalPay::APPROVAL_STATUS_LABELS[$r->approval_status ?? OperasionalPay::APPROVAL_APPROVED] ?? 'Disetujui',
                            (string) ($r->jenis ?? ''),
                            $r->display_penerima,
                            (string) ($r->karyawan?->nama ?? ''),
                            $r->accountBeban ? trim($r->accountBeban->kode_akun) . ' - ' . $r->accountBeban->nama_akun : '',
                            $r->accountKas ? trim($r->accountKas->kode_akun) . ' - ' . $r->accountKas->nama_akun : '',
                            (float) ($r->nominal ?? 0),
                            (string) ($r->keterangan ?? ''),
                        ],
                    ),
                    FinanceBulkActions::safeDelete(
                        fn (OperasionalPay $record) => app(TreasuryService::class)->deleteOperasional($record),
                        label: 'Hapus Operasional Terpilih',
                        modalDescription: 'Menghapus transaksi operasional terpilih sekaligus membersihkan mutasi jurnal COA terkait.',
                    ),
                ]),
            ])
            ->actions([
                Tables\Actions\Action::make('acc_pengajuan')
                    ->label('ACC')
                    ->icon('heroicon-m-check')
                    ->color('success')
                    ->size('xs')
                    ->outlined()
                    ->button()
                    ->visible(fn (OperasionalPay $record): bool => $record->isPendingApproval() && static::canApproveOrReject())
                    ->modalHeading(fn (OperasionalPay $record): string => 'ACC Pengajuan ' . $record->kode_transaksi)
                    ->modalDescription('Tentukan akun Kas/Bank pembayar dan pos COA Beban/Aset untuk menyetujui dan memposting ke Buku Besar.')
                    ->modalSubmitActionLabel('Setujui & Posting')
                    ->modalWidth('3xl')
                    ->form(fn (OperasionalPay $record): array => static::approveFormSchema($record))
                    ->action(function (OperasionalPay $record, array $data): void {
                        app(TreasuryService::class)->approveOperasional($record, $data);

                        Notification::make()
                            ->title('Pengajuan Di-ACC & Diposting')
                            ->body("{$record->kode_transaksi} berhasil disetujui dan masuk ke Buku Besar.")
                            ->success()
                            ->send();
                    }),

                Tables\Actions\Action::make('tolak_pengajuan')
                    ->label('Tolak')
                    ->icon('heroicon-m-x-mark')
                    ->color('danger')
                    ->size('xs')
                    ->outlined()
                    ->button()
                    ->visible(fn (OperasionalPay $record): bool => $record->isPendingApproval() && static::canApproveOrReject())
                    ->modalHeading(fn (OperasionalPay $record): string => 'Tolak Pengajuan ' . $record->kode_transaksi)
                    ->modalSubmitActionLabel('Tolak Pengajuan')
                    ->modalWidth('md')
                    ->form([
                        Textarea::make('rejected_reason')
                            ->label('Alasan Penolakan')
                            ->required()
                            ->rows(3)
                            ->placeholder('Jelaskan alasan penolakan agar divisi pemohon mengetahui tindak lanjutnya...'),
                    ])
                    ->action(function (OperasionalPay $record, array $data): void {
                        app(TreasuryService::class)->rejectOperasional($record, (string) $data['rejected_reason']);

                        Notification::make()
                            ->title('Pengajuan Ditolak')
                            ->body("{$record->kode_transaksi} telah ditolak tanpa mutasi jurnal.")
                            ->warning()
                            ->send();
                    }),

                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ViewAction::make()
                        ->label('Lihat Detail'),
                    Tables\Actions\Action::make('lihat_struk')
                        ->label('Lihat Foto Struk')
                        ->icon('heroicon-o-photo')
                        ->color('success')
                        ->visible(fn (OperasionalPay $record): bool => filled($record->bukti_struk))
                        ->url(fn (OperasionalPay $record): string => Storage::disk('public')->url($record->bukti_struk))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('preview_pdf')
                        ->label(fn (OperasionalPay $record) => (str_starts_with((string) $record->kode_transaksi, 'COM-') || str_contains((string) $record->jenis, 'KOMISI')) ? 'Form Komisi PDF' : 'Voucher PDF')
                        ->icon('heroicon-o-printer')
                        ->color('info')
                        ->visible(fn (OperasionalPay $record): bool => $record->isApproved())
                        ->url(fn (OperasionalPay $record) => (str_starts_with((string) $record->kode_transaksi, 'COM-') || str_contains((string) $record->jenis, 'KOMISI'))
                            ? route('finance.commission.preview', $record->kode ?: $record->kode_transaksi)
                            : route('finance.voucher.operasional.preview', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->visible(fn (OperasionalPay $record): bool => $record->isApproved())
                        ->url(fn (OperasionalPay $record) => (str_starts_with((string) $record->kode_transaksi, 'COM-') || str_contains((string) $record->jenis, 'KOMISI'))
                            ? route('finance.commission.download', $record->kode ?: $record->kode_transaksi)
                            : route('finance.voucher.operasional.download', $record)),
                    Tables\Actions\EditAction::make()
                        ->visible(fn (OperasionalPay $record): bool => $record->isApproved()),
                    Tables\Actions\DeleteAction::make()
                        ->using(fn ($record) => app(TreasuryService::class)->deleteOperasional($record)),
                ])
                    ->tooltip('Aksi lainnya')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('xs')
                    ->color('gray')
                    ->dropdownPlacement('bottom-end'),
            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return PengajuanOperasionalResource::infolist($infolist);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['accountKas', 'accountBeban', 'supplier', 'karyawan', 'departemen', 'items', 'approver', 'rejector'])
            ->withCount('items');
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListOperasionalPays::route('/'),
            'create' => Pages\CreateOperasionalPay::route('/create'),
            'view'   => Pages\ViewOperasionalPay::route('/{record}'),
            'edit'   => Pages\EditOperasionalPay::route('/{record}/edit'),
        ];
    }
}
