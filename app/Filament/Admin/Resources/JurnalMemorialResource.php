<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\JurnalMemorialResource\Pages;
use App\Models\JournalEntry;
use App\Models\Karyawan;
use App\Models\MasterCOA;
use App\Services\Finance\TreasuryService;
use App\Support\Filament\FinanceBulkActions;
use Filament\Forms\Components\DatePicker;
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
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class JurnalMemorialResource extends Resource
{
    protected static ?string $model = JournalEntry::class;

    protected static ?string $navigationGroup = 'Finance';
    protected static ?int $navigationSort = 7;
    protected static ?string $navigationIcon = 'heroicon-o-book-open';
    protected static ?string $navigationLabel = 'Jurnal Memorial';
    protected static ?string $modelLabel = 'Memorial Adjust';
    protected static ?string $pluralModelLabel = 'Transaksi Memorial (Memorial Adjust)';

    public static function form(Form $form): Form
    {
        $coaOptions = fn () => MasterCOA::where('status', 'aktif')
            ->where(function ($p) {
                $p->where('posting', 'Yes')
                    ->orWhereNull('posting')
                    ->orWhere('posting', '');
            })
            ->orderBy('kode_akun')
            ->get()
            ->mapWithKeys(fn (MasterCOA $coa) => [
                $coa->id => trim((string) $coa->kode_akun) . ' - ' . $coa->nama_akun,
            ])
            ->toArray();

        return $form
            ->schema([
                Section::make('Memorial Adjust (Transaksi Memorial)')
                    ->description('Catat jurnal umum, penyesuaian (adjustment), penyusutan, atau koreksi pembukuan dengan prinsip Double-Entry (Total Debit = Total Kredit).')
                    ->extraAttributes([
                        'class' => 'rounded-2xl border-l-8 border-indigo-600 shadow-sm bg-white dark:bg-gray-900',
                    ])
                    ->schema([
                        Grid::make(4)
                            ->schema([
                                TextInput::make('kode_jurnal')
                                    ->label('No. Bukti Jurnal')
                                    ->disabled()
                                    ->dehydrated()
                                    ->default('AUTO'),

                                DatePicker::make('tanggal')
                                    ->label('Tanggal Jurnal')
                                    ->default(now())
                                    ->required()
                                    ->live()
                                    ->afterStateUpdated(function ($state, Set $set) {
                                        if ($state) {
                                            $set('periode', \Carbon\Carbon::parse($state)->format('F Y'));
                                        }
                                    }),

                                TextInput::make('periode')
                                    ->label('Periode')
                                    ->default(now()->format('F Y')),

                                Select::make('jenis_jurnal')
                                    ->label('Jenis Jurnal')
                                    ->options([
                                        'MEMORIAL'    => 'Jurnal Memorial / Umum',
                                        'PENYESUAIAN' => 'Jurnal Penyesuaian (Adjustment)',
                                        'PENYUSUTAN'  => 'Jurnal Penyusutan Aset',
                                        'KOREKSI'     => 'Jurnal Koreksi',
                                        'PENUTUP'     => 'Jurnal Penutup (Closing)',
                                    ])
                                    ->default('MEMORIAL')
                                    ->required(),
                            ]),

                        Grid::make(4)
                            ->schema([
                                TextInput::make('no_referensi')
                                    ->label('No. Referensi / Dokumen')
                                    ->placeholder('Contoh: BA-001 / INV / Memo'),

                                Select::make('karyawan_id')
                                    ->label('Dibuat Oleh / PIC')
                                    ->options(fn () => Karyawan::latest('id')->pluck('nama', 'id')->toArray())
                                    ->searchable()
                                    ->preload(),

                                TextInput::make('gudang')
                                    ->label('Unit / Gudang')
                                    ->default('TTC'),

                                Select::make('status')
                                    ->label('Status Posting')
                                    ->options([
                                        'POSTED' => 'POSTED (Masuk Buku Besar)',
                                        'DRAFT'  => 'DRAFT (Simpan Sementara)',
                                    ])
                                    ->default('POSTED')
                                    ->required(),
                            ]),

                        Textarea::make('keterangan')
                            ->label('Keterangan / Uraian Jurnal Memorial')
                            ->rows(2)
                            ->placeholder('Uraian singkat transaksi memorial / penyesuaian...')
                            ->required()
                            ->columnSpanFull(),
                    ]),

                Section::make('Rincian Ayat Jurnal (Double-Entry Lines)')
                    ->description('Pastikan jumlah Total Debit sama persis dengan Total Kredit (Balance).')
                    ->schema([
                        Repeater::make('lines')
                            ->label('Baris Ayat Jurnal')
                            ->defaultItems(2)
                            ->minItems(2)
                            ->addActionLabel('+ Tambah Baris Akun COA')
                            ->live()
                            ->afterStateUpdated(function ($state, Set $set) {
                                $totalDebit = collect($state ?? [])->sum(fn ($row) => (float) ($row['debit'] ?? 0));
                                $totalKredit = collect($state ?? [])->sum(fn ($row) => (float) ($row['kredit'] ?? 0));
                                $set('total_debit', round($totalDebit, 2));
                                $set('total_kredit', round($totalKredit, 2));
                            })
                            ->schema([
                                Grid::make(['default' => 1, 'sm' => 2, 'lg' => 12])
                                    ->schema([
                                        Select::make('coa_id')
                                            ->label('Akun COA')
                                            ->options($coaOptions)
                                            ->searchable()
                                            ->preload()
                                            ->optionsLimit(500)
                                            ->required()
                                            ->columnSpan(['default' => 1, 'sm' => 2, 'lg' => 5]),

                                        TextInput::make('keterangan')
                                            ->label('Keterangan Baris')
                                            ->placeholder('Catatan per akun (opsional)')
                                            ->columnSpan(['default' => 1, 'sm' => 2, 'lg' => 3]),

                                        TextInput::make('debit')
                                            ->label('Debit (Rp)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, Set $set) {
                                                if (\App\Support\MoneyHelper::clean($state) > 0) {
                                                    $set('kredit', 0);
                                                }
                                            })
                                            ->columnSpan(['default' => 1, 'sm' => 1, 'lg' => 2]),

                                        TextInput::make('kredit')
                                            ->label('Kredit (Rp)')
                                            ->prefix('Rp')
                                            ->currencyMask(2)
                                            ->default(0)
                                            ->live(onBlur: true)
                                            ->afterStateUpdated(function ($state, Set $set) {
                                                if (\App\Support\MoneyHelper::clean($state) > 0) {
                                                    $set('debit', 0);
                                                }
                                            })
                                            ->columnSpan(['default' => 1, 'sm' => 1, 'lg' => 2]),
                                    ]),
                            ]),

                        Grid::make(3)
                            ->schema([
                                Placeholder::make('summary_debit')
                                    ->label('Total Debit')
                                    ->content(function (Get $get) {
                                        $lines = $get('lines') ?? [];
                                        $sum = collect($lines)->sum(fn ($r) => \App\Support\MoneyHelper::clean($r['debit'] ?? 0));
                                        return 'Rp ' . (fmod(round($sum, 2), 1.0) != 0.0 ? number_format($sum, 2, ',', '.') : number_format($sum, 0, ',', '.'));
                                    }),

                                Placeholder::make('summary_kredit')
                                    ->label('Total Kredit')
                                    ->content(function (Get $get) {
                                        $lines = $get('lines') ?? [];
                                        $sum = collect($lines)->sum(fn ($r) => \App\Support\MoneyHelper::clean($r['kredit'] ?? 0));
                                        return 'Rp ' . (fmod(round($sum, 2), 1.0) != 0.0 ? number_format($sum, 2, ',', '.') : number_format($sum, 0, ',', '.'));
                                    }),

                                Placeholder::make('summary_status')
                                    ->label('Status Keseimbangan (Balance Check)')
                                    ->content(function (Get $get) {
                                        $lines = $get('lines') ?? [];
                                        $debit = round(collect($lines)->sum(fn ($r) => \App\Support\MoneyHelper::clean($r['debit'] ?? 0)), 2);
                                        $kredit = round(collect($lines)->sum(fn ($r) => \App\Support\MoneyHelper::clean($r['kredit'] ?? 0)), 2);
                                        $diff = abs($debit - $kredit);

                                        if ($debit <= 0 && $kredit <= 0) {
                                            return '⚪ Belum ada nominal diinput';
                                        }

                                        if ($diff < 0.01) {
                                            $formattedDebit = fmod(round($debit, 2), 1.0) != 0.0 ? number_format($debit, 2, ',', '.') : number_format($debit, 0, ',', '.');
                                            return '🟢 SEIMBANG (BALANCE) — Rp ' . $formattedDebit;
                                        }

                                        $formattedDiff = fmod(round($diff, 2), 1.0) != 0.0 ? number_format($diff, 2, ',', '.') : number_format($diff, 0, ',', '.');
                                        return '🔴 TIDAK SEIMBANG (Selisih: Rp ' . $formattedDiff . ')';
                                    }),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        $formatRupiah = function ($state): string {
            $val = (float) $state;

            return 'Rp ' . (fmod(round($val, 2), 1.0) != 0.0
                ? number_format($val, 2, ',', '.')
                : number_format($val, 0, ',', '.'));
        };

        return $table
            ->defaultSort('tanggal', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('kode_jurnal')
                    ->label('No. Jurnal')
                    ->searchable()
                    ->sortable()
                    ->badge()
                    ->color('primary'),

                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('jenis_jurnal')
                    ->label('Jenis')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'MEMORIAL'    => 'info',
                        'PENYESUAIAN' => 'warning',
                        'PENYUSUTAN'  => 'gray',
                        'KOREKSI'     => 'danger',
                        'PENUTUP'     => 'success',
                        default       => 'primary',
                    }),

                Tables\Columns\TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->limit(45)
                    ->searchable(),

                Tables\Columns\TextColumn::make('total_debit')
                    ->label('Total Debit')
                    ->formatStateUsing($formatRupiah)
                    ->alignRight()
                    ->weight('bold')
                    ->sortable()
                    ->summarize(
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('')
                            ->formatStateUsing($formatRupiah)
                    ),

                Tables\Columns\TextColumn::make('total_kredit')
                    ->label('Total Kredit')
                    ->formatStateUsing($formatRupiah)
                    ->alignRight()
                    ->weight('bold')
                    ->sortable()
                    ->summarize(
                        Tables\Columns\Summarizers\Sum::make()
                            ->label('')
                            ->formatStateUsing($formatRupiah)
                    ),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'POSTED' => 'success',
                        'DRAFT'  => 'warning',
                        default  => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('jenis_jurnal')
                    ->label('Jenis Jurnal')
                    ->options([
                        'MEMORIAL'    => 'Jurnal Memorial / Umum',
                        'PENYESUAIAN' => 'Jurnal Penyesuaian',
                        'PENYUSUTAN'  => 'Jurnal Penyusutan',
                        'KOREKSI'     => 'Jurnal Koreksi',
                        'PENUTUP'     => 'Jurnal Penutup',
                    ]),
                Tables\Filters\SelectFilter::make('status')
                    ->options([
                        'POSTED' => 'POSTED',
                        'DRAFT'  => 'DRAFT',
                    ]),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('preview_pdf')
                        ->label('Bukti PDF')
                        ->icon('heroicon-o-printer')
                        ->color('info')
                        ->url(fn (JournalEntry $record) => route('finance.voucher.memorial.preview', $record))
                        ->openUrlInNewTab(),
                    Tables\Actions\Action::make('download_pdf')
                        ->label('Download PDF')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('success')
                        ->url(fn (JournalEntry $record) => route('finance.voucher.memorial.download', $record)),
                    Tables\Actions\ViewAction::make(),
                    Tables\Actions\EditAction::make(),
                    Tables\Actions\DeleteAction::make()
                        ->using(fn (JournalEntry $record) => app(TreasuryService::class)->deleteJournalMemorial($record)),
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
                    Tables\Actions\BulkAction::make('ringkasMemorial')
                        ->label('Ringkas Debit & Kredit Terpilih')
                        ->icon('heroicon-o-calculator')
                        ->color('info')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $debit = (float) $records->sum(fn (JournalEntry $r) => (float) ($r->total_debit ?? 0));
                            $kredit = (float) $records->sum(fn (JournalEntry $r) => (float) ($r->total_kredit ?? 0));
                            Notification::make()
                                ->title($records->count() . ' jurnal dipilih')
                                ->body('Total Debit: ' . FinanceBulkActions::formatRupiah($debit) . ' · Total Kredit: ' . FinanceBulkActions::formatRupiah($kredit))
                                ->info()
                                ->send();
                        }),
                    Tables\Actions\BulkAction::make('postSelectedMemorial')
                        ->label('Post ke Buku Besar')
                        ->icon('heroicon-o-check-badge')
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => auth()->user()?->can('update_jurnal::memorial') ?? false)
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $treasury = app(TreasuryService::class);
                            $posted = 0;
                            $skipped = 0;

                            foreach ($records as $record) {
                                $record->loadMissing('lines');
                                $debit = round((float) $record->lines->sum('debit'), 2);
                                $kredit = round((float) $record->lines->sum('kredit'), 2);
                                if ($record->lines->isEmpty() || $debit <= 0 || abs($debit - $kredit) >= 0.01) {
                                    $skipped++;
                                    continue;
                                }
                                $record->update([
                                    'status' => 'POSTED',
                                    'total_debit' => $debit,
                                    'total_kredit' => $kredit,
                                ]);
                                $treasury->syncJournalMemorialMovements($record->refresh());
                                $posted++;
                            }

                            Notification::make()
                                ->title("Posting jurnal selesai: {$posted} diposting")
                                ->body($skipped > 0 ? "{$skipped} jurnal dilewati karena belum seimbang / kosong." : null)
                                ->color($skipped > 0 ? 'warning' : 'success')
                                ->send();
                        }),
                    Tables\Actions\BulkAction::make('draftSelectedMemorial')
                        ->label('Kembalikan ke Draft')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => auth()->user()?->can('update_jurnal::memorial') ?? false)
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $treasury = app(TreasuryService::class);
                            foreach ($records as $record) {
                                $record->update(['status' => 'DRAFT']);
                                $treasury->syncJournalMemorialMovements($record->refresh());
                            }
                            Notification::make()
                                ->title($records->count() . ' jurnal dikembalikan ke DRAFT & mutasinya dicabut dari Buku Besar')
                                ->success()
                                ->send();
                        }),
                    FinanceBulkActions::safeDelete(
                        fn (JournalEntry $record) => app(TreasuryService::class)->deleteJournalMemorial($record),
                        label: 'Hapus Jurnal Memorial Terpilih',
                        modalDescription: 'Menghapus jurnal memorial terpilih beserta rincian dan mutasi Buku Besarnya.',
                    ),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListJurnalMemorials::route('/'),
            'create' => Pages\CreateJurnalMemorial::route('/create'),
            'edit'   => Pages\EditJurnalMemorial::route('/{record}/edit'),
            'view'   => Pages\ViewJurnalMemorial::route('/{record}'),
        ];
    }
}

