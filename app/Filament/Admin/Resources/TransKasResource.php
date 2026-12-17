<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\TransKasResource\Pages;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Models\TransKas;
use App\Services\Finance\TreasuryService;
use App\Support\AppCache;
use App\Support\Filament\FinanceBulkActions;
use Carbon\Carbon;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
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

class TransKasResource extends Resource
{
    protected static ?string $model = TransKas::class;
    protected static ?string $navigationGroup = 'Finance';
    protected static ?int $navigationSort = 4;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $modelLabel = 'Transaksi Kas';
    protected static ?string $pluralModelLabel = 'Transaksi Kas';

    public static function getNavigationLabel(): string
    {
        return 'Kas (Masuk & Keluar)';
    }

    public static function getDefaultKasCoaId(): ?int
    {
        return MasterCOA::whereIn('kode_akun', ['101.001', '1116'])
            ->where('status', 'aktif')
            ->where('posting', 'Yes')
            ->orderByRaw("FIELD(kode_akun, '101.001', '1116')")
            ->value('id')
            ?? MasterCOA::where('account_class', 'Current - Cash')
                ->where('status', 'aktif')
                ->where('posting', 'Yes')
                ->orderBy('kode_akun')
                ->value('id');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                    ? 'Transaksi Kas Keluar'
                    : 'Transaksi Kas Masuk'
                )
                    ->description(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                        ? 'Catat pengeluaran uang tunai fisik dari kas kecil/laci kasir.'
                        : 'Catat penerimaan uang tunai fisik masuk ke kas kecil/laci kasir.'
                    )
                    ->extraAttributes(fn (Get $get) => [
                        'class' => $get('tipe_transaksi') === 'KAS_KELUAR'
                            ? 'border-s-8 border-danger-500 dark:border-danger-400 rounded-2xl bg-white dark:bg-gray-900'
                            : 'border-s-8 border-success-500 dark:border-success-400 rounded-2xl bg-white dark:bg-gray-900',
                    ])
                    ->schema([
                        Hidden::make('tipe_transaksi')
                            ->default(fn () => request()->query('type', 'KAS_MASUK'))
                            ->dehydrated(true)
                            ->required(),

                        Hidden::make('periode')
                            ->default(fn () => now()->format('F Y'))
                            ->dehydrated(true),

                        Hidden::make('status')
                            ->default('ACTIVE')
                            ->dehydrated(true),

                        Placeholder::make('tipe_transaksi_placeholder')
                            ->label('Tipe Transaksi')
                            ->content(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                                ? '🔴 Kas Keluar (Pengeluaran Tunai)'
                                : '🟢 Kas Masuk (Penerimaan Tunai)'
                            ),

                        Grid::make(3)
                            ->schema([
                                TextInput::make('kode_transaksi')
                                    ->label('Kode Transaksi')
                                    ->disabled()
                                    ->dehydrated(true)
                                    ->default('AUTO'),

                                DatePicker::make('tanggal_transaksi')
                                    ->label('Tanggal Transaksi')
                                    ->default(now())
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if ($state) {
                                            $set('periode', Carbon::parse($state)->format('F Y'));
                                        }
                                    }),

                                TextInput::make('gudang')
                                    ->label('Gudang')
                                    ->default('TTC')
                                    ->datalist(['TTC', 'UGRMS'])
                                    ->placeholder('Contoh: TTC'),
                            ]),

