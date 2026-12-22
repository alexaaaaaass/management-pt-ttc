<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\BonusKaryawanResource\Pages;
use App\Models\BonusKaryawan;
use App\Support\Filament\HrTableFilters;
use App\Support\Filament\PeriodDatePicker;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BonusKaryawanResource extends Resource
{
    protected static ?string $model = BonusKaryawan::class;
    protected static ?string $navigationGroup = 'HRD';
    protected static ?int $navigationSort = 5;
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationIcon = 'heroicon-o-gift';

    public static function getNavigationLabel(): string
    {
        return 'Bonus Karyawan';
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                TextInput::make('kode_gudang')
                    ->label('Kode Gudang')
                    ->default('TTC')
                    ->required(),

                Select::make('karyawan_id')
                    ->label('Karyawan')
                    ->relationship('karyawan', 'nama')
                    ->searchable()
                    ->preload()
                    ->required(),

                DatePicker::make('tanggal_bonus')
                    ->label('Tanggal Bonus')
                    ->default(now())
                    ->required(),

                PeriodDatePicker::make('periode', 'Periode')
                    ->required(),

                TextInput::make('nilai_bonus')
                    ->label('Nilai Bonus')
                    ->prefix('Rp')
                    ->currencyMask(0)
                    ->required(),

                Textarea::make('keterangan')
                    ->label('Keterangan / Alasan Bonus')
                    ->rows(3)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('karyawan.nama')
                    ->label('Karyawan')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                HrTableFilters::departemenColumn(),

                TextColumn::make('periode')
                    ->label('Periode')
                    ->badge(),

                TextColumn::make('tanggal_bonus')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),

                TextColumn::make('nilai_bonus')
                    ->label('Nilai Bonus')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->alignRight()
                    ->weight('bold')
                    ->color('success')
                    ->sortable(),

                TextColumn::make('kode_gudang')
                    ->label('Gudang'),

                TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->limit(50),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                HrTableFilters::stringPeriodFilter('periode', 'rentang_periode', 'Periode Bonus'),
                HrTableFilters::periodFilter('tanggal_bonus', 'tgl_bonus', 'Tanggal Bonus'),
                HrTableFilters::departemen(),
                Tables\Filters\SelectFilter::make('karyawan_id')
                    ->label('Karyawan')
                    ->relationship('karyawan', 'nama')
                    ->searchable()
                    ->preload(),
            ])
            ->actions([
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
        return parent::getEloquentQuery()->with(['karyawan.departemen']);
    }

    public static function getPages(): array
    {
        return [
            'index'  => Pages\ListBonusKaryawans::route('/'),
            'create' => Pages\CreateBonusKaryawan::route('/create'),
            'edit'   => Pages\EditBonusKaryawan::route('/{record}/edit'),
        ];
    }
}