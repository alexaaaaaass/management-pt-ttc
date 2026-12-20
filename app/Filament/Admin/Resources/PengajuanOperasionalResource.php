<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages;
use App\Models\Karyawan;
use App\Models\MasterDepartemen;
use App\Models\OperasionalPay;
use App\Models\User;
use App\Services\Finance\TreasuryService;
use App\Services\HR\EmployeeSelfService;
use App\Support\MoneyHelper;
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
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;

class PengajuanOperasionalResource extends Resource
{
    protected static ?string $model = OperasionalPay::class;

    protected static ?string $slug = 'pengajuan-operasional';

    protected static ?string $navigationGroup = 'Portal Karyawan';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $navigationLabel = 'Pengajuan Operasional';

    protected static ?string $modelLabel = 'Pengajuan Operasional';

    protected static ?string $pluralModelLabel = 'Pengajuan Operasional';

    public static function canAccessAllRequests(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $user->hasAnyRole(['super_admin', 'finance', 'direktur']);
    }

    public static function canViewAny(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        return $user->can('view_any_pengajuan::operasional')
            || $user->can('page_PortalKaryawanPage')
            || static::canAccessAllRequests($user);
    }

    public static function canCreate(): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }

        if ($user->hasRole('direktur') && ! $user->hasAnyRole(['super_admin', 'finance'])) {
            return false;
        }

        return $user->can('create_pengajuan::operasional')
            || $user->can('page_PortalKaryawanPage')
            || $user->hasAnyRole(['super_admin', 'finance']);
    }

    public static function canView(Model $record): bool
    {
        $user = auth()->user();
        if (! $user || ! $record instanceof OperasionalPay) {
            return false;
        }

        if (static::canAccessAllRequests($user)) {
            return true;
        }

        return static::userOwnsOrSameDepartment($user, $record);
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();
        if (! $user || ! $record instanceof OperasionalPay) {
            return false;
        }

        if (! $record->isPendingApproval()) {
            return false;
        }

        if ($user->hasRole('super_admin')) {
            return true;
        }

        return static::userOwnsOrSameDepartment($user, $record);
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    protected static function userOwnsOrSameDepartment(User $user, OperasionalPay $record): bool
    {
        if ((int) ($record->requested_by ?? 0) === (int) $user->id) {
            return true;
        }

        $karyawan = app(EmployeeSelfService::class)->getKaryawanForUser($user);
        if (! $karyawan) {
            return false;
        }

        if ($karyawan->id && (int) ($record->karyawan_id ?? 0) === (int) $karyawan->id) {
            return true;
        }

        return $karyawan->departemen_id
            && (int) ($record->departemen_id ?? 0) === (int) $karyawan->departemen_id;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['departemen', 'karyawan', 'items', 'approver', 'rejector', 'accountKas', 'accountBeban'])
            ->withCount('items')
            ->where(function (Builder $q) {
                $q->whereNull('jenis')->orWhere('jenis', 'not like', '%KOMISI%');
            })
            ->where(function (Builder $q) {
                $q->whereNull('kode_transaksi')->orWhere('kode_transaksi', 'not like', 'COM-%');
            });

        $user = auth()->user();
        if ($user && ! static::canAccessAllRequests($user)) {
            $karyawan = app(EmployeeSelfService::class)->getKaryawanForUser($user);
            $query->where(function (Builder $q) use ($user, $karyawan) {
                $q->where('requested_by', $user->id);
                if ($karyawan?->id) {
                    $q->orWhere('karyawan_id', $karyawan->id);
                }
                if ($karyawan?->departemen_id) {
                    $q->orWhere('departemen_id', $karyawan->departemen_id);
                }
            });
        }

        return $query;
    }

    public static function computeItemsTotal(mixed $items): float
    {
        if (! is_array($items)) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($items as $row) {
            $qty = max(0.0, (float) (MoneyHelper::clean($row['qty'] ?? 0) ?? 0));
            $harga = max(0.0, (float) (MoneyHelper::clean($row['harga_satuan'] ?? 0) ?? 0));
            $total += round($qty * $harga, 2);
        }

        return round($total, 2);
    }

    public static function form(Form $form): Form
    {
        $linkedKaryawan = fn (): ?Karyawan => app(EmployeeSelfService::class)->getKaryawanForUser(auth()->user());

        return $form
            ->schema([
                Section::make('Informasi Pengajuan')
                    ->description('Ajukan kebutuhan operasional divisi. Akun COA akan ditentukan oleh tim Finance saat proses ACC.')
                    ->schema([
                        Grid::make(3)
                            ->schema([
                                Select::make('departemen_id')
                                    ->label('Departemen / Divisi')
                                    ->options(fn () => MasterDepartemen::query()
                                        ->where('status', 1)
                                        ->orderBy('nama_departemen')
                                        ->pluck('nama_departemen', 'id')
                                        ->all())
                                    ->default(fn () => $linkedKaryawan()?->departemen_id)
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                Select::make('karyawan_id')
                                    ->label('Pemohon / PIC')
                                    ->relationship('karyawan', 'nama')
                                    ->default(fn () => $linkedKaryawan()?->id)
                                    ->searchable()
                                    ->preload()
                                    ->required(),

                                DatePicker::make('tanggal_transaksi')
                                    ->label('Tanggal Dibutuhkan')
                                    ->default(now())
                                    ->required(),
                            ]),

                        Grid::make(3)
                            ->schema([
                                Select::make('jenis')
                                    ->label('Kategori Kebutuhan')
                                    ->options(OperasionalPay::kategoriOptions(includeKomisi: false))
                                    ->searchable()
                                    ->live()
                                    ->required()
                                    ->placeholder('Pilih kategori kebutuhan...'),

                                TextInput::make('penerima_nama')
                                    ->label('Toko / Tempat Pembelian')
                                    ->maxLength(150)
                                    ->placeholder('Opsional — mis. Toko Listrik Jaya, Tokopedia'),

                                TextInput::make('gudang')
                                    ->label('Lokasi / Gudang')
                                    ->default('TTC')
                                    ->datalist(['TTC', 'UGRMS'])
                                    ->maxLength(100),
                            ]),

                        Select::make('mesin')
                            ->label('Alokasi Unit / Mesin (Opsional)')
                            ->options([
                                'Printing Flexo'       => 'Printing Flexo (Mesin Cetak)',
                                'Diecut Flexo'         => 'Diecut Flexo (Mesin Pond / Potong)',
                                'CTP / Plat Flexo'     => 'CTP / Plat Flexo (Unit Pembuatan Plat)',
                                'Kendaraan / Armada'   => 'Kendaraan / Armada Operasional',
                                'Umum / Gedung Kantor' => 'Umum / Fasilitas Pabrik & Kantor',
                            ])
                            ->searchable()
                            ->nullable()
                            ->visible(fn (Get $get): bool => $get('jenis') === 'Perawatan Mesin & Fasilitas Pabrik'),

                        Grid::make(2)
                            ->visible(fn (Get $get): bool => $get('jenis') === 'BBM, Tol, Parkir & Transportasi')
                            ->schema([
                                TextInput::make('nopol')
                                    ->label('No. Polisi Kendaraan (Opsional)')
                                    ->placeholder('Contoh: L 1234 AB'),

                                TextInput::make('odometer')
                                    ->label('Odometer / KM (Opsional)')
                                    ->placeholder('Contoh: 45200'),
                            ]),
                    ]),

                Section::make('Daftar Barang / Kebutuhan')
                    ->description('Tambahkan satu atau beberapa barang beserta jumlah dan estimasi harga satuan.')
                    ->schema([
                        Repeater::make('items')
                            ->relationship('items')
                            ->hiddenLabel()
                            ->defaultItems(1)
                            ->minItems(1)
                            ->addActionLabel('+ Tambah Barang / Item')
                            ->reorderable(false)
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set): void {
                                $set('nominal', static::computeItemsTotal($state));
                            })
                            ->schema([
                                Grid::make(12)
                                    ->schema([
                                        TextInput::make('nama_item')
                                            ->label('Nama Barang / Kebutuhan')
                                            ->placeholder('Contoh: Lampu LED Philips 18W')
                                            ->required()
                                            ->maxLength(200)
                                            ->columnSpan([
                                                'default' => 12,
                                                'md'      => 4,
                                            ]),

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
                                                $set('../../nominal', static::computeItemsTotal($get('../../items')));
                                            })
                                            ->columnSpan([
                                                'default' => 6,
                                                'md'      => 2,
                                            ]),

                                        TextInput::make('satuan')
                                            ->label('Satuan')
                                            ->default('pcs')
                                            ->datalist(array_keys(OperasionalPay::SATUAN_OPTIONS))
                                            ->required()
                                            ->maxLength(30)
                                            ->columnSpan([
                                                'default' => 6,
                                                'md'      => 2,
                                            ]),

                                        TextInput::make('harga_satuan')
                                            ->label('Estimasi Harga')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->placeholder('0')
                                            ->required()
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, Get $get, Set $set): void {
                                                $qty = max(0.0, (float) (MoneyHelper::clean($get('qty')) ?? 0));
                                                $harga = max(0.0, (float) (MoneyHelper::clean($state) ?? 0));
                                                $set('subtotal', MoneyHelper::format(round($qty * $harga, 2), 2));
                                                $set('../../nominal', static::computeItemsTotal($get('../../items')));
                                            })
                                            ->columnSpan([
                                                'default' => 6,
                                                'md'      => 2,
                                            ]),

                                        TextInput::make('subtotal')
                                            ->label('Subtotal')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->disabled()
                                            ->dehydrated(true)
                                            ->columnSpan([
                                                'default' => 6,
                                                'md'      => 2,
                                            ]),

                                        TextInput::make('catatan')
                                            ->label('Catatan Item (Opsional)')
                                            ->placeholder('Spesifikasi, ukuran, atau lokasi pemasangan...')
                                            ->maxLength(255)
                                            ->columnSpan(12),
                                    ]),
                            ]),

                        Hidden::make('nominal')
                            ->default(0)
                            ->dehydrated(true),

                        Placeholder::make('ringkasan_total')
                            ->hiddenLabel()
                            ->content(function (Get $get): HtmlString {
                                $items = $get('items') ?? [];
                                $count = is_array($items) ? count($items) : 0;
                                $total = static::computeItemsTotal($items);

                                return new HtmlString(
                                    view('filament.admin.partials.operasional-total-bar', [
                                        'count' => $count,
                                        'total' => $total,
                                    ])->render()
                                );
                            }),
                    ]),

                Section::make('Keperluan & Lampiran')
                    ->schema([
                        Textarea::make('keterangan')
                            ->label('Keperluan / Alasan Pengajuan')
                            ->rows(2)
                            ->required()
                            ->placeholder('Contoh: Penggantian lampu ruang cetak yang mati agar penerangan produksi optimal.'),

                        FileUpload::make('bukti_struk')
                            ->label('Lampiran Foto / Estimasi / Nota (Opsional)')
                            ->disk('public')
                            ->directory('operasional-bukti')
                            ->visibility('public')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                            ->maxSize(5120)
                            ->imagePreviewHeight('160')
                            ->openable()
                            ->downloadable()
                            ->helperText('Unggah foto barang, penawaran harga, atau nota bila sudah ada (JPG, PNG, WEBP, PDF maks. 5 MB).'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('kode_transaksi')
                    ->label('No. Pengajuan')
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

                Tables\Columns\TextColumn::make('items_summary')
                    ->label('Rincian Item')
                    ->limit(44)
                    ->tooltip(fn (OperasionalPay $record): string => $record->items_summary)
                    ->description(fn (OperasionalPay $record): ?string => $record->items_count > 0
                        ? $record->items_count . ' item' . (filled($record->penerima_nama) ? ' · ' . $record->penerima_nama : '')
                        : ($record->keterangan ? \Illuminate\Support\Str::limit($record->keterangan, 42) : null)),

                Tables\Columns\TextColumn::make('nominal')
                    ->label('Estimasi Total')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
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
                        ? 'Alasan ditolak: ' . ($record->rejected_reason ?: '-')
                        : ($record->isApproved() && $record->approved_at
                            ? 'Disetujui ' . $record->approved_at->format('d/m/Y H:i')
                            : null)),

                Tables\Columns\TextColumn::make('karyawan.nama')
                    ->label('Pemohon')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('approval_status')
                    ->label('Status ACC')
                    ->options(OperasionalPay::APPROVAL_STATUS_LABELS),

                Tables\Filters\SelectFilter::make('departemen_id')
                    ->label('Divisi')
                    ->options(fn () => MasterDepartemen::query()
                        ->orderBy('nama_departemen')
                        ->pluck('nama_departemen', 'id')
                        ->all())
                    ->searchable()
                    ->visible(fn (): bool => static::canAccessAllRequests(auth()->user())),

                Tables\Filters\SelectFilter::make('jenis')
                    ->label('Kategori')
                    ->options(OperasionalPay::kategoriOptions(includeKomisi: false)),
            ])
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('Detail')
                    ->icon(null)
                    ->color('gray')
                    ->size('xs')
                    ->outlined()
                    ->button(),

                Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make()
                        ->label('Edit Pengajuan')
                        ->visible(fn (OperasionalPay $record): bool => static::canEdit($record)),
                    Tables\Actions\DeleteAction::make()
                        ->label('Batalkan Pengajuan')
                        ->modalHeading('Batalkan Pengajuan Operasional')
                        ->modalDescription('Pengajuan yang masih menunggu ACC akan dihapus permanen.')
                        ->visible(fn (OperasionalPay $record): bool => static::canDelete($record))
                        ->using(fn (OperasionalPay $record) => app(TreasuryService::class)->deleteOperasional($record)),
                ])
                    ->tooltip('Aksi lainnya')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->size('xs')
                    ->color('gray')
                    ->dropdownPlacement('bottom-end'),
            ])
            ->emptyStateHeading('Belum ada pengajuan operasional')
            ->emptyStateDescription('Klik tombol "+ Ajukan Operasional" untuk membuat pengajuan pembelian operasional divisi.');
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Ringkasan Pengajuan')
                    ->schema([
                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('kode_transaksi')
                                    ->label('No. Pengajuan')
                                    ->weight('medium'),

                                Infolists\Components\TextEntry::make('approval_status')
                                    ->label('Status ACC')
                                    ->badge()
                                    ->formatStateUsing(fn (?string $state): string => OperasionalPay::APPROVAL_STATUS_LABELS[$state ?? OperasionalPay::APPROVAL_APPROVED] ?? '-')
                                    ->color(fn (?string $state): string => match ($state) {
                                        OperasionalPay::APPROVAL_PENDING  => 'warning',
                                        OperasionalPay::APPROVAL_REJECTED => 'danger',
                                        default                           => 'success',
                                    }),

                                Infolists\Components\TextEntry::make('tanggal_transaksi')
                                    ->label('Tanggal')
                                    ->date('d M Y'),

                                Infolists\Components\TextEntry::make('nominal')
                                    ->label('Total Nominal')
                                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                                    ->weight('semibold'),
                            ]),

                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('departemen.nama_departemen')
                                    ->label('Departemen / Divisi')
                                    ->placeholder('Umum'),

                                Infolists\Components\TextEntry::make('karyawan.nama')
                                    ->label('Pemohon / PIC')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('jenis')
                                    ->label('Kategori Kebutuhan')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('display_penerima')
                                    ->label('Toko / Penerima')
                                    ->formatStateUsing(fn (?string $state): string => ($state && $state !== '-') ? $state : '—'),
                            ]),

                        Infolists\Components\Grid::make(4)
                            ->schema([
                                Infolists\Components\TextEntry::make('keterangan')
                                    ->label('Keperluan / Alasan')
                                    ->placeholder('—')
                                    ->columnSpan(3),

                                Infolists\Components\TextEntry::make('bukti_struk')
                                    ->label('Lampiran / Struk')
                                    ->placeholder('Tidak ada lampiran')
                                    ->formatStateUsing(fn (?string $state): ?string => filled($state) ? 'Buka Lampiran' : null)
                                    ->badge(fn (OperasionalPay $record): bool => filled($record->bukti_struk))
                                    ->color(fn (OperasionalPay $record): string => filled($record->bukti_struk) ? 'success' : 'gray')
                                    ->icon(fn (OperasionalPay $record): ?string => filled($record->bukti_struk) ? 'heroicon-o-paper-clip' : null)
                                    ->url(fn (OperasionalPay $record): ?string => filled($record->bukti_struk) ? Storage::disk('public')->url($record->bukti_struk) : null)
                                    ->openUrlInNewTab(),
                            ]),
                    ]),

                Infolists\Components\Section::make('Daftar Barang / Kebutuhan')
                    ->visible(fn (OperasionalPay $record): bool => $record->items->isNotEmpty())
                    ->schema([
                        Infolists\Components\ViewEntry::make('items_table')
                            ->hiddenLabel()
                            ->view('filament.admin.partials.operasional-items-table')
                            ->columnSpanFull(),
                    ]),

                Infolists\Components\Section::make('Keputusan Finance')
                    ->visible(fn (OperasionalPay $record): bool => ! $record->isPendingApproval())
                    ->schema([
                        Infolists\Components\Grid::make(3)
                            ->visible(fn (OperasionalPay $record): bool => $record->isApproved())
                            ->schema([
                                Infolists\Components\TextEntry::make('approver.name')
                                    ->label('Disetujui Oleh')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('approved_at')
                                    ->label('Waktu ACC')
                                    ->dateTime('d M Y · H:i')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('accountKas.nama_akun')
                                    ->label('Sumber Dana (Kredit)')
                                    ->formatStateUsing(fn (OperasionalPay $record): string => $record->accountKas
                                        ? trim($record->accountKas->kode_akun) . ' - ' . $record->accountKas->nama_akun
                                        : '—'),

                                Infolists\Components\TextEntry::make('accountBeban.nama_akun')
                                    ->label('Akun Beban / Aset (Debit)')
                                    ->formatStateUsing(fn (OperasionalPay $record): string => $record->accountBeban
                                        ? trim($record->accountBeban->kode_akun) . ' - ' . $record->accountBeban->nama_akun
                                        : '—'),

                                Infolists\Components\TextEntry::make('approval_notes')
                                    ->label('Catatan Finance')
                                    ->placeholder('—')
                                    ->columnSpan(2),
                            ]),

                        Infolists\Components\Grid::make(3)
                            ->visible(fn (OperasionalPay $record): bool => $record->isRejected())
                            ->schema([
                                Infolists\Components\TextEntry::make('rejector.name')
                                    ->label('Ditolak Oleh')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('rejected_at')
                                    ->label('Waktu Penolakan')
                                    ->dateTime('d M Y · H:i')
                                    ->placeholder('—'),

                                Infolists\Components\TextEntry::make('rejected_reason')
                                    ->label('Alasan Penolakan')
                                    ->color('danger')
                                    ->columnSpanFull(),
                            ]),
                    ]),
            ]);
    }

    public static function renderItemsTableHtml(OperasionalPay $record): HtmlString
    {
        return new HtmlString(
            view('filament.admin.partials.operasional-items-table', ['record' => $record])->render()
        );
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListPengajuanOperasionals::route('/'),
            'create' => Pages\CreatePengajuanOperasional::route('/create'),
            'view'   => Pages\ViewPengajuanOperasional::route('/{record}'),
            'edit'   => Pages\EditPengajuanOperasional::route('/{record}/edit'),
        ];
    }
}
