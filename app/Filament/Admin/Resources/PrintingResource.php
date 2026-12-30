<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\ProductionPartialFormHelper;
use App\Filament\Admin\Resources\PrintingResource\Pages;
use App\Models\Printing;
use App\Services\Production\DailyProductionReportService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;


class PrintingResource extends Resource
{
    protected static ?string $model = Printing::class;
    protected static ?string $navigationGroup = 'Printing';
    protected static ?string $navigationIcon = 'heroicon-o-rectangle-stack';

   public static function form(Form $form): Form
{
    return $form->schema([
        Forms\Components\Section::make('Laporan Hasil Produksi Harian / Parsial Printing')
            ->description('Catat hasil produksi Printing setiap hari atau per shift secara langsung meski SPK belum selesai 100%. Akumulasi dihitung otomatis.')
            ->columns(2)
            ->schema([

                Forms\Components\Select::make('spk_id')
                    ->label('Surat Perintah Kerja (SPK)')
                    ->relationship(
                        'spk',
                        'no_spk',
                        modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query->with(['printings', 'salesOrder'])->orderByDesc('id')
                    )
                    ->getOptionLabelFromRecordUsing(fn (\App\Models\MasterSpk $record): string => ProductionPartialFormHelper::spkOptionLabel($record, DailyProductionReportService::STATION_PRINTING))
                    ->searchable()
                    ->preload()
                    ->live()
                    ->afterStateUpdated(function ($state, Forms\Set $set): void {
                        if (! $state) {
                            return;
                        }
                        $acc = app(DailyProductionReportService::class)->getStationAccumulation((int) $state, DailyProductionReportService::STATION_PRINTING);
                        if (! empty($acc['last_entry']['satuan_hasil'])) {
                            $set('satuan_hasil', $acc['last_entry']['satuan_hasil']);
                        }
                    })
                    ->required(),

                Forms\Components\Select::make('status_laporan')
                    ->label('Status Laporan Printing')
                    ->options([
                        'parsial' => 'Parsial / Masih Berjalan (Harian)',
                        'selesai' => 'Selesai / Tutup Stasiun Printing',
                    ])
                    ->default('parsial')
                    ->helperText('Pilih Parsial jika masih lanjut hari/shift berikutnya; pilih Selesai bila seluruh target cetak sudah tuntas.')
                    ->required(),

                Forms\Components\Placeholder::make('spk_partial_progress')
                    ->hiddenLabel()
                    ->visible(fn (Forms\Get $get) => filled($get('spk_id')))
                    ->content(fn (Forms\Get $get, ?Printing $record) => ProductionPartialFormHelper::renderAccumulationPanel(
                        $get('spk_id'),
                        DailyProductionReportService::STATION_PRINTING,
                        $get('hasil_baik'),
                        $get('satuan_hasil'),
                        $record?->id
                    ))
                    ->columnSpanFull(),

                Forms\Components\Placeholder::make('plate_readiness_info')
                    ->label('Status Kesiapan Plate Pra Cetak & Lokasi Rak')
                    ->visible(fn (Forms\Get $get) => filled($get('spk_id')))
                    ->content(function (Forms\Get $get) {
                        $spkId = $get('spk_id');
                        if (! $spkId) {
                            return '-';
                        }
                        $pracetak = \App\Models\PracetakProcess::with('plateArchive')
                            ->where('spk_id', $spkId)
                            ->latest('id')
                            ->first();

                        if (! $pracetak) {
                            return new \Illuminate\Support\HtmlString(
                                '<div style="padding: 8px 12px; border-radius: 8px; border: 1px solid rgba(245,158,11,0.35); background: rgba(245,158,11,0.08); font-size: 12px; color: #d97706; font-weight: 500;">'
                                . 'Belum ada catatan proses Pra Cetak untuk SPK ini. Pastikan plate sudah siap sebelum naik cetak.'
                                . '</div>'
                            );
                        }

                        $isReady = in_array($pracetak->status, ['selesai', 'handed_over'], true);
                        $color = $isReady ? '#059669' : '#2563eb';
                        $bg = $isReady ? 'rgba(16,185,129,0.08)' : 'rgba(59,130,246,0.08)';
                        $border = $isReady ? 'rgba(16,185,129,0.35)' : 'rgba(59,130,246,0.35)';
                        $rak = $pracetak->lokasi_simpan_plate ?: ($pracetak->plateArchive?->lokasi_rak ?: 'Belum ditentukan');
                        $arsip = $pracetak->plateArchive?->kode_arsip ? " · Arsip: {$pracetak->plateArchive->kode_arsip}" : '';
                        $handover = $pracetak->handed_over_to ? " · Penerima: {$pracetak->handed_over_to}" : '';

                        return new \Illuminate\Support\HtmlString(
                            '<div style="padding: 8px 12px; border-radius: 8px; border: 1px solid ' . $border . '; background: ' . $bg . '; font-size: 12px; color: ' . $color . '; font-weight: 500;">'
                            . 'Status Plate: <strong>' . e($pracetak->status_label) . '</strong>'
                            . ' · Lokasi Rak: <strong>' . e($rak) . '</strong>'
                            . ' · ' . (int) ($pracetak->jumlah_warna_plate ?: $pracetak->qty) . ' Warna'
                            . e($arsip . $handover)
                            . '</div>'
                        );
                    })
                    ->columnSpanFull(),

                Forms\Components\Select::make('mesin_id')
                    ->label('Mesin')
                    ->relationship('mesin', 'nama_mesin')
                    ->preload()
                    ->required(),

                Forms\Components\Select::make('operator_id')
                    ->label('Operator')
                    ->relationship('operator', 'nama_operator')
                    ->preload()
                    ->required(),

                Forms\Components\DatePicker::make('tanggal_entri')
                    ->label('Tanggal Produksi')
                    ->default(now())
                    ->required(),

                Forms\Components\Select::make('shift')
                    ->label('Shift Kerja')
                    ->options(DailyProductionReportService::shiftOptions())
                    ->default('Shift 1')
                    ->native(false)
                    ->required(),

                Forms\Components\TimePicker::make('jam_mulai')
                    ->label('Jam Mulai (Opsional)')
                    ->seconds(false),

                Forms\Components\TimePicker::make('jam_selesai')
                    ->label('Jam Selesai (Opsional)')
                    ->seconds(false),

                Forms\Components\TextInput::make('keterangan_spk')
                    ->label('Keterangan / Catatan Produksi')
                    ->default('REGULER')
                    ->required()
                    ->helperText('Wajib isi alasan bila sesi ini tanpa hasil baik (khusus setting/trial).')
                    ->columnSpanFull(),

                Forms\Components\Select::make('proses_list')
                    ->label('Proses Printing yang Dikerjakan (Bisa Pilih Lebih dari 1)')
                    ->multiple()
                    ->options(fn () => \App\Models\MasterProsesProduksi::optionsFor(\App\Models\MasterProsesProduksi::STASIUN_PRINTING))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->helperText('Pilih semua proses yang dikerjakan pada sesi/hari ini.')
                    ->createOptionForm([
                        Forms\Components\TextInput::make('kode_proses')
                            ->label('Kode Proses')
                            ->default(fn () => \App\Models\MasterProsesProduksi::suggestKode(\App\Models\MasterProsesProduksi::STASIUN_PRINTING))
                            ->required()
                            ->unique('master_proses_produksi', 'kode_proses'),
                        Forms\Components\TextInput::make('nama_proses')
                            ->label('Nama Proses Printing')
                            ->placeholder('Contoh: Emboss Inline (Flexo)')
                            ->required(),
                    ])
                    ->createOptionUsing(function (array $data): string {
                        $created = \App\Models\MasterProsesProduksi::create([
                            'kode_proses' => $data['kode_proses'],
                            'stasiun'     => \App\Models\MasterProsesProduksi::STASIUN_PRINTING,
                            'nama_proses' => $data['nama_proses'],
                            'urutan'      => (int) (\App\Models\MasterProsesProduksi::where('stasiun', \App\Models\MasterProsesProduksi::STASIUN_PRINTING)->max('urutan') ?? 0) + 1,
                            'is_active'   => true,
                        ]);

                        return $created->nama_proses;
                    })
                    ->columnSpanFull(),

                Forms\Components\Hidden::make('tahap_printing')
                    ->default('proses_cetak'),
            ]),

        Forms\Components\Section::make('Output Hasil Produksi & Waste Sesi Ini')
            ->columns(3)
            ->schema([
                Forms\Components\Select::make('satuan_hasil')
                    ->label('Satuan Hasil & Waste')
                    ->options(\App\Models\MasterProsesProduksi::satuanHasilOptions())
                    ->default('m')
                    ->live()
                    ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set, ?Printing $record) => ProductionPartialFormHelper::syncSuggestedStatus($get, $set, DailyProductionReportService::STATION_PRINTING, $record?->id))
                    ->required()
                    ->columnSpan(2),

                Forms\Components\Toggle::make('is_tanpa_hasil_baik')
                    ->label('Khusus Setting / Tanpa Hasil Baik')
                    ->default(false)
                    ->live()
                    ->helperText('Aktifkan hanya jika sesi ini 100% setting/waste (Hasil Baik = 0).'),

                Forms\Components\TextInput::make('hasil_baik')
                    ->label(fn (Forms\Get $get) => 'Hasil Baik Hari Ini (' . \App\Models\MasterProsesProduksi::satuanLabel($get('satuan_hasil'), 'm') . ')')
                    ->numeric()
                    ->minValue(0)
                    ->suffix(fn (Forms\Get $get) => \App\Models\MasterProsesProduksi::satuanSuffix($get('satuan_hasil'), 'm'))
                    ->placeholder('Masukkan hasil baik sesi ini')
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Forms\Get $get, Forms\Set $set, ?Printing $record) => ProductionPartialFormHelper::syncSuggestedStatus($get, $set, DailyProductionReportService::STATION_PRINTING, $record?->id))
                    ->rule(fn (Forms\Get $get) => ProductionPartialFormHelper::hasilBaikRule($get))
                    ->required(),

                Forms\Components\TextInput::make('hasil_rusak')
                    ->label(fn (Forms\Get $get) => 'Hasil Rusak / Total Waste (' . \App\Models\MasterProsesProduksi::satuanLabel($get('satuan_hasil'), 'm') . ')')
                    ->numeric()
                    ->minValue(0)
                    ->suffix(fn (Forms\Get $get) => \App\Models\MasterProsesProduksi::satuanSuffix($get('satuan_hasil'), 'm'))
                    ->default(0)
                    ->helperText('Otomatis terisi dari total Qty Waste di bawah bila rincian Note Waste diisi')
                    ->required(),

                Forms\Components\TextInput::make('semi_waste')
                    ->label(fn (Forms\Get $get) => 'Semi Waste (' . \App\Models\MasterProsesProduksi::satuanLabel($get('satuan_hasil'), 'm') . ')')
                    ->numeric()
                    ->minValue(0)
                    ->suffix(fn (Forms\Get $get) => \App\Models\MasterProsesProduksi::satuanSuffix($get('satuan_hasil'), 'm'))
                    ->default(0)
                    ->required(),

                Forms\Components\Repeater::make('wastes')
                    ->label('Rincian Note Waste & Qty Waste')
                    ->relationship('wastes')
                    ->defaultItems(0)
                    ->addActionLabel('Tambah Note Waste')
                    ->reorderable(false)
                    ->collapsible()
                    ->columnSpanFull()
                    ->itemLabel(function (array $state, $livewire): string {
                        $errId = $state['error_production_id'] ?? null;
                        $name = $errId ? (\App\Models\ErrorProduction::whereKey($errId)->value('nama_error') ?? 'Note Waste') : 'Pilih Note Waste';
                        $qty = (float) ($state['qty_waste'] ?? 0);
                        $unit = \App\Models\MasterProsesProduksi::satuanSuffix($livewire->data['satuan_hasil'] ?? 'm', 'm');

                        return $qty > 0 ? "{$name} - " . rtrim(rtrim(number_format($qty, 2, ',', '.'), '0'), ',') . " {$unit}" : $name;
                    })
                    ->deleteAction(
                        fn (Forms\Components\Actions\Action $action) => $action->after(function (Forms\Get $get, Forms\Set $set) {
                            $wastes = $get('wastes') ?? [];
                            $sum = collect($wastes)->sum(fn ($row) => (float) ($row['qty_waste'] ?? 0));
                            $set('hasil_rusak', (int) round($sum));
                        })
                    )
                    ->schema([
                        Forms\Components\Select::make('error_production_id')
                            ->label('Note Waste')
                            ->relationship(
                                name: 'errorProduction',
                                titleAttribute: 'nama_error',
                                modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderBy('kode_error')
                            )
                            ->searchable()
                            ->preload()
                            ->required()
                            ->createOptionForm([
                                Forms\Components\TextInput::make('kode_error')
                                    ->label('Kode Waste')
                                    ->default(fn () => ErrorProductionResource::suggestKode())
                                    ->required()
                                    ->unique('error_productions', 'kode_error'),
                                Forms\Components\TextInput::make('nama_error')
                                    ->label('Nama Note Waste')
                                    ->placeholder('Contoh: CETAK MIRING')
                                    ->required(),
                            ]),

                        Forms\Components\TextInput::make('qty_waste')
                            ->label(fn (Forms\Get $get) => 'Qty Waste (' . \App\Models\MasterProsesProduksi::satuanLabel($get('../../satuan_hasil'), 'm') . ')')
                            ->numeric()
                            ->minValue(0)
                            ->default(0)
                            ->suffix(fn (Forms\Get $get) => \App\Models\MasterProsesProduksi::satuanSuffix($get('../../satuan_hasil'), 'm'))
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Forms\Get $get, Forms\Set $set) {
                                $wastes = $get('../../wastes') ?? [];
                                $sum = collect($wastes)->sum(fn ($row) => (float) ($row['qty_waste'] ?? 0));
                                $set('../../hasil_rusak', (int) round($sum));
                            }),

                        Forms\Components\TextInput::make('catatan')
                            ->label('Catatan (Opsional)')
                            ->placeholder('Contoh: Awal setting roll / warna Cyan geser'),
                    ])
                    ->columns(3),

                Forms\Components\Placeholder::make('total_waste_summary')
                    ->label('Ringkasan Total Waste')
                    ->columnSpanFull()
                    ->content(function (Forms\Get $get): \Illuminate\Support\HtmlString {
                        $wastes = $get('wastes') ?? [];
                        if (empty($wastes)) {
                            return new \Illuminate\Support\HtmlString(
                                '<span style="font-size:12px;opacity:0.7;">Belum ada rincian Note Waste. Klik <strong>Tambah Note Waste</strong> untuk mencatat penyebab &amp; qty waste.</span>'
                            );
                        }

                        $total = collect($wastes)->sum(fn ($row) => (float) ($row['qty_waste'] ?? 0));
                        $fmt = rtrim(rtrim(number_format($total, 2, ',', '.'), '0'), ',');
                        $unit = \App\Models\MasterProsesProduksi::satuanSuffix($get('satuan_hasil'), 'm');

                        return new \Illuminate\Support\HtmlString(
                            '<div style="border-radius:0.5rem;border:1px solid rgba(239,68,68,0.35);background:rgba(239,68,68,0.1);padding:0.5rem 0.75rem;font-size:0.8125rem;">'
                            . 'Total dari ' . count($wastes) . ' jenis waste: <strong style="color:#f87171;">' . $fmt . ' ' . e($unit) . '</strong> (otomatis disinkronkan ke Hasil Rusak).'
                            . '</div>'
                        );
                    }),
            ]),
    ]);
}

  public static function table(Table $table): Table
{
    return $table
        ->defaultSort('id', 'desc')
        ->searchPlaceholder('Cari No SPK, Mesin, Operator, Proses, Waste...')
        ->columns([
            Tables\Columns\TextColumn::make('spk.no_spk')
                ->label('No SPK')
                ->searchable()
                ->sortable()
                ->weight('bold'),

            Tables\Columns\TextColumn::make('mesin.nama_mesin')
                ->label('Mesin')
                ->searchable()
                ->sortable(),

            Tables\Columns\TextColumn::make('operator.nama_operator')
                ->label('Operator')
                ->searchable()
                ->sortable(),

            Tables\Columns\TextColumn::make('tanggal_entri')
                ->label('Tanggal')
                ->date('d M Y')
                ->description(fn (Printing $r): string => ($r->shift ?: 'Shift 1') . ' · Lap #' . (int) ($r->laporan_ke ?: 1))
                ->sortable(),

            Tables\Columns\TextColumn::make('proses_summary')
                ->label('Proses Printing')
                ->getStateUsing(fn (Printing $r) => $r->proses_labels)
                ->badge()
                ->color('info'),

            Tables\Columns\TextColumn::make('status_laporan')
                ->label('Status')
                ->badge()
                ->formatStateUsing(fn (?string $state) => $state === 'parsial' ? 'Parsial' : 'Selesai')
                ->color(fn (?string $state) => $state === 'parsial' ? 'warning' : 'success'),

            Tables\Columns\TextColumn::make('hasil_baik')
                ->label('Hasil Baik')
                ->formatStateUsing(fn ($state, Printing $record) => number_format((float) $state, 0, ',', '.') . ' ' . $record->satuan_unit)
                ->color('success')
                ->weight('bold')
                ->sortable(),

            Tables\Columns\TextColumn::make('hasil_rusak')
                ->label('Hasil Rusak')
                ->formatStateUsing(fn ($state, Printing $record) => number_format((float) $state, 0, ',', '.') . ' ' . $record->satuan_unit)
                ->color(fn ($state) => (float) $state > 0 ? 'danger' : 'gray')
                ->sortable(),

            Tables\Columns\TextColumn::make('semi_waste')
                ->label('Semi Waste')
                ->formatStateUsing(fn ($state, Printing $record) => number_format((float) $state, 0, ',', '.') . ' ' . $record->satuan_unit)
                ->color(fn ($state) => (float) $state > 0 ? 'warning' : 'gray')
                ->sortable(),

            Tables\Columns\TextColumn::make('waste_details')
                ->label('Note & Qty Waste')
                ->getStateUsing(function (Printing $record): string {
                    if ($record->wastes->isNotEmpty()) {
                        $unit = $record->satuan_unit;

                        return $record->wastes->map(function ($w) use ($unit) {
                            $name = $w->errorProduction?->nama_error ?? '-';
                            $qty = rtrim(rtrim(number_format((float) $w->qty_waste, 2, ',', '.'), '0'), ',');

                            return "{$name} ({$qty} {$unit})";
                        })->implode(', ');
                    }

                    return $record->errorProduction?->nama_error ?? '-';
                })
                ->searchable(query: function (\Illuminate\Database\Eloquent\Builder $query, string $search): \Illuminate\Database\Eloquent\Builder {
                    return $query->where(function ($q) use ($search) {
                        $q->whereHas('wastes.errorProduction', fn ($wq) => $wq->where('nama_error', 'like', "%{$search}%"))
                            ->orWhereHas('errorProduction', fn ($eq) => $eq->where('nama_error', 'like', "%{$search}%"))
                            ->orWhere('proses_printing', 'like', "%{$search}%")
                            ->orWhere('keterangan_spk', 'like', "%{$search}%");
                    });
                })
                ->wrap()
                ->placeholder('-'),

            Tables\Columns\TextColumn::make('keterangan_spk')
                ->label('Keterangan')
                ->limit(30)
                ->toggleable(isToggledHiddenByDefault: true),
        ])
        ->filters([
            Tables\Filters\SelectFilter::make('spk_id')
                ->label('No SPK')
                ->relationship('spk', 'no_spk')
                ->searchable()
                ->preload(),

            Tables\Filters\SelectFilter::make('mesin_id')
                ->label('Mesin')
                ->relationship('mesin', 'nama_mesin')
                ->searchable()
                ->preload(),

            Tables\Filters\SelectFilter::make('operator_id')
                ->label('Operator')
                ->relationship('operator', 'nama_operator')
                ->searchable()
                ->preload(),

            Tables\Filters\SelectFilter::make('proses_printing')
                ->label('Proses Printing')
                ->options(fn () => \App\Models\MasterProsesProduksi::optionsFor(\App\Models\MasterProsesProduksi::STASIUN_PRINTING))
                ->searchable()
                ->query(function (\Illuminate\Database\Eloquent\Builder $query, array $data): \Illuminate\Database\Eloquent\Builder {
                    $val = $data['value'] ?? null;
                    if (! $val) {
                        return $query;
                    }

                    return $query->where(function ($q) use ($val) {
                        $q->whereJsonContains('proses_list', $val)
                            ->orWhere('proses_printing', 'like', "%{$val}%");
                    });
                }),

            Tables\Filters\SelectFilter::make('status_laporan')
                ->label('Status Laporan')
                ->options([
                    'parsial' => 'Parsial',
                    'selesai' => 'Selesai',
                ]),

            Tables\Filters\SelectFilter::make('shift')
                ->label('Shift')
                ->options(DailyProductionReportService::shiftOptions()),

            Tables\Filters\SelectFilter::make('note_waste')
                ->label('Note Waste')
                ->options(fn () => \App\Models\ErrorProduction::orderBy('kode_error')->pluck('nama_error', 'id'))
                ->searchable()
                ->preload()
                ->query(function (\Illuminate\Database\Eloquent\Builder $query, array $data): \Illuminate\Database\Eloquent\Builder {
                    $val = $data['value'] ?? null;
                    if (! $val) {
                        return $query;
                    }

                    return $query->where(function ($q) use ($val) {
                        $q->where('error_production_id', $val)
                            ->orWhereHas('wastes', fn ($wq) => $wq->where('error_production_id', $val));
                    });
                }),

            Tables\Filters\Filter::make('tanggal_entri')
                ->label('Rentang Tanggal Entri')
                ->form([
                    Forms\Components\DatePicker::make('dari_tanggal')->label('Dari Tanggal'),
                    Forms\Components\DatePicker::make('sampai_tanggal')->label('Sampai Tanggal'),
                ])
                ->query(function (\Illuminate\Database\Eloquent\Builder $query, array $data): \Illuminate\Database\Eloquent\Builder {
                    return $query
                        ->when($data['dari_tanggal'] ?? null, fn ($q, $d) => $q->whereDate('tanggal_entri', '>=', $d))
                        ->when($data['sampai_tanggal'] ?? null, fn ($q, $d) => $q->whereDate('tanggal_entri', '<=', $d));
                }),
        ])
        ->actions([
            Tables\Actions\Action::make('lanjut_input')
                ->label('Lanjut Input')
                ->icon('heroicon-o-plus-circle')
                ->color('primary')
                ->visible(fn (Printing $record): bool => $record->status_laporan === 'parsial'
                    && $record->spk !== null
                    && ! $record->spk->printings->contains('status_laporan', 'selesai'))
                ->url(fn (Printing $record): string => static::getUrl('create', ['spk_id' => $record->spk_id])),
            Tables\Actions\EditAction::make(),
            Tables\Actions\DeleteAction::make(),
        ])
        ->bulkActions([
            Tables\Actions\BulkActionGroup::make([
                Tables\Actions\DeleteBulkAction::make(),
            ]),
        ]);
}

    public static function getEloquentQuery(): \Illuminate\Database\Eloquent\Builder
    {
        return parent::getEloquentQuery()->with([
            'spk.printings',
            'mesin',
            'operator',
            'errorProduction',
            'wastes.errorProduction',
        ]);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPrintings::route('/'),
            'create' => Pages\CreatePrinting::route('/create'),
            'edit' => Pages\EditPrinting::route('/{record}/edit'),
        ];
    }
}