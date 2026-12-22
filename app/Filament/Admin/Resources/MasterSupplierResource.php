<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\MasterSupplierResource\Pages;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Support\AppCache;
use Filament\Forms;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MasterSupplierResource extends Resource
{
    protected static ?string $model = MasterSupplier::class;

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $modelLabel = 'Supplier / Vendor';

    protected static ?string $pluralModelLabel = 'Master Supplier & Vendor';

    public static function getNavigationGroup(): ?string
    {
        $user = auth()->user();
        if (
            $user
            && $user->hasRole('finance')
            && ! $user->hasAnyRole(['super_admin', 'purchasing', 'ppic', 'direktur'])
        ) {
            return 'Finance';
        }

        return 'Purchase';
    }

    public static function getNavigationLabel(): string
    {
        return 'Master Supplier & Vendor';
    }

    protected static function defaultKategoriForCurrentUser(): string
    {
        $user = auth()->user();
        if (
            $user
            && $user->hasRole('finance')
            && ! $user->hasAnyRole(['super_admin', 'purchasing'])
        ) {
            return MasterSupplier::KATEGORI_JASA;
        }

        return MasterSupplier::KATEGORI_MATERIAL;
    }

    /**
     * Daftar COA Beban / Pengeluaran aktif untuk pilihan default COA vendor.
     *
     * @return array<int, string>
     */
    public static function coaBebanOptions(): array
    {
        return MasterCOA::query()
            ->where('status', 'aktif')
            ->where(function (Builder $q) {
                $q->where('posting', 'Yes')
                    ->orWhereNull('posting')
                    ->orWhere('posting', '');
            })
            ->orderByRaw("CASE WHEN kode_akun LIKE '5%' OR kode_akun LIKE '6%' THEN 0 ELSE 1 END")
            ->orderBy('kode_akun')
            ->get(['id', 'kode_akun', 'nama_akun'])
            ->mapWithKeys(fn (MasterCOA $coa): array => [
                $coa->id => trim((string) $coa->kode_akun) . ' - ' . $coa->nama_akun,
            ])
            ->all();
    }

    /**
     * Flat createOptionForm untuk tambah vendor cepat (+) langsung dari form Finance/Subcount/PO.
     * (Flat array tanpa Grid/Get agar 100% stabil di Filament v3 modal.)
     *
     * @return array<int, \Filament\Forms\Components\Component>
     */
    public static function quickCreateOptionForm(string $defaultKategori = MasterSupplier::KATEGORI_JASA): array
    {
        return [
            TextInput::make('nama_supplier')
                ->label('Nama Supplier / Vendor')
                ->placeholder('Contoh: CV Karya Teknik Servis Mesin / JNE Cargo')
                ->required()
                ->maxLength(120),

            Select::make('kategori_vendor')
                ->label('Kategori Vendor')
                ->options(MasterSupplier::KATEGORI_OPTIONS)
                ->default($defaultKategori)
                ->required(),

            TextInput::make('jenis_supplier')
                ->label('Spesialisasi / Bidang')
                ->placeholder('Contoh: Servis Mesin, Ekspedisi, Listrik/Internet, Konsultan')
                ->maxLength(120),

            TextInput::make('nama_bank')
                ->label('Nama Bank (Opsional)')
                ->placeholder('BCA / BRI / Mandiri / BNI')
                ->maxLength(80),

            TextInput::make('atas_nama_rekening')
                ->label('Atas Nama Rekening (Opsional)')
                ->maxLength(120),

            TextInput::make('no_rekening')
                ->label('Nomor Rekening (Opsional)')
                ->maxLength(60),

            Select::make('default_coa_beban_id')
                ->label('Default COA Beban (Opsional)')
                ->options(fn () => static::coaBebanOptions())
                ->searchable()
                ->placeholder('Pilih akun beban default jika sering dipakai...'),
        ];
    }

    public static function quickCreateOptionUsing(array $data, string $defaultKategori = MasterSupplier::KATEGORI_JASA): int
    {
        $kategori = (string) ($data['kategori_vendor'] ?? $defaultKategori);
        $isService = in_array($kategori, [MasterSupplier::KATEGORI_JASA, MasterSupplier::KATEGORI_SUBCOUNT], true);

        $supplier = MasterSupplier::create([
            'kode_supplier'        => MasterSupplier::generateNextCode($kategori),
            'nama_supplier'        => trim((string) $data['nama_supplier']),
            'kategori_vendor'      => $kategori,
            'jenis_supplier'       => filled($data['jenis_supplier'] ?? null) ? trim((string) $data['jenis_supplier']) : null,
            'nama_bank'            => filled($data['nama_bank'] ?? null) ? trim((string) $data['nama_bank']) : null,
            'atas_nama_rekening'   => filled($data['atas_nama_rekening'] ?? null) ? trim((string) $data['atas_nama_rekening']) : null,
            'no_rekening'          => filled($data['no_rekening'] ?? null) ? trim((string) $data['no_rekening']) : null,
            'default_coa_beban_id' => ! empty($data['default_coa_beban_id']) ? (int) $data['default_coa_beban_id'] : null,
            'default_pph23_rate'   => $isService ? 2.0 : 0.0,
            'termin_hari'          => 30,
            'is_active'            => true,
        ]);

        AppCache::forgetMasterSuppliers();

        return $supplier->id;
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Identitas & Klasifikasi')
                    ->description('Gunakan satu master untuk Supplier Material (Purchasing), Vendor Subcount (PPIC), dan Vendor Barang & Jasa (Finance).')
                    ->columns(2)
                    ->schema([
                        Select::make('kategori_vendor')
                            ->label('Kategori Vendor')
                            ->options(MasterSupplier::KATEGORI_OPTIONS)
                            ->default(fn () => static::defaultKategoriForCurrentUser())
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (?string $state, string $operation, Get $get, Set $set): void {
                                if ($operation !== 'create' || ! $state) {
                                    return;
                                }

                                $currentCode = (string) ($get('kode_supplier') ?? '');
                                if (
                                    $currentCode === ''
                                    || str_starts_with($currentCode, 'SUP-MAT-')
                                    || str_starts_with($currentCode, 'VND-JSA-')
                                    || str_starts_with($currentCode, 'SUP-SUB-')
                                    || str_starts_with($currentCode, 'VND-HYB-')
                                ) {
                                    $set('kode_supplier', MasterSupplier::generateNextCode($state));
                                }

                                $isService = in_array($state, [
                                    MasterSupplier::KATEGORI_JASA,
                                    MasterSupplier::KATEGORI_SUBCOUNT,
                                ], true);
                                $set('default_pph23_rate', $isService ? 2 : 0);
                            }),

                        TextInput::make('kode_supplier')
                            ->label('Kode Supplier / Vendor')
                            ->default(fn () => MasterSupplier::generateNextCode(static::defaultKategoriForCurrentUser()))
                            ->unique(ignoreRecord: true)
                            ->required()
                            ->maxLength(50),

                        TextInput::make('nama_supplier')
                            ->label('Nama Supplier / Vendor')
                            ->placeholder('Nama perusahaan atau nama penyedia jasa')
                            ->required()
                            ->maxLength(150),

                        TextInput::make('jenis_supplier')
                            ->label('Spesialisasi / Bidang')
                            ->placeholder('Contoh: Kertas & Karton / Servis Mesin / Ekspedisi')
                            ->datalist([
                                'Kertas & Karton',
                                'Material Plate & Prepress',
                                'Tinta, Varnish & Coating',
                                'Foil Stamping, Laminasi & Lem',
                                'Consumables & Sparepart Cetak',
                                'Subcount / Jasa Makloon',
                                'Servis & Maintenance Mesin',
                                'Ekspedisi & Logistik',
                                'Utilitas (Listrik / Internet / Air)',
                                'Jasa Konsultan / Audit / IT',
                                'Sewa & Fasilitas Pabrik',
                                'ATK & Operasional Umum',
                            ])
                            ->maxLength(120),

                        Textarea::make('alamat')
                            ->label('Alamat')
                            ->rows(2)
                            ->columnSpanFull(),

                        Textarea::make('keterangan')
                            ->label('Catatan / Keterangan')
                            ->rows(2)
                            ->placeholder('Catatan kerjasama, jam operasional, atau syarat khusus (opsional)')
                            ->columnSpanFull(),

                        Toggle::make('is_active')
                            ->label('Status Aktif')
                            ->default(true)
                            ->helperText('Nonaktifkan jika vendor sudah tidak dipakai agar histori transaksi lama tetap terjaga.'),
                    ]),

                Section::make('Kontak & Rekening Pembayaran')
                    ->description('Data rekening otomatis terisi saat Finance mencatat Bank Keluar atau pembayaran tagihan vendor.')
                    ->columns(3)
                    ->schema([
                        TextInput::make('pic_nama')
                            ->label('Nama PIC / Kontak')
                            ->placeholder('Nama kontak utama')
                            ->maxLength(100),

                        TextInput::make('no_telp')
                            ->label('No. Telepon / WhatsApp')
                            ->placeholder('08xx / 0341-xxxx')
                            ->maxLength(40),

                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->placeholder('billing@vendor.co.id')
                            ->maxLength(120),

                        TextInput::make('nama_bank')
                            ->label('Nama Bank')
                            ->datalist(['BCA', 'BRI', 'Mandiri', 'BNI', 'BSI', 'CIMB Niaga', 'Bank Jatim', 'Danamon'])
                            ->placeholder('BCA / BRI / Mandiri')
                            ->maxLength(80),

                        TextInput::make('atas_nama_rekening')
                            ->label('Atas Nama Rekening (A/N)')
                            ->placeholder('Nama pemilik rekening tujuan')
                            ->maxLength(120),

                        TextInput::make('no_rekening')
                            ->label('Nomor Rekening')
                            ->placeholder('Nomor rekening tujuan transfer')
                            ->maxLength(60),
                    ]),

                Section::make('Pengaturan Pajak & Default Finance')
                    ->description('Opsional — mempercepat pencatatan Bank Keluar, Operasional, dan Tagihan Vendor Barang & Jasa (PPh 23 / TOP).')
                    ->collapsed()
                    ->columns(2)
                    ->schema([
                        TextInput::make('npwp')
                            ->label('NPWP')
                            ->placeholder('00.000.000.0-000.000')
                            ->maxLength(40),

                        Toggle::make('is_pkp')
                            ->label('Status PKP (PPN 11%)')
                            ->default(false)
                            ->inline(false)
                            ->helperText('Aktifkan jika vendor menerbitkan faktur pajak PPN 11%.'),

                        TextInput::make('default_pph23_rate')
                            ->label('Default Tarif PPh 23')
                            ->numeric()
                            ->suffix('%')
                            ->default(0)
                            ->minValue(0)
                            ->maxValue(100)
                            ->helperText('Umumnya 2% untuk jasa/makloon ber-NPWP, 0% untuk pembelian barang murni.'),

                        TextInput::make('termin_hari')
                            ->label('Termin Pembayaran (TOP)')
                            ->numeric()
                            ->suffix('hari')
                            ->default(30)
                            ->minValue(0)
                            ->maxValue(365),

                        Select::make('default_coa_beban_id')
                            ->label('Default Akun COA Beban / Pengeluaran')
                            ->options(fn () => static::coaBebanOptions())
                            ->searchable()
                            ->placeholder('Pilih akun beban default (opsional)...')
                            ->helperText('Akan otomatis diusulkan saat vendor ini dipilih di Bank Keluar, Kas Keluar, Operasional, atau Tagihan Jasa.')
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('kode_supplier')
                    ->label('Kode')
                    ->badge()
                    ->color('gray')
                    ->copyable()
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('nama_supplier')
                    ->label('Nama Supplier / Vendor')
                    ->weight('medium')
                    ->searchable()
                    ->sortable()
                    ->description(function (MasterSupplier $record): ?string {
                        $parts = array_filter([
                            $record->jenis_supplier,
                            $record->pic_nama ? 'PIC: ' . $record->pic_nama : null,
                        ]);

                        return ! empty($parts) ? implode(' · ', $parts) : null;
                    }),

                Tables\Columns\TextColumn::make('kategori_vendor')
                    ->label('Kategori')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => MasterSupplier::KATEGORI_SHORT_LABELS[$state ?? 'MATERIAL'] ?? ($state ?: 'Material'))
                    ->color(fn (?string $state): string => match ($state) {
                        MasterSupplier::KATEGORI_JASA     => 'warning',
                        MasterSupplier::KATEGORI_SUBCOUNT => 'info',
                        MasterSupplier::KATEGORI_HYBRID   => 'success',
                        default                           => 'primary',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('bank_summary')
                    ->label('Rekening Bank')
                    ->getStateUsing(fn (MasterSupplier $record): string => $record->bank_summary ?: '-')
                    ->limit(36)
                    ->tooltip(fn (MasterSupplier $record): ?string => $record->bank_summary)
                    ->toggleable(),

                Tables\Columns\TextColumn::make('defaultCoaBeban.nama_akun')
                    ->label('Default COA Beban')
                    ->formatStateUsing(fn (MasterSupplier $record): string => $record->defaultCoaBeban
                        ? trim((string) $record->defaultCoaBeban->kode_akun) . ' - ' . $record->defaultCoaBeban->nama_akun
                        : '-')
                    ->limit(30)
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('no_telp')
                    ->label('Kontak')
                    ->placeholder('-')
                    ->searchable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Aktif' : 'Nonaktif')
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('kategori_vendor')
                    ->label('Kategori Vendor')
                    ->options(MasterSupplier::KATEGORI_OPTIONS),

                Tables\Filters\TernaryFilter::make('is_active')
                    ->label('Status Aktif')
                    ->trueLabel('Aktif saja')
                    ->falseLabel('Nonaktif saja'),

                Tables\Filters\TernaryFilter::make('is_pkp')
                    ->label('Status PKP')
                    ->trueLabel('PKP (PPN)')
                    ->falseLabel('Non-PKP'),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make(),

                    Tables\Actions\Action::make('toggle_active')
                        ->label(fn (MasterSupplier $record): string => $record->is_active ? 'Nonaktifkan' : 'Aktifkan')
                        ->icon(fn (MasterSupplier $record): string => $record->is_active ? 'heroicon-o-pause-circle' : 'heroicon-o-check-circle')
                        ->color(fn (MasterSupplier $record): string => $record->is_active ? 'warning' : 'success')
                        ->requiresConfirmation()
                        ->action(function (MasterSupplier $record): void {
                            $record->update(['is_active' => ! $record->is_active]);
                            AppCache::forgetMasterSuppliers();

                            Notification::make()
                                ->title($record->is_active ? 'Vendor diaktifkan kembali' : 'Vendor dinonaktifkan')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\DeleteAction::make()
                        ->hidden(fn (MasterSupplier $record): bool => ! $record->canDelete()),
                ])
                    ->label('Aksi')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('sm')
                    ->color('primary')
                    ->button(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('nonaktifkan_terpilih')
                        ->label('Nonaktifkan Terpilih')
                        ->icon('heroicon-o-pause-circle')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (\Illuminate\Database\Eloquent\Collection $records): void {
                            $records->each->update(['is_active' => false]);
                            AppCache::forgetMasterSuppliers();

                            Notification::make()
                                ->title($records->count() . ' vendor dinonaktifkan')
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['defaultCoaBeban']);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListMasterSuppliers::route('/'),
            'create' => Pages\CreateMasterSupplier::route('/create'),
            'edit'   => Pages\EditMasterSupplier::route('/{record}/edit'),
        ];
    }
}
