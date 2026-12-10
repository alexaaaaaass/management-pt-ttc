<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\CoaLedgerResource;
use App\Filament\Admin\Resources\MasterCOAResource\Pages;
use App\Models\MasterCOA;
use App\Services\Finance\TreasuryService;
use App\Support\Filament\FinanceBulkActions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class MasterCOAResource extends Resource
{
    protected static ?string $model = MasterCOA::class;

    protected static ?string $navigationGroup = 'Finance';

    protected static ?string $navigationIcon = 'heroicon-o-scale';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'Master Account (COA)';

    protected static ?string $pluralModelLabel = 'Master Account (COA)';

    public static function getNavigationLabel(): string
    {
        return 'Master Akun (COA)';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->withoutGlobalScopes([
                SoftDeletingScope::class,
            ]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Select::make('karyawan_id')
                ->relationship('karyawan', 'nama')
                ->searchable()
                ->required(),

            Forms\Components\Select::make('coa_class_id')
                ->label('COA Class')
                ->relationship('coaClass', 'name')
                ->preload()
                ->required(),

            Forms\Components\TextInput::make('periode')
                ->placeholder('2026-04')
                ->required(),

            Forms\Components\TextInput::make('gudang')
                ->default('TTC'),

            Forms\Components\TextInput::make('kode_akun')
                ->label('Kode Akun')
                ->required()
                ->maxLength(255),

            Forms\Components\TextInput::make('nama_akun')
                ->label('Nama Akun')
                ->required()
                ->maxLength(255),

            Forms\Components\Section::make('Detail COA')
                ->description('Informasi akun sesuai format Excel COA.')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('parent_code')
                        ->label('Parent Code')
                        ->maxLength(255),

                    Forms\Components\TextInput::make('level')
                        ->label('Level')
                        ->numeric()
                        ->integer()
                        ->minValue(0),

                    Forms\Components\TextInput::make('account_type')
                        ->label('Account Type')
                        ->maxLength(255),

                    Forms\Components\TextInput::make('account_class')
                        ->label('Account Class')
                        ->datalist([
                            'Current - Bank',
                            'Current - Cash',
                            'Current - Receivable',
                            'Current - Inventory',
                            'Fixed Asset',
                            'Current Liability',
                            'Current - Related Party',
                            'Equity',
                            'Revenue - Sales',
                            'Other Income',
                            'Cost of Goods Sold',
                            'Operating Expense - Selling',
                            'Operating Expense - General Admin',
                            'Operating Expense - Payroll',
                            'Operating Expense - Utilities',
                            'Operating Expense - Bank Fee',
                        ])
                        ->placeholder('Pilih / ketik (misal: Current - Bank untuk Rekening Bank)')
                        ->helperText('Untuk rekening bank gunakan "Current - Bank", untuk kas tunai gunakan "Current - Cash".')
                        ->maxLength(255),

                    Forms\Components\TextInput::make('financial_statement')
                        ->label('Financial Statement')
                        ->datalist(['Balance Sheet', 'Income Statement'])
                        ->maxLength(255),

                    Forms\Components\TextInput::make('cash_flow_type')
                        ->label('Cash Flow Type')
                        ->datalist(['Operating', 'Investing', 'Financing', 'Cash & Bank'])
                        ->maxLength(255),

                    Forms\Components\Select::make('posting')
                        ->label('Posting (Tampil di Transaksi)')
                        ->options([
                            'Yes' => 'Yes — Akun Transaksi (Tampil di Kas / Bank / Jurnal)',
                            'No'  => 'No — Header / Grup (Tidak untuk Transaksi)',
                        ])
                        ->default('Yes')
                        ->required()
                        ->helperText('Pilih "Yes" agar akun COA ini muncul pada pilihan transaksi Kas, Bank, Operasional & Jurnal.'),

                    Forms\Components\Select::make('normal_balance')
                        ->label('Normal Balance')
                        ->options([
                            'Debit'  => 'Debit (Aset / HPP / Beban)',
                            'Credit' => 'Credit (Kewajiban / Modal / Pendapatan)',
                        ])
                        ->default('Debit'),
                ]),

            Forms\Components\Section::make('Saldo dan Pengaturan')
                ->columns(2)
                ->schema([
                    Forms\Components\TextInput::make('saldo_debit')
                        ->label('Saldo Awal Debit')
                        ->prefix('Rp')
                        ->currencyMask(2)
                        ->default(0),

                    Forms\Components\TextInput::make('saldo_kredit')
                        ->label('Saldo Awal Kredit')
                        ->prefix('Rp')
                        ->currencyMask(2)
                        ->default(0),

                    Forms\Components\TextInput::make('nominal_default')
                        ->label('Nominal Default')
                        ->prefix('Rp')
                        ->currencyMask(2)
                        ->default(0),

                    Forms\Components\Select::make('status')
                        ->options([
                            'aktif' => 'Aktif',
                            'nonaktif' => 'Nonaktif',
                        ])
                        ->default('aktif')
                        ->required(),

                    Forms\Components\Textarea::make('keterangan')
                        ->label('Keterangan')
                        ->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('kode_akun', 'asc')
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption('all')
            ->columns([
                Tables\Columns\TextColumn::make('kode_akun')
                    ->label('Kode')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('nama_akun')
                    ->label('Nama Akun')
                    ->searchable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('parent_code')
                    ->label('Parent Code')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('level')
                    ->label('Level')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('account_type')
                    ->label('Account Type')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('account_class')
                    ->label('Account Class')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('financial_statement')
                    ->label('Financial Statement')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('cash_flow_type')
                    ->label('Cash Flow Type')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('posting')
                    ->label('Posting')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('normal_balance')
                    ->label('Normal Balance')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('coaClass.name')
                    ->label('COA Class')
                    ->badge(),

                Tables\Columns\TextColumn::make('saldo_debit')
                    ->label('Saldo Awal')
                    ->money('IDR')
                    ->alignRight(),

                Tables\Columns\TextColumn::make('saldo_kredit')
                    ->label('Saldo Awal (K)')
                    ->money('IDR')
                    ->alignRight()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('saldo_berjalan')
                    ->label('Saldo Berjalan')
                    ->money('IDR')
                    ->alignRight()
                    ->weight('bold')
                    ->color(
                        fn ($record) => $record->saldo_berjalan >= 0
                            ? 'success'
                            : 'danger'
                    ),

                Tables\Columns\BadgeColumn::make('status')
                    ->colors([
                        'success' => 'aktif',
                        'danger' => 'nonaktif',
                    ]),

                Tables\Columns\TextColumn::make('deletedByUser.name')
                    ->label('Dihapus Oleh')
                    ->badge()
                    ->color('gray')
                    ->placeholder('-')
                    ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'aktif') === 'terhapus'),

                Tables\Columns\TextColumn::make('deleted_at')
                    ->label('Waktu Dihapus')
                    ->dateTime('d/m/Y H:i', 'Asia/Jakarta')
                    ->sortable()
                    ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'aktif') === 'terhapus'),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'aktif' => 'Aktif',
                        'nonaktif' => 'Nonaktif',
                    ]),

                Tables\Filters\SelectFilter::make('coa_class_id')
                    ->label('COA Class')
                    ->relationship('coaClass', 'name'),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('ledger')
                        ->label('Buku Mutasi')
                        ->icon('heroicon-o-book-open')
                        ->color('info')
                        ->url(fn ($record) => CoaLedgerResource::getUrl('index', [
                            'tableFilters' => [
                                'coa_id' => ['value' => $record->id],
                            ],
                        ])),

                    Tables\Actions\EditAction::make(),

                    Tables\Actions\DeleteAction::make()
                        ->hidden(
                            fn ($record) => $record->trashed() || ! app(TreasuryService::class)
                                ->canDeleteCoa($record)
                        )
                        ->before(fn (MasterCOA $record, Tables\Actions\DeleteAction $action) => static::guardSingleCoaDeletion($record, $action)),

                    Tables\Actions\RestoreAction::make()
                        ->label('Pulihkan Akun'),

                    Tables\Actions\ForceDeleteAction::make()
                        ->label('Hapus Permanen')
                        ->hidden(
                            fn ($record) => ! $record->trashed() || ! app(TreasuryService::class)
                                ->canDeleteCoa($record)
                        )
                        ->before(fn (MasterCOA $record, Tables\Actions\ForceDeleteAction $action) => static::guardSingleCoaDeletion($record, $action, true)),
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
                    Tables\Actions\BulkAction::make('ringkasSaldoCoa')
                        ->label('Ringkas Saldo Awal COA Terpilih')
                        ->icon('heroicon-o-calculator')
                        ->color('info')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $debit = (float) $records->sum(fn (MasterCOA $r) => (float) ($r->saldo_debit ?? 0));
                            $kredit = (float) $records->sum(fn (MasterCOA $r) => (float) ($r->saldo_kredit ?? 0));
                            Notification::make()
                                ->title($records->count() . ' akun COA dipilih')
                                ->body(
                                    'Saldo Awal Debit: ' . FinanceBulkActions::formatRupiah($debit)
                                    . ' · Saldo Awal Kredit: ' . FinanceBulkActions::formatRupiah($kredit)
                                )
                                ->info()
                                ->send();
                        }),
                    Tables\Actions\BulkAction::make('activateSelectedCoa')
                        ->label('Aktifkan Akun Terpilih')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'aktif') !== 'terhapus'
                            && (auth()->user()?->can('update_master::c::o::a') ?? false))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $count = 0;
                            foreach ($records as $record) {
                                $record->update(['status' => 'aktif']);
                                $count++;
                            }
                            Notification::make()->title("{$count} akun COA diaktifkan")->success()->send();
                        }),
                    Tables\Actions\BulkAction::make('deactivateSelectedCoa')
                        ->label('Nonaktifkan Akun Terpilih')
                        ->icon('heroicon-o-no-symbol')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'aktif') !== 'terhapus'
                            && (auth()->user()?->can('update_master::c::o::a') ?? false))
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $count = 0;
                            foreach ($records as $record) {
                                $record->update(['status' => 'nonaktif']);
                                $count++;
                            }
                            Notification::make()->title("{$count} akun COA dinonaktifkan")->warning()->send();
                        }),
                    FinanceBulkActions::csvExport(
                        'master-coa',
                        ['Kode Akun', 'Nama Akun', 'Tipe Akun', 'Class', 'Normal Balance', 'Saldo Debit', 'Saldo Kredit', 'Status'],
                        fn (MasterCOA $r): array => [
                            trim((string) $r->kode_akun),
                            (string) $r->nama_akun,
                            (string) ($r->account_type ?? ''),
                            (string) ($r->account_class ?? ''),
                            (string) ($r->normal_balance ?? ''),
                            (float) ($r->saldo_debit ?? 0),
                            (float) ($r->saldo_kredit ?? 0),
                            (string) ($r->status ?? ''),
                        ],
                    ),
                    Tables\Actions\BulkAction::make('deleteSelected')
                        ->label('Hapus Akun Terpilih')
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'aktif') !== 'terhapus'
                            && static::canDeleteAny())
                        ->modalHeading('Hapus akun COA terpilih?')
                        ->modalDescription(
                            'Aturan Akun COA: hanya akun dengan saldo awal 0, tidak punya sub-akun, serta tidak terhubung ke mutasi buku besar, Kas/Bank, Operasional, Jurnal, Invoice/PO, Payroll, maupun NPB yang dapat dipindahkan ke Riwayat Akun Dihapus. Akun yang masih terkait aturan akan otomatis dilewati beserta alasannya.'
                        )
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => static::executeBulkCoaDelete($records, false)),

                    Tables\Actions\RestoreBulkAction::make()
                        ->label('Pulihkan Akun Terpilih')
                        ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'aktif') === 'terhapus'
                            && static::canRestoreAny()),

                    Tables\Actions\ForceDeleteBulkAction::make()
                        ->label('Hapus Permanen Terpilih')
                        ->visible(fn ($livewire): bool => ($livewire->activeTab ?? 'aktif') === 'terhapus'
                            && static::canForceDeleteAny())
                        ->modalHeading('Hapus permanen akun COA terpilih?')
                        ->modalDescription(
                            'Aturan Hapus Permanen COA: data akan dihapus permanen dan hanya diizinkan bila akun ada di Riwayat Dihapus serta bebas dari seluruh mutasi, transaksi, saldo awal, sub-akun, dan pengaturan payroll.'
                        )
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => static::executeBulkCoaDelete($records, true)),
                ]),
            ]);
    }

    /**
     * Validasi aturan penghapusan COA sebelum single Delete/ForceDelete dijalankan.
     */
    public static function guardSingleCoaDeletion(MasterCOA $record, mixed $action, bool $permanent = false): void
    {
        $blocker = app(TreasuryService::class)->coaDeletionBlocker($record);
        if ($blocker === null) {
            return;
        }

        Notification::make()
            ->title("Akun {$record->kode_akun} tidak dapat " . ($permanent ? 'dihapus permanen' : 'dihapus'))
            ->body($blocker)
            ->danger()
            ->send();
        $action->halt();
    }

    /**
     * Proses hapus massal Master COA dengan validasi aturan akuntansi & otorisasi per baris.
     */
    protected static function executeBulkCoaDelete(Collection $records, bool $permanent): void
    {
        $service = app(TreasuryService::class);
        $user = auth()->user();
        $deleted = 0;
        $skippedReasons = [];

        foreach ($records as $record) {
            $kode = trim((string) ($record->kode_akun ?? $record->id));

            if ($permanent ? ! $record->trashed() : $record->trashed()) {
                $skippedReasons[] = "{$kode} (" . ($permanent ? 'Belum berada di Trash' : 'Sudah berada di Trash') . ')';
                continue;
            }

            $blocker = $service->coaDeletionBlocker($record);
            if ($blocker !== null) {
                $skippedReasons[] = "{$kode} ({$blocker})";
                continue;
            }

            $ability = $permanent ? 'forceDelete' : 'delete';
            if (! ($user?->can($ability, $record) ?? false)) {
                $skippedReasons[] = "{$kode} (Tidak memiliki izin hapus akun)";
                continue;
            }

            try {
                $permanent ? $record->forceDelete() : $record->delete();
                $deleted++;
            } catch (\Throwable $e) {
                $skippedReasons[] = "{$kode} (" . $e->getMessage() . ')';
            }
        }

        $skipped = count($skippedReasons);
        $sample = implode('; ', array_slice($skippedReasons, 0, 5));
        if ($skipped > 5) {
            $sample .= '; +' . ($skipped - 5) . ' akun lainnya';
        }

        $actionLabel = $permanent ? 'Dihapus permanen' : 'Dipindahkan ke Riwayat Dihapus';

        if ($deleted > 0 && $skipped === 0) {
            Notification::make()
                ->title("{$deleted} akun COA berhasil diproses")
                ->body("{$actionLabel}: {$deleted} akun.")
                ->success()
                ->send();
        } elseif ($deleted > 0) {
            Notification::make()
                ->title('Penghapusan akun COA selesai sebagian')
                ->body("{$actionLabel}: {$deleted}. Dilewati aturan ({$skipped}): {$sample}")
                ->warning()
                ->send();
        } else {
            Notification::make()
                ->title("Penghapusan ditolak aturan COA ({$skipped} dilewati)")
                ->body($sample !== '' ? $sample : 'Tidak ada akun yang memenuhi aturan penghapusan COA.')
                ->warning()
                ->send();
        }
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMasterCOAS::route('/'),
            'create' => Pages\CreateMasterCOA::route('/create'),
            'edit' => Pages\EditMasterCOA::route('/{record}/edit'),
            'import' => Pages\ImportMasterCOA::route('/import'),
        ];
    }
}
