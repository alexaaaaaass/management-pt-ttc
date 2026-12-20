<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\CoaLedgerResource\Pages;
use App\Models\CoaMovement;
use App\Support\Filament\FinanceBulkActions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Tables\Columns\Summarizers\Sum;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CoaLedgerResource extends Resource
{
    protected static ?string $model = CoaMovement::class;

    protected static ?string $navigationGroup = 'Finance';
    protected static ?string $navigationLabel = 'General Ledger (Jurnal Umum)';
    protected static ?string $modelLabel = 'General Ledger (Jurnal Umum)';
    protected static ?string $pluralModelLabel = 'General Ledger (Jurnal Umum)';
    protected static ?int $navigationSort = 8;
    protected static ?string $navigationIcon = 'heroicon-o-book-open';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['coa', 'user'])
            ->orderBy('tanggal')
            ->orderBy('id');
    }

    public static function form(Form $form): Form
    {
        return $form;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'asc')
            ->columns([
                Tables\Columns\TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                Tables\Columns\TextColumn::make('coa.kode_akun')
                    ->label('Kode Akun')
                    ->formatStateUsing(fn ($state) => trim((string) $state))
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('coa.nama_akun')
                    ->label('Nama Akun')
                    ->searchable()
                    ->sortable()
                    ->weight('medium'),

                Tables\Columns\TextColumn::make('reference_type')
                    ->label('Sumber Transaksi')
                    ->formatStateUsing(function ($state, CoaMovement $record) {
                        static $bankTypes = null;
                        static $kasTypes = null;
                        if ($state === 'TRANS_BANK') {
                            $bankTypes ??= \App\Models\TransKasBank::pluck('tipe_transaksi', 'id')->all();
                            return app(\App\Services\Finance\FinancialReportService::class)
                                ->resolveMovementRefMeta($record, $bankTypes, [])['label'];
                        }
                        if ($state === 'TRANS_KAS') {
                            $kasTypes ??= \App\Models\TransKas::pluck('tipe_transaksi', 'id')->all();
                            return app(\App\Services\Finance\FinancialReportService::class)
                                ->resolveMovementRefMeta($record, [], $kasTypes)['label'];
                        }

                        return match ($state) {
                            'OPERASIONAL_PAY' => 'Operasional Keluar',
                            'INVOICE' => 'Invoice Penjualan',
                            'INV_PAYMENT' => 'Pembayaran Bon/Cicilan',
                            'PO_BILLING' => 'Billing of PO',
                            'PO_BILL_PAY' => 'Payment Order',
                            'PAYROLL' => 'Payroll / Gaji',
                            'PINJAMAN_CAIR' => 'Pencairan Kasbon HRD',
                            'PINJAMAN_BAYAR' => 'Pelunasan Kasbon HRD',
                            'BPJS_REMITTANCE' => 'Setoran BPJS',
                            'NPB_DISBURSEMENT' => 'Pencairan NPB (Modal/Pinjaman)',
                            'NPB_SETTLEMENT' => 'Realisasi LPJ NPB',
                            'JOURNAL_MEMORIAL' => 'Memorial',
                            default => $state ?: '-',
                        };
                    })
                    ->color(function ($state, CoaMovement $record) {
                        static $bankTypes = null;
                        static $kasTypes = null;
                        if ($state === 'TRANS_BANK') {
                            $bankTypes ??= \App\Models\TransKasBank::pluck('tipe_transaksi', 'id')->all();
                            $key = app(\App\Services\Finance\FinancialReportService::class)
                                ->resolveMovementRefMeta($record, $bankTypes, [])['key'];

                            return in_array($key, ['TRANS_BANK_MASUK', 'TRANS_TRANSFER_MASUK'], true)
                                ? 'success'
                                : 'danger';
                        }
                        if ($state === 'TRANS_KAS') {
                            $kasTypes ??= \App\Models\TransKas::pluck('tipe_transaksi', 'id')->all();
                            $key = app(\App\Services\Finance\FinancialReportService::class)
                                ->resolveMovementRefMeta($record, [], $kasTypes)['key'];

                            return match ($key) {
                                'TRANS_KAS_MASUK', 'TRANS_TRANSFER_MASUK' => 'success',
                                'TRANS_TRANSFER_KELUAR' => 'danger',
                                default => 'warning',
                            };
                        }
                        return 'primary';
                    })
                    ->badge(),

                Tables\Columns\TextColumn::make('reference_no')
                    ->label('No. Referensi')
                    ->searchable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('debit')
                    ->label('Debit')
                    ->numeric(decimalPlaces: 2)
                    ->alignRight()
                    ->summarize(
                        Sum::make()
                            ->label('Total Debit')
                            ->numeric(decimalPlaces: 2)
                    ),

                Tables\Columns\TextColumn::make('kredit')
                    ->label('Kredit')
                    ->numeric(decimalPlaces: 2)
                    ->alignRight()
                    ->summarize(
                        Sum::make()
                            ->label('Total Kredit')
                            ->numeric(decimalPlaces: 2)
                    ),

Tables\Columns\TextColumn::make('balance_after')
    ->label('Saldo Berjalan')
    ->state(function ($record) {
        if ($record->balance_after !== null) {
            return (float) $record->balance_after;
        }

        $saldoAwal = (float) ($record->coa?->saldo_debit ?? 0)
            - (float) ($record->coa?->saldo_kredit ?? 0);

        $mutasi = CoaMovement::query()
            ->where('coa_id', $record->coa_id)
            ->where(function ($query) use ($record) {
                $query->where('tanggal', '<', $record->tanggal)
                    ->orWhere(function ($query) use ($record) {
                        $query->whereDate(
                            'tanggal',
                            $record->tanggal->toDateString()
                        )->where('id', '<=', $record->id);
                    });
            })
            ->selectRaw(
                'COALESCE(SUM(debit), 0) as total_debit,
                 COALESCE(SUM(kredit), 0) as total_kredit'
            )
            ->first();

        return $saldoAwal
            + (float) $mutasi->total_debit
            - (float) $mutasi->total_kredit;
    })
    ->money('IDR')
    ->alignRight()
    ->weight('bold'),


                Tables\Columns\TextColumn::make('remarks')
                    ->label('Keterangan')
                    ->searchable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Operator')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('coa_id')
                    ->label('Akun COA')
                    ->relationship('coa', 'nama_akun')
                    ->getOptionLabelFromRecordUsing(fn ($record) => trim($record->kode_akun) . ' - ' . $record->nama_akun)
                    ->searchable()
                    ->preload(),

                Tables\Filters\SelectFilter::make('reference_type')
                    ->label('Tipe Dokumen')
                    ->options([
                        'TRANS_KAS' => 'Kas Masuk/Keluar',
                        'TRANS_BANK' => 'Bank Masuk/Keluar',
                        'OPERASIONAL_PAY' => 'Operasional Keluar',
                        'INVOICE' => 'Invoice Penjualan',
                        'INV_PAYMENT' => 'Pembayaran Bon/Cicilan',
                        'PO_BILLING' => 'Billing of PO',
                        'PO_BILL_PAY' => 'Payment Order',
                        'PAYROLL' => 'Payroll / Gaji',
                        'PINJAMAN_CAIR' => 'Pencairan Kasbon HRD',
                        'PINJAMAN_BAYAR' => 'Pelunasan Kasbon HRD',
                        'BPJS_REMITTANCE' => 'Setoran BPJS',
                        'NPB_DISBURSEMENT' => 'Pencairan NPB (Modal/Pinjaman)',
                        'NPB_SETTLEMENT' => 'Realisasi LPJ NPB',
                        'JOURNAL_MEMORIAL' => 'Memorial',
                    ]),

                Tables\Filters\Filter::make('tanggal')
                    ->label('Periode')
                    ->form([
                        Forms\Components\DatePicker::make('dari')
                            ->label('Tanggal Mulai'),
                        Forms\Components\DatePicker::make('sampai')
                            ->label('Tanggal Akhir'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['dari'] ?? null,
                                fn (Builder $q, $date) =>
                                    $q->whereDate('tanggal', '>=', $date)
                            )
                            ->when(
                                $data['sampai'] ?? null,
                                fn (Builder $q, $date) =>
                                    $q->whereDate('tanggal', '<=', $date)
                            );
                    }),
            ])
            ->actions([])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('ringkasMutasi')
                        ->label('Ringkas Debit & Kredit Terpilih')
                        ->icon('heroicon-o-calculator')
                        ->color('info')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $debit = (float) $records->sum(fn (CoaMovement $r) => (float) ($r->debit ?? 0));
                            $kredit = (float) $records->sum(fn (CoaMovement $r) => (float) ($r->kredit ?? 0));
                            Notification::make()
                                ->title($records->count() . ' baris mutasi dipilih')
                                ->body(
                                    'Debit: ' . FinanceBulkActions::formatRupiah($debit)
                                    . ' · Kredit: ' . FinanceBulkActions::formatRupiah($kredit)
                                    . ' · Selisih: ' . FinanceBulkActions::formatRupiah($debit - $kredit)
                                )
                                ->info()
                                ->send();
                        }),
                    FinanceBulkActions::csvExport(
                        'general-ledger',
                        ['Tanggal', 'Kode COA', 'Nama COA', 'Tipe Dokumen', 'No Referensi', 'Debit', 'Kredit', 'Saldo Sesudah', 'Keterangan'],
                        fn (CoaMovement $r): array => [
                            $r->tanggal?->format('Y-m-d') ?? (string) $r->tanggal,
                            trim((string) ($r->coa?->kode_akun ?? '')),
                            (string) ($r->coa?->nama_akun ?? ''),
                            (string) ($r->reference_type ?? ''),
                            (string) ($r->reference_no ?? ''),
                            (float) ($r->debit ?? 0),
                            (float) ($r->kredit ?? 0),
                            (float) ($r->balance_after ?? 0),
                            (string) ($r->remarks ?? ''),
                        ],
                    ),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCoaLedgers::route('/'),
        ];
    }
}
