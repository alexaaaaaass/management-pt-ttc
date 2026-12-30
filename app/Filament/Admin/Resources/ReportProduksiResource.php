<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Pages\LaporanProduksiHarianPage;
use App\Filament\Admin\Resources\ReportProduksiResource\Pages;
use App\Models\MasterSpk;
use App\Services\Production\DailyProductionReportService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ReportProduksiResource extends Resource
{
    protected static ?string $model = MasterSpk::class;
    protected static ?string $navigationGroup = 'Report';
    protected static ?int $navigationSort = 2;
    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';
    protected static ?string $navigationLabel = 'Report Produksi';
    protected static ?string $modelLabel = 'Report Produksi SPK';
    protected static ?string $pluralModelLabel = 'Report Analisa Produksi & Realisasi SPK';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function form(Form $form): Form
    {
        return $form->schema([]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with([
                'salesOrder.customer',
                'salesOrder.itemable',
                'printings.mesin',
                'diemakings',
                'finishings',
                'packagings',
                'suratJalans',
            ])
            ->orderBy('tanggal_po', 'desc')
            ->orderBy('id', 'desc');
    }

    protected static function formatStationDesc(array $info): string
    {
        if ((int) ($info['count'] ?? 0) === 0) {
            return 'Belum mulai';
        }

        $status = ($info['status'] ?? '') === 'selesai' ? 'Selesai' : 'Parsial';

        return "{$status} · {$info['count']} lap.";
    }

    public static function table(Table $table): Table
    {
        return $table
            ->headerActions([
                Tables\Actions\Action::make('laporan_harian')
                    ->label('Buka Laporan Produksi Harian')
                    ->icon('heroicon-o-calendar-days')
                    ->color('primary')
                    ->url(fn () => LaporanProduksiHarianPage::getUrl()),
            ])
            ->columns([
                Tables\Columns\TextColumn::make('no_spk')
                    ->label('No. SPK')
                    ->description(fn (MasterSpk $record): string => $record->salesOrder?->customer?->nama_customer ?? '-')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),

                Tables\Columns\TextColumn::make('produk_summary')
                    ->label('Produk')
                    ->state(fn (MasterSpk $record): string => $record->salesOrder?->product_name
                        ?: ($record->salesOrder?->itemable?->nama_barang ?: '-'))
                    ->description(fn (MasterSpk $record): string => $record->salesOrder?->no_sales_order ?? '-')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $query->whereHas('salesOrder', function (Builder $q) use ($search) {
                            $q->where('product_name', 'like', "%{$search}%")
                                ->orWhere('no_sales_order', 'like', "%{$search}%");
                        });
                    })
                    ->wrap(),

                Tables\Columns\TextColumn::make('order_qty')
                    ->label('Target SPK')
                    ->formatStateUsing(fn ($state) => number_format((int) $state, 0, ',', '.') . ' pcs')
                    ->alignEnd(),

                Tables\Columns\TextColumn::make('printing_progress')
                    ->label('Printing')
                    ->state(function (MasterSpk $record): string {
                        $info = app(DailyProductionReportService::class)->getSpkStationSummary($record)['printing'];

                        return number_format((int) $info['good'], 0, ',', '.') . ' ' . $info['unit_suffix'];
                    })
                    ->description(function (MasterSpk $record): string {
                        $info = app(DailyProductionReportService::class)->getSpkStationSummary($record)['printing'];

                        return static::formatStationDesc($info);
                    })
                    ->color(function (MasterSpk $record): string {
                        $st = app(DailyProductionReportService::class)->getSpkStationSummary($record)['printing']['status'];

                        return match ($st) {
                            'selesai' => 'success',
                            'parsial' => 'warning',
                            default   => 'gray',
                        };
                    })
                    ->alignEnd(),

                Tables\Columns\TextColumn::make('diemaking_progress')
                    ->label('Die Making')
                    ->state(function (MasterSpk $record): string {
                        $info = app(DailyProductionReportService::class)->getSpkStationSummary($record)['diemaking'];

                        return number_format((int) $info['good'], 0, ',', '.') . ' ' . $info['unit_suffix'];
                    })
                    ->description(function (MasterSpk $record): string {
                        $info = app(DailyProductionReportService::class)->getSpkStationSummary($record)['diemaking'];

                        return static::formatStationDesc($info);
                    })
                    ->color(function (MasterSpk $record): string {
                        $st = app(DailyProductionReportService::class)->getSpkStationSummary($record)['diemaking']['status'];

                        return match ($st) {
                            'selesai' => 'success',
                            'parsial' => 'warning',
                            default   => 'gray',
                        };
                    })
                    ->alignEnd(),

                Tables\Columns\TextColumn::make('finishing_progress')
                    ->label('Finishing')
                    ->state(function (MasterSpk $record): string {
                        $info = app(DailyProductionReportService::class)->getSpkStationSummary($record)['finishing'];

                        return number_format((int) $info['good'], 0, ',', '.') . ' ' . $info['unit_suffix'];
                    })
                    ->description(function (MasterSpk $record): string {
                        $info = app(DailyProductionReportService::class)->getSpkStationSummary($record)['finishing'];

                        return static::formatStationDesc($info);
                    })
                    ->color(function (MasterSpk $record): string {
                        $st = app(DailyProductionReportService::class)->getSpkStationSummary($record)['finishing']['status'];

                        return match ($st) {
                            'selesai' => 'success',
                            'parsial' => 'warning',
                            default   => 'gray',
                        };
                    })
                    ->alignEnd(),

                Tables\Columns\TextColumn::make('waste_total_all')
                    ->label('Total Waste')
                    ->state(function (MasterSpk $record): int {
                        $sum = app(DailyProductionReportService::class)->getSpkStationSummary($record);

                        return (int) $sum['printing']['waste'] + (int) $sum['diemaking']['waste'] + (int) $sum['finishing']['waste'];
                    })
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->alignEnd()
                    ->color(fn ($state) => (int) $state > 0 ? 'danger' : 'gray'),

                Tables\Columns\TextColumn::make('total_good_packed')
                    ->label('Packing (FG)')
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->alignEnd(),

                Tables\Columns\TextColumn::make('total_shipped')
                    ->label('Terkirim (SJ)')
                    ->numeric(decimalPlaces: 0, decimalSeparator: ',', thousandsSeparator: '.')
                    ->alignEnd(),

                Tables\Columns\TextColumn::make('completion_rate')
                    ->label('Realisasi')
                    ->formatStateUsing(fn ($state) => $state . '%')
                    ->badge()
                    ->color(fn ($state) => (float) $state >= 100 ? 'success' : ((float) $state > 0 ? 'warning' : 'gray')),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status SPK')
                    ->badge()
                    ->color(fn (?string $state): string => match ($state) {
                        'FINISH'     => 'success',
                        'ON PROCESS' => 'warning',
                        default      => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Status SPK')
                    ->options([
                        'FINISH'     => 'FINISH',
                        'ON PROCESS' => 'ON PROCESS',
                    ]),
                Tables\Filters\Filter::make('periode')
                    ->label('Periode Order')
                    ->form([
                        Forms\Components\DatePicker::make('dari_tanggal')->label('Dari Tanggal'),
                        Forms\Components\DatePicker::make('sampai_tanggal')->label('Sampai Tanggal'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when($data['dari_tanggal'] ?? null, fn (Builder $q, $d) => $q->whereDate('tanggal_po', '>=', $d))
                            ->when($data['sampai_tanggal'] ?? null, fn (Builder $q, $d) => $q->whereDate('tanggal_po', '<=', $d));
                    }),
            ])
            ->actions([])
            ->bulkActions([]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListReportProduksis::route('/'),
        ];
    }
}
