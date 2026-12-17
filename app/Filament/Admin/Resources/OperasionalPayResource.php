<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\OperasionalPayResource\Pages;
use App\Models\MasterSupplier;
use App\Models\OperasionalPay;
use App\Services\Finance\TreasuryService;
use App\Support\AppCache;
use App\Support\Filament\FinanceBulkActions;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Grid;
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
use Illuminate\Support\Facades\Storage;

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

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Transaksi Operasional Keluar')
                    ->extraAttributes([
                        'class' => 'rounded-3xl border-t-4 border-purple-500 shadow-sm bg-white dark:bg-gray-900',
                    ])
                    ->schema([
                        Grid::make(2)
                            ->schema([
                                TextInput::make('kode_transaksi')
                                    ->label('Kode Transaksi')
                                    ->disabled()
                                    ->default('AUTO'),

                                TextInput::make('gudang')
                                    ->default('TTC'),
                            ]),

                        Grid::make(2)
                            ->schema([
                                DatePicker::make('tanggal_transaksi')
                                    ->label('Tanggal Transaksi')
                                    ->required()
                                    ->default(now()),

                                TextInput::make('periode')
                                    ->default(now()->format('F Y')),
                            ]),

                        Grid::make(2)
                            ->schema([
                                Select::make('account_kas_id')
                                    ->label('Akun COA Kas / Bank Pembayar (Kredit)')
                                    ->relationship(
                                        name: 'accountKas',
                                        titleAttribute: 'nama_akun',
                                        modifyQueryUsing: fn (Builder $query, ?OperasionalPay $record) => $query
                                            ->where(function (Builder $q) use ($record) {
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

                                Select::make('account_beban_id')
                                    ->label('Akun COA Beban / Pengeluaran (Debit)')
                                    ->relationship(
                                        name: 'accountBeban',
                                        titleAttribute: 'nama_akun',
                                        modifyQueryUsing: fn (Builder $query, ?OperasionalPay $record) => $query
                                            ->where(function (Builder $q) use ($record) {
                                                $q->where(function (Builder $sub) {
                                                    $sub->where('status', 'aktif')
                                                        ->where(function (Builder $p) {
                                                            $p->where('posting', 'Yes')
                                                                ->orWhereNull('posting')
                                                                ->orWhere('posting', '');
                                                        });
                                                });
                                                if ($record?->account_beban_id) {
                                                    $q->orWhere('id', $record->account_beban_id);
                                                }
                                            })
                                            ->orderBy('kode_akun')
                                    )
                                    ->getOptionLabelFromRecordUsing(fn ($record) => trim($record->kode_akun) . ' - ' . $record->nama_akun)
                                    ->searchable(['kode_akun', 'nama_akun'])
                                    ->preload()
                                    ->optionsLimit(500)
                                    ->required(),
                            ]),

                        Grid::make(3)
                            ->schema([
                                Select::make('karyawan_id')
                                    ->label('Karyawan Pemohon / PIC')
                                    ->relationship('karyawan', 'nama')
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                Select::make('supplier_id')
                                    ->label('Vendor Pelaksana Jasa (Opsional)')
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
                                    ->placeholder('Pilih Vendor Jasa / Teknisi...')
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
                                        ->modalHeading('Tambah Vendor Jasa Baru')
                                        ->modalSubmitActionLabel('Simpan Vendor')
                                        ->modalWidth('lg'))
                                    ->createOptionForm(MasterSupplierResource::quickCreateOptionForm(MasterSupplier::KATEGORI_JASA))
                                    ->createOptionUsing(fn (array $data): int => MasterSupplierResource::quickCreateOptionUsing($data, MasterSupplier::KATEGORI_JASA)),

                                TextInput::make('nominal')
                                    ->label('Nominal Biaya')
                                    ->prefix('Rp')
                                    ->currencyMask(2)
                                    ->placeholder('0.00')
                                    ->required()
                                    ->helperText('Otomatis diberi pemisah ribuan saat diketik.'),
                            ]),

                        Section::make('Detail Kendaraan / Mesin (Opsional)')
                            ->collapsed()
                            ->schema([
                                Grid::make(2)
                                    ->schema([
                                        TextInput::make('nopol')
                                            ->label('No. Polisi Kendaraan')
                                            ->placeholder('B 1234 ABC'),

                                        TextInput::make('odometer')
                                            ->label('Odometer / KM'),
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
                                            ->preload()
                                            ->nullable()
                                            ->placeholder('Pilih Mesin / Unit (Opsional)'),

                                        TextInput::make('jenis')
                                            ->label('Jenis Pengeluaran')
                                            ->datalist([
                                                'Maintenance & Servis Mesin',
                                                'Sparepart & Pisau / Karet',
                                                'Chemical & Pembersih Plat',
                                                'Bahan Habis Pakai (Consumables)',
                                                'BBM & Transportasi',
                                                'Listrik & Air Pabrik',
                                                'Komisi Sales',
                                                'ATK & Operasional Kantor',
                                            ])
                                            ->placeholder('Pilih / Ketik Jenis Biaya'),

                                        TextInput::make('kode')
                                            ->label('Kode Referensi'),
                                    ]),
                            ]),

                        Grid::make(2)
                            ->schema([
                                Select::make('status')
                                    ->options([
                                        'ACTIVE'   => 'ACTIVE',
                                        'INACTIVE' => 'INACTIVE',
                                    ])
                                    ->default('ACTIVE'),
                            ]),

                        Textarea::make('keterangan')
                            ->label('Keterangan / Keperluan')
                            ->rows(3)
                            ->placeholder('Contoh: Beli bensin operasional pengiriman, ATK kantor, dll...'),

                        FileUpload::make('bukti_struk')
                            ->label('Foto Struk / Nota / Kwitansi')
                            ->disk('public')
                            ->directory('operasional-bukti')
                            ->visibility('public')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(5120)
                            ->imagePreviewHeight('180')
                            ->openable()
                            ->downloadable()
                            ->helperText('Opsional — unggah foto struk/nota/kwitansi belanja (JPG, PNG, WEBP, atau PDF, maks. 5 MB).'),
                    ])
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('kode_transaksi')
                    ->label('Kode')
                    ->searchable()
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('tanggal_transaksi')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('jenis')
                    ->label('Kategori')
                    ->badge()
                    ->color(fn (?string $state): string => str_contains((string) $state, 'KOMISI') ? 'warning' : 'gray')
                    ->searchable(),

                Tables\Columns\TextColumn::make('mesin')
                    ->label('Unit Mesin')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'Printing Flexo'   => 'info',
                        'Diecut Flexo'     => 'warning',
                        'CTP / Plat Flexo' => 'success',
                        default            => 'gray',
                    })
                    ->placeholder('-')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('kode')
                    ->label('Ref. Order ID')
                    ->badge()
                    ->color('info')
                    ->searchable(),

                Tables\Columns\TextColumn::make('supplier.nama_supplier')
                    ->label('Vendor Jasa')
                    ->placeholder('-')
                    ->limit(26)
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('keterangan')
                    ->label('Uraian / Keterangan')
                    ->limit(45)
                    ->tooltip(fn ($record) => $record->keterangan)
                    ->searchable(),

                Tables\Columns\TextColumn::make('accountKas.nama_akun')
                    ->label('Akun Pembayar')
                    ->searchable(),

                Tables\Columns\TextColumn::make('accountBeban.nama_akun')
                    ->label('Akun Beban')
                    ->searchable(),

                Tables\Columns\TextColumn::make('nominal')
                    ->label('Nominal')
                    ->formatStateUsing(function ($state) {
                        $val = (float) $state;
                        return 'Rp ' . (fmod(round($val, 2), 1.0) != 0.0 ? number_format($val, 2, ',', '.') : number_format($val, 0, ',', '.'));
                    })
                    ->alignRight()
                    ->weight('bold')
                    ->sortable()
                    ->summarize(
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('Total Pengeluaran')
                            ->money('IDR')
                    ),

                Tables\Columns\TextColumn::make('bukti_struk')
                    ->label('Struk / Nota')
                    ->formatStateUsing(fn (?string $state): string => filled($state) ? 'Lihat Struk' : '-')
                    ->placeholder('-')
                    ->badge()
                    ->color(fn (?string $state): string => filled($state) ? 'success' : 'gray')
                    ->icon(fn (?string $state): ?string => filled($state) ? 'heroicon-o-photo' : null)
                    ->url(fn (OperasionalPay $record): ?string => filled($record->bukti_struk) ? Storage::disk('public')->url($record->bukti_struk) : null)
                    ->openUrlInNewTab()
                    ->alignCenter(),

                Tables\Columns\BadgeColumn::make('status')
                    ->colors([
                        'success' => 'ACTIVE',
                        'danger'  => 'INACTIVE',
                    ]),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('supplier_id')
                    ->label('Vendor Jasa')
                    ->options(fn () => AppCache::financeVendorOptions())
                    ->searchable(),

                Tables\Filters\SelectFilter::make('mesin')
                    ->label('Filter Mesin / Unit')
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
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'ACTIVE'   => 'ACTIVE',
                        'INACTIVE' => 'INACTIVE',
                    ]),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    FinanceBulkActions::amountSummary('nominal', 'Hitung Total Operasional Terpilih', 'Total Nominal'),
                    FinanceBulkActions::csvExport(
                        'operasional-keluar',
                        ['Kode', 'Tanggal', 'Jenis', 'Gudang', 'COA Beban', 'COA Kas/Bank', 'Nominal', 'Keterangan'],
                        fn (OperasionalPay $r): array => [
                            $r->kode_transaksi,
                            $r->tanggal_transaksi?->format('Y-m-d') ?? '',
                            (string) ($r->jenis ?? ''),
                            (string) ($r->gudang ?? ''),
                            $r->accountBeban ? trim($r->accountBeban->kode_akun) . ' - ' . $r->accountBeban->nama_akun : '',
                            $r->accountKasBank ? trim($r->accountKasBank->kode_akun) . ' - ' . $r->accountKasBank->nama_akun : '',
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
                Tables\Actions\ActionGroup::make([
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
                        ->url(fn (OperasionalPay $record) => (str_starts_with((string) $record->kode_transaksi, 'COM-') || str_contains((string) $record->jenis, 'KOMISI'))
                            ? route('finance.commission.preview', $record->kode ?: $record->kode_transaksi)
                            : route('finance.voucher.operasional.preview', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn (OperasionalPay $record) => (str_starts_with((string) $record->kode_transaksi, 'COM-') || str_contains((string) $record->jenis, 'KOMISI'))
                            ? route('finance.commission.download', $record->kode ?: $record->kode_transaksi)
                            : route('finance.voucher.operasional.download', $record)),
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make()
                        ->using(fn ($record) => app(TreasuryService::class)->deleteOperasional($record)),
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
        return parent::getEloquentQuery()->with(['accountKas', 'accountBeban', 'supplier', 'karyawan']);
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
            'edit'   => Pages\EditOperasionalPay::route('/{record}/edit'),
        ];
    }
}
