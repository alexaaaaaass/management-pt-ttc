<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\TransKasBankResource\Pages;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Models\TransKasBank;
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

class TransKasBankResource extends Resource
{
    protected static ?string $model = TransKasBank::class;
    protected static ?string $navigationGroup = 'Finance';
    protected static ?int $navigationSort = 5;
    protected static ?string $navigationIcon = 'heroicon-o-building-library';
    protected static ?string $modelLabel = 'Transaksi Bank';
    protected static ?string $pluralModelLabel = 'Transaksi Bank';

    public static function getNavigationLabel(): string
    {
        return 'Bank (Masuk & Keluar)';
    }

    public static function extractBankLabel(MasterCOA $coa): string
    {
        $name = trim((string) $coa->nama_akun);
        if (preg_match('/\(([^)]+)\)/', $name, $matches)) {
            return trim($matches[1]);
        }

        return $name;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                    ? 'Transaksi Bank Keluar'
                    : 'Transaksi Bank Masuk'
                )
                    ->description(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                        ? 'Catat transfer keluar / pembayaran dari rekening bank perusahaan.'
                        : 'Catat transfer masuk / penerimaan ke rekening bank perusahaan.'
                    )
                    ->extraAttributes(fn (Get $get) => [
                        'class' => 'rounded-xl p-4 shadow-sm bg-white dark:bg-gray-900 border-l-[6px] ' .
                            ($get('tipe_transaksi') === 'BANK_KELUAR' ? 'border-red-500' : 'border-green-500'),
                    ])
                    ->schema([
                        Hidden::make('tipe_transaksi')
                            ->default(fn () => request()->query('type', 'BANK_MASUK'))
                            ->dehydrated(true)
                            ->required(),

                        Hidden::make('periode')
                            ->default(fn () => now()->format('F Y'))
                            ->dehydrated(true),

                        Hidden::make('status')
                            ->default('ACTIVE')
                            ->dehydrated(true),

                        Placeholder::make('info_tipe')
                            ->label('Tipe Transaksi')
                            ->content(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                ? '🔴 Bank Keluar (Pengeluaran / Transfer via Rekening Bank)'
                                : '🟢 Bank Masuk (Penerimaan / Transfer via Rekening Bank)'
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
                                    ->required()
                                    ->default(now())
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
                                Select::make('account_bank_id')
                                    ->label(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                        ? 'Rekening Bank Asal (COA Bank)'
                                        : 'Rekening Bank Penerima (COA Bank)'
                                    )
                                    ->placeholder('Pilih rekening bank (BCA / BRI / Giro / dll)...')
                                    ->helperText(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                        ? 'COA rekening bank pengirim/pembayar (Kredit).'
                                        : 'COA rekening bank penerima dana masuk (Debit).'
                                    )
                                    ->relationship(
                                        name: 'accountBank',
                                        titleAttribute: 'nama_akun',
                                        modifyQueryUsing: fn (Builder $query, ?TransKasBank $record) => $query
                                            ->where(function (Builder $q) use ($record) {
                                                $q->where(function (Builder $sub) {
                                                    $sub->where('status', 'aktif')
                                                        ->where('kode_akun', 'like', '1%')
                                                        ->where('account_class', 'like', '%Bank%')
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
                                    ->optionsLimit(100)
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if (! $state) {
                                            return;
                                        }

                                        $coa = MasterCOA::find($state);
                                        if ($coa) {
                                            $set('bank', static::extractBankLabel($coa));
                                        }
                                    })
                                    ->required(),

                                Select::make('account_lawan_id')
                                    ->label(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                        ? 'Akun COA Tujuan / Pengeluaran (Untuk Apa?)'
                                        : 'Akun COA Sumber Dana (Dari Mana?)'
                                    )
                                    ->placeholder(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                        ? 'Pilih / ketik kode atau nama Master COA (misal: 602.301 Listrik, 103.302 Partisi, 201.105 Indigama)...'
                                        : 'Pilih / ketik kode atau nama Master COA (misal: 401.001 Penjualan, 301.001 Modal, 101.201 Piutang)...'
                                    )
                                    ->helperText(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                        ? 'Pilih dari seluruh Master COA aktif untuk pos pengeluaran/aset/transfer ini (Debit).'
                                        : 'Pilih dari seluruh Master COA aktif untuk pos sumber pemasukan ini (Kredit).'
                                    )
                                    ->relationship(
                                        name: 'accountLawan',
                                        titleAttribute: 'nama_akun',
                                        modifyQueryUsing: fn (Builder $query, ?TransKasBank $record) => $query
                                            ->where(function (Builder $q) use ($record) {
                                                $q->where(function (Builder $sub) {
                                                    $sub->where('status', 'aktif')
                                                        ->where(function (Builder $p) {
                                                            $p->where('posting', 'Yes')
                                                                ->orWhereNull('posting')
                                                                ->orWhere('posting', '');
                                                        });
                                                });
                                                if ($record?->account_lawan_id) {
                                                    $q->orWhere('id', $record->account_lawan_id);
                                                }
                                            })
                                            ->orderBy('kode_akun')
                                    )
                                    ->getOptionLabelFromRecordUsing(fn ($record) => trim($record->kode_akun) . ' - ' . $record->nama_akun)
                                    ->searchable(['kode_akun', 'nama_akun'])
                                    ->preload()
                                    ->optionsLimit(500)
                                    ->different('account_bank_id')
                                    ->validationMessages([
                                        'different' => 'Akun lawan tidak boleh sama dengan rekening bank.',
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
                            ->placeholder(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                ? 'Contoh: Transfer ke kasir untuk petty cash / pembayaran tagihan supplier...'
                                : 'Contoh: Transfer masuk dari customer / setoran modal operasional...'
                            ),

                        Section::make(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                            ? 'Vendor / Penerima Transfer & Rekening (Opsional)'
                            : 'Informasi Rekening / Customer (Opsional)'
                        )
                            ->description(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR'
                                ? 'Pilih Vendor Jasa / Supplier untuk auto-fill rekening tujuan & default COA beban, atau tambah vendor baru lewat tombol +.'
                                : 'Nama bank otomatis terisi saat rekening bank dipilih. Lengkapi atas nama / no rekening jika diperlukan.'
                            )
                            ->collapsed(fn (Get $get, ?TransKasBank $record) => $get('tipe_transaksi') !== 'BANK_KELUAR' && blank($record?->supplier_id))
                            ->schema([
                                Select::make('supplier_id')
                                    ->label('Vendor Jasa / Supplier (Opsional)')
                                    ->options(function (?TransKasBank $record): array {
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
                                    ->visible(fn (Get $get) => $get('tipe_transaksi') === 'BANK_KELUAR')
                                    ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                        if (! $state) {
                                            return;
                                        }
                                        $vendor = MasterSupplier::find($state);
                                        if (! $vendor) {
                                            return;
                                        }
                                        if (filled($vendor->nama_bank)) {
                                            $set('bank', $vendor->nama_bank);
                                        }
                                        if (filled($vendor->atas_nama_rekening)) {
                                            $set('atas_nama', $vendor->atas_nama_rekening);
                                        }
                                        if (filled($vendor->no_rekening)) {
                                            $set('no_rekening', $vendor->no_rekening);
                                        }
                                        if (blank($get('account_lawan_id')) && $vendor->default_coa_beban_id) {
                                            $set('account_lawan_id', $vendor->default_coa_beban_id);
                                        }
                                    })
                                    ->createOptionAction(fn (FormAction $action) => $action
                                        ->modalHeading('Tambah Vendor Jasa / Supplier Baru')
                                        ->modalSubmitActionLabel('Simpan Vendor')
                                        ->modalWidth('lg'))
                                    ->createOptionForm(MasterSupplierResource::quickCreateOptionForm(MasterSupplier::KATEGORI_JASA))
                                    ->createOptionUsing(fn (array $data): int => MasterSupplierResource::quickCreateOptionUsing($data, MasterSupplier::KATEGORI_JASA)),

                                Select::make('customer_id')
                                    ->label('Customer (Opsional)')
                                    ->relationship('customer', 'nama_customer')
                                    ->searchable()
                                    ->preload()
                                    ->placeholder('Pilih Customer jika ada')
                                    ->visible(fn (Get $get) => $get('tipe_transaksi') !== 'BANK_KELUAR'),

                                Grid::make(2)
                                    ->schema([
                                        TextInput::make('bank')
                                            ->label('Nama Bank')
                                            ->placeholder('Otomatis terisi dari vendor atau akun bank'),

                                        TextInput::make('atas_nama')
                                            ->label('Atas Nama (A/N)')
                                            ->placeholder('Nama pemilik rekening tujuan/pengirim'),
                                    ]),

                                TextInput::make('no_rekening')
                                    ->label('Nomor Rekening')
                                    ->placeholder('Nomor rekening (opsional)'),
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
                    ->color(fn (TransKasBank $record): string => $record->isMirror() ? 'gray' : 'primary')
                    ->description(fn (TransKasBank $record): ?string => $record->isMirror()
                        ? "Auto-mirror dari {$record->mirror_source_code}"
                        : null),

                Tables\Columns\BadgeColumn::make('tipe_transaksi')
                    ->label('Tipe')
                    ->colors([
                        'success' => 'BANK_MASUK',
                        'danger'  => 'BANK_KELUAR',
                    ])
                    ->formatStateUsing(fn ($state) => $state === 'BANK_KELUAR' ? 'Bank Keluar' : 'Bank Masuk'),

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

                Tables\Columns\TextColumn::make('accountBank.nama_akun')
                    ->label('Rekening Bank')
                    ->formatStateUsing(fn ($record) => $record->accountBank
                        ? trim($record->accountBank->kode_akun) . ' - ' . $record->accountBank->nama_akun
                        : '-')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('accountLawan.nama_akun')
                    ->label('Sumber / Tujuan')
                    ->formatStateUsing(fn ($record) => $record->accountLawan
                        ? trim($record->accountLawan->kode_akun) . ' - ' . $record->accountLawan->nama_akun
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
                    ->getStateUsing(fn (TransKasBank $record): string => $record->supplier?->nama_supplier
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

                Tables\Filters\SelectFilter::make('account_bank_id')
                    ->label('Rekening Bank')
                    ->options(fn () => MasterCOA::query()
                        ->where('status', 'aktif')
                        ->where('kode_akun', 'like', '1%')
                        ->where('account_class', 'like', '%Bank%')
                        ->where(function (Builder $p) {
                            $p->where('posting', 'Yes')->orWhereNull('posting')->orWhere('posting', '');
                        })
                        ->orderBy('kode_akun')
                        ->get()
                        ->mapWithKeys(fn ($coa) => [$coa->id => trim($coa->kode_akun) . ' - ' . $coa->nama_akun])
                        ->toArray())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('supplier_id')
                    ->label('Vendor / Supplier')
                    ->options(fn () => AppCache::financeVendorOptions())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('gudang')
                    ->label('Gudang')
                    ->options(fn () => TransKasBank::query()
                        ->whereNotNull('gudang')
                        ->where('gudang', '!=', '')
                        ->distinct()
                        ->orderBy('gudang')
                        ->pluck('gudang', 'gudang')
                        ->toArray()),
            ])
            ->headerActions([
                Tables\Actions\Action::make('bank_masuk')
                    ->label('Bank Masuk')
                    ->icon('heroicon-o-arrow-down-circle')
                    ->color('success')
                    ->url(fn () => static::getUrl('create', ['type' => 'BANK_MASUK'])),

                Tables\Actions\Action::make('bank_keluar')
                    ->label('Bank Keluar')
                    ->icon('heroicon-o-arrow-up-circle')
                    ->color('danger')
                    ->url(fn () => static::getUrl('create', ['type' => 'BANK_KELUAR'])),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    FinanceBulkActions::splitSummary('tipe_transaksi', 'BANK_MASUK', 'BANK_KELUAR', 'nominal', 'Bank Masuk', 'Bank Keluar'),
                    FinanceBulkActions::csvExport(
                        'transaksi-bank',
                        ['Kode', 'Tipe', 'Tanggal', 'Gudang', 'COA Bank', 'COA Lawan', 'Nominal', 'Keterangan'],
                        fn (TransKasBank $r): array => [
                            $r->kode_transaksi,
                            $r->tipe_transaksi,
                            $r->tanggal_transaksi?->format('Y-m-d') ?? '',
                            $r->gudang ?? '',
                            $r->accountBank ? trim($r->accountBank->kode_akun) . ' - ' . $r->accountBank->nama_akun : '',
                            $r->accountLawan ? trim($r->accountLawan->kode_akun) . ' - ' . $r->accountLawan->nama_akun : '',
                            (float) ($r->nominal ?? 0),
                            (string) ($r->keterangan ?? ''),
                        ],
                    ),
                    FinanceBulkActions::safeDelete(
                        fn (TransKasBank $record) => app(TreasuryService::class)->deleteBank($record),
                        canDelete: fn (TransKasBank $record): bool => ! $record->isMirror(),
                        label: 'Hapus Transaksi Bank Terpilih',
                        modalDescription: 'Menghapus transaksi bank terpilih sekaligus membersihkan mutasi jurnal COA terkait dan baris mirror pasangannya. Baris auto-mirror akan dilewati otomatis.',
                    ),
                ]),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('open_source')
                        ->label('Buka Transaksi Asal')
                        ->icon('heroicon-o-arrow-top-right-on-square')
                        ->color('info')
                        ->visible(fn (TransKasBank $record): bool => $record->isMirror())
                        ->url(fn (TransKasBank $record): string => $record->mirror_source_type === 'TRANS_KAS'
                            ? TransKasResource::getUrl('edit', ['record' => $record->mirror_source_id])
                            : static::getUrl('edit', ['record' => $record->mirror_source_id])),
                    Tables\Actions\Action::make('preview_pdf')
                        ->label('Voucher PDF')
                        ->icon('heroicon-o-printer')
                        ->color('info')
                        ->url(fn (TransKasBank $record) => route('finance.voucher.bank.preview', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn (TransKasBank $record) => route('finance.voucher.bank.download', $record)),
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make()
                        ->hidden(fn (TransKasBank $record): bool => $record->isMirror()),
                    Tables\Actions\DeleteAction::make()
                        ->hidden(fn (TransKasBank $record): bool => $record->isMirror())
                        ->using(fn ($record) => app(TreasuryService::class)->deleteBank($record)),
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
        return parent::getEloquentQuery()->with(['accountBank', 'accountLawan', 'supplier', 'customer']);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListTransKasBanks::route('/'),
            'create' => Pages\CreateTransKasBank::route('/create'),
            'edit'   => Pages\EditTransKasBank::route('/{record}/edit'),
            'view'   => Pages\ViewTransKasBank::route('/{record}'),
        ];
    }
}