                        Grid::make(2)
                            ->schema([
                                Select::make('account_kas_id')
                                    ->label(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                                        ? 'Akun COA Kas (Keluar dari Kas)'
                                        : 'Akun COA Kas (Masuk ke Kas)'
                                    )
                                    ->helperText(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                                        ? 'COA kas tunai/petty cash pembayar (Kredit).'
                                        : 'COA kas tunai/petty cash penerima (Debit).'
                                    )
                                    ->default(fn () => static::getDefaultKasCoaId())
                                    ->relationship(
                                        name: 'accountKas',
                                        titleAttribute: 'nama_akun',
                                        modifyQueryUsing: fn (Builder $query, ?TransKas $record) => $query
                                            ->where(function (Builder $q) use ($record) {
                                                $q->where(function (Builder $sub) {
                                                    $sub->where('status', 'aktif')
                                                        ->where(function (Builder $c) {
                                                            $c->where('account_class', 'like', '%Cash%')
                                                                ->orWhere('kode_akun', '101.001')
                                                                ->orWhere('kode_akun', '1116');
                                                        })
                                                        ->where(function (Builder $p) {
                                                            $p->where('posting', 'Yes')
                                                                ->orWhereNull('posting')
                                                                ->orWhere('posting', '');
                                                        });
                                                });

                                                if ($record?->account_kas_id) {
                                                    $q->orWhere('id', $record->account_kas_id);
                                                }
                                            })
                                            ->orderBy('kode_akun')
                                    )
                                    ->getOptionLabelFromRecordUsing(fn ($record) => trim($record->kode_akun) . ' - ' . $record->nama_akun)
                                    ->searchable(['kode_akun', 'nama_akun'])
                                    ->preload()
                                    ->optionsLimit(100)
                                    ->required(),

                                Select::make('account_bank_id')
                                    ->label(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                                        ? 'Akun COA Keperluan Pengeluaran (Untuk Apa?)'
                                        : 'Akun COA Sumber Uang (Dari Mana?)'
                                    )
                                    ->placeholder(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                                        ? 'Pilih / ketik kode atau nama Master COA (misal: 602.201 BBM, 602.502 Adm Umum, 101.102 Bank BRI Tabungan PT)...'
                                        : 'Pilih / ketik kode atau nama Master COA (misal: 101.101 Bank BCA PT, 101.103 Bank BRI Giro PT, 401.001 Penjualan)...'
                                    )
                                    ->helperText(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                                        ? 'Pilih dari seluruh Master COA aktif untuk pos pengeluaran/setor bank ini (Debit).'
                                        : 'Pilih dari seluruh Master COA aktif untuk pos sumber kas masuk ini (Kredit).'
                                    )
                                    ->relationship(
                                        name: 'accountBank',
                                        titleAttribute: 'nama_akun',
                                        modifyQueryUsing: fn (Builder $query, ?TransKas $record) => $query
                                            ->where(function (Builder $q) use ($record) {
                                                $q->where(function (Builder $sub) {
                                                    $sub->where('status', 'aktif')
                                                        ->where(function (Builder $p) {
                                                            $p->where('posting', 'Yes')
                                                                ->orWhereNull('posting')
                                                                ->orWhere('posting', '');
                                                        });
                                                });
                                                if ($record?->account_bank_id) {
                                                    $q->orWhere('id', $record->account_bank_id);
                                                }
                                            })
                                            ->orderBy('kode_akun')
                                    )
                                    ->getOptionLabelFromRecordUsing(fn ($record) => trim($record->kode_akun) . ' - ' . $record->nama_akun)
                                    ->searchable(['kode_akun', 'nama_akun'])
                                    ->preload()
                                    ->optionsLimit(500)
                                    ->different('account_kas_id')
                                    ->validationMessages([
                                        'different' => 'Akun lawan tidak boleh sama dengan akun kas.',
                                    ])
                                    ->required(),
                            ]),

                        TextInput::make('nominal')
                            ->label('Nominal Transaksi')
                            ->prefix('Rp')
                            ->currencyMask(2)
                            ->placeholder('0.00')
                            ->required()
                            ->helperText('💡 Otomatis diberi pemisah ribuan saat diketik. Mendukung pecahan sen (contoh: 1,000,000.00).'),

                        Textarea::make('keterangan')
                            ->label('Keterangan')
                            ->rows(3)
                            ->placeholder(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR'
                                ? 'Contoh: Beli ATK kantor / BBM operasional / konsumsi rapat...'
                                : 'Contoh: Tarik tunai dari BCA untuk pengisian kas kecil...'
                            ),

                        Section::make('Info Tambahan & Rekanan (Opsional)')
                            ->description('Pilih Vendor Jasa / Supplier (saat Kas Keluar), karyawan penanggung jawab, atau customer.')
                            ->collapsed(fn (Get $get, ?TransKas $record) => $get('tipe_transaksi') !== 'KAS_KELUAR' && blank($record?->supplier_id))
                            ->columns(2)
                            ->schema([
                                Select::make('supplier_id')
                                    ->label('Vendor Jasa / Supplier (Opsional)')
                                    ->options(function (?TransKas $record): array {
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
                                    ->placeholder('Pilih Vendor Jasa / Supplier...')
                                    ->visible(fn (Get $get) => $get('tipe_transaksi') === 'KAS_KELUAR')
                                    ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                        if (! $state || filled($get('account_bank_id'))) {
                                            return;
                                        }
                                        $coaId = MasterSupplier::where('id', $state)->value('default_coa_beban_id');
                                        if ($coaId) {
                                            $set('account_bank_id', $coaId);
                                        }
                                    })
                                    ->createOptionAction(fn (FormAction $action) => $action
                                        ->modalHeading('Tambah Vendor Jasa / Supplier Baru')
                                        ->modalSubmitActionLabel('Simpan Vendor')
                                        ->modalWidth('lg'))
                                    ->createOptionForm(MasterSupplierResource::quickCreateOptionForm(MasterSupplier::KATEGORI_JASA))
                                    ->createOptionUsing(fn (array $data): int => MasterSupplierResource::quickCreateOptionUsing($data, MasterSupplier::KATEGORI_JASA)),

                                Select::make('karyawan_id')
                                    ->label('Karyawan / Penanggung Jawab')
                                    ->relationship('karyawan', 'nama')
                                    ->searchable()
                                    ->preload()
                                    ->placeholder('Pilih karyawan (opsional)'),

                                Select::make('customer_id')
                                    ->label('Customer')
                                    ->relationship('customer', 'nama_customer')
                                    ->searchable()
                                    ->preload()
                                    ->placeholder('Pilih customer (opsional)')
                                    ->visible(fn (Get $get) => $get('tipe_transaksi') !== 'KAS_KELUAR'),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('kode_transaksi')
                    ->label('Kode')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color(fn (TransKas $record): string => $record->isMirror() ? 'gray' : 'primary')
                    ->description(fn (TransKas $record): ?string => $record->isMirror()
                        ? "Auto-mirror dari {$record->mirror_source_code}"
                        : null),

                Tables\Columns\BadgeColumn::make('tipe_transaksi')
                    ->label('Tipe')
                    ->colors([
                        'success' => 'KAS_MASUK',
                        'danger'  => 'KAS_KELUAR',
                    ])
                    ->formatStateUsing(fn ($state) => $state === 'KAS_KELUAR' ? 'Kas Keluar' : 'Kas Masuk'),

                Tables\Columns\TextColumn::make('tanggal_transaksi')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('gudang')
                    ->label('Gudang')
                    ->placeholder('-')
                    ->searchable()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('accountKas.nama_akun')
                    ->label('Akun Kas')
                    ->formatStateUsing(fn ($record) => $record->accountKas
                        ? trim($record->accountKas->kode_akun) . ' - ' . $record->accountKas->nama_akun
                        : '-')
                    ->searchable(),

                Tables\Columns\TextColumn::make('accountBank.nama_akun')
                    ->label('Sumber / Keperluan')
                    ->formatStateUsing(fn ($record) => $record->accountBank
                        ? trim($record->accountBank->kode_akun) . ' - ' . $record->accountBank->nama_akun
                        : '-')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('nominal')
                    ->label('Nominal')
                    ->formatStateUsing(function ($state) {
                        $val = (float) $state;
                        return 'Rp ' . (fmod(round($val, 2), 1.0) != 0.0 ? number_format($val, 2, ',', '.') : number_format($val, 0, ',', '.'));
                    })
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable(),

                Tables\Columns\TextColumn::make('rekanan')
                    ->label('Vendor / Customer')
                    ->getStateUsing(fn (TransKas $record): string => $record->supplier?->nama_supplier
                        ?? $record->customer?->nama_customer
                        ?? '-')
                    ->limit(28)
                    ->toggleable(),

                Tables\Columns\TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->limit(35)
                    ->tooltip(fn ($record) => $record->keterangan)
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('tanggal_transaksi')
                    ->form([
                        DatePicker::make('dari')->label('Dari Tanggal'),
                        DatePicker::make('sampai')->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari'], fn (Builder $q, $date) => $q->whereDate('tanggal_transaksi', '>=', $date))
                            ->when($data['sampai'], fn (Builder $q, $date) => $q->whereDate('tanggal_transaksi', '<=', $date));
                    }),

                Tables\Filters\SelectFilter::make('supplier_id')
                    ->label('Vendor / Supplier')
                    ->options(fn () => AppCache::financeVendorOptions())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('gudang')
                    ->label('Gudang')
                    ->options(fn () => TransKas::query()
                        ->whereNotNull('gudang')
                        ->where('gudang', '!=', '')
                        ->distinct()
                        ->orderBy('gudang')
                        ->pluck('gudang', 'gudang')
                        ->toArray()),
            ])
            ->headerActions([
                Tables\Actions\Action::make('kas_masuk')
                    ->label('Kas Masuk')
                    ->icon('heroicon-o-arrow-down-circle')
                    ->color('success')
                    ->url(fn () => static::getUrl('create', ['type' => 'KAS_MASUK'])),

                Tables\Actions\Action::make('kas_keluar')
                    ->label('Kas Keluar')
                    ->icon('heroicon-o-arrow-up-circle')
                    ->color('danger')
                    ->url(fn () => static::getUrl('create', ['type' => 'KAS_KELUAR'])),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    FinanceBulkActions::splitSummary('tipe_transaksi', 'KAS_MASUK', 'KAS_KELUAR', 'nominal', 'Kas Masuk', 'Kas Keluar'),
                    FinanceBulkActions::csvExport(
                        'transaksi-kas',
                        ['Kode', 'Tipe', 'Tanggal', 'Gudang', 'COA Kas', 'COA Lawan', 'Nominal', 'Keterangan'],
                        fn (TransKas $r): array => [
                            $r->kode_transaksi,
                            $r->tipe_transaksi,
                            $r->tanggal_transaksi?->format('Y-m-d') ?? '',
                            $r->gudang ?? '',
                            $r->accountKas ? trim($r->accountKas->kode_akun) . ' - ' . $r->accountKas->nama_akun : '',
                            $r->accountBank ? trim($r->accountBank->kode_akun) . ' - ' . $r->accountBank->nama_akun : '',
                            (float) ($r->nominal ?? 0),
                            (string) ($r->keterangan ?? ''),
                        ],
                    ),
                    FinanceBulkActions::safeDelete(
                        fn (TransKas $record) => app(TreasuryService::class)->deleteKas($record),
                        canDelete: fn (TransKas $record): bool => ! $record->isMirror(),
                        label: 'Hapus Transaksi Kas Terpilih',
                        modalDescription: 'Menghapus transaksi kas terpilih sekaligus membersihkan mutasi jurnal COA terkait dan baris mirror pasangannya. Baris auto-mirror akan dilewati otomatis.',
                    ),
                ]),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('open_source')
                        ->label('Buka Transaksi Asal')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->color('info')
                        ->visible(fn (TransKas $record): bool => $record->isMirror())
                        ->url(fn (TransKas $record): string => $record->mirror_source_type === 'TRANS_BANK'
                            ? TransKasBankResource::getUrl('edit', ['record' => $record->mirror_source_id])
                            : static::getUrl('edit', ['record' => $record->mirror_source_id])),
                    Tables\Actions\Action::make('preview_pdf')
                        ->label('Voucher PDF')
                        ->icon('heroicon-o-printer')
                        ->color('info')
                        ->url(fn (TransKas $record) => route('finance.voucher.kas.preview', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn (TransKas $record) => route('finance.voucher.kas.download', $record)),
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make()
                        ->hidden(fn (TransKas $record): bool => $record->isMirror()),
                    Tables\Actions\DeleteAction::make()
                        ->hidden(fn (TransKas $record): bool => $record->isMirror())
                        ->using(fn ($record) => app(TreasuryService::class)->deleteKas($record)),
                ])
                    ->label('Aksi')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('sm')
                    ->color('primary')
                    ->button()
                    ->dropdownPlacement('bottom-end'),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['accountKas', 'accountBank', 'supplier', 'customer', 'karyawan']);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListTransKas::route('/'),
            'create' => Pages\CreateTransKas::route('/create'),
            'edit'   => Pages\EditTransKas::route('/{record}/edit'),
        ];
    }
}
