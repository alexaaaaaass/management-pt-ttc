<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\PotTunjanganResource\Pages;
use App\Models\PotTunjangan;
use App\Support\Filament\HrTableFilters;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PotTunjanganResource extends Resource
{
    protected static ?string $model = PotTunjangan::class;
    protected static ?string $navigationGroup = 'HRD';
    protected static ?int $navigationSort = 5;
    protected static bool $shouldRegisterNavigation = false;
    protected static ?string $navigationIcon = 'heroicon-o-scissors';

    public static function getNavigationLabel(): string
    {
        return 'Potongan Tunjangan';
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Select::make('karyawan_id')
                    ->label('Karyawan')
                    ->relationship('karyawan', 'nama')
                    ->searchable()
                    ->preload()
                    ->required(),

                TextInput::make('periode_payroll')
                    ->label('Periode Payroll (YYYY-MM)')
                    ->default(now()->format('Y-m'))
                    ->placeholder('Contoh: 2026-10')
                    ->required(),

                TextInput::make('potongan_jabatan')
                    ->label('Potongan Tunjangan Jabatan')
                    ->prefix('Rp')
                    ->currencyMask(0)
                    ->default(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, callable $get, callable $set) => self::hitungTotal($get, $set))
                    ->required(),

                TextInput::make('potongan_kompetensi')
                    ->label('Potongan Kompetensi')
                    ->prefix('Rp')
                    ->currencyMask(0)
                    ->default(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, callable $get, callable $set) => self::hitungTotal($get, $set))
                    ->required(),

                TextInput::make('potongan_intensif')
                    ->label('Potongan Intensif')
                    ->prefix('Rp')
                    ->currencyMask(0)
                    ->default(0)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn ($state, callable $get, callable $set) => self::hitungTotal($get, $set))
                    ->required(),

                TextInput::make('total_potongan')
                    ->label('Total Potongan')
                    ->prefix('Rp')
                    ->currencyMask(0)
                    ->disabled()
                    ->dehydrated()
                    ->default(0),

                Textarea::make('keterangan')
                    ->label('Keterangan / Alasan Potongan')
                    ->rows(3)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function hitungTotal($get, $set): void
    {
        $jabatan = \App\Support\MoneyHelper::clean($get('potongan_jabatan')) ?? 0;
        $kompetensi = \App\Support\MoneyHelper::clean($get('potongan_kompetensi')) ?? 0;
        $intensif = \App\Support\MoneyHelper::clean($get('potongan_intensif')) ?? 0;

        $set('total_potongan', \App\Support\MoneyHelper::format(round($jabatan + $kompetensi + $intensif, 2), 0));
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

                TextColumn::make('periode_payroll')
                    ->label('Periode')
                    ->badge(),

                TextColumn::make('potongan_jabatan')
                    ->label('Pot. Jabatan')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->alignRight(),

                TextColumn::make('potongan_kompetensi')
                    ->label('Pot. Kompetensi')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->alignRight(),

                TextColumn::make('potongan_intensif')
                    ->label('Pot. Intensif')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->alignRight(),

                TextColumn::make('total_potongan')
                    ->label('Total Potongan')
                    ->formatStateUsing(fn ($state) => 'Rp ' . number_format((float) $state, 0, ',', '.'))
                    ->alignRight()
                    ->weight('bold')
                    ->color('danger'),

                TextColumn::make('keterangan')
                    ->label('Keterangan')
                    ->limit(30),
            ])
            ->defaultSort('id', 'desc')
            ->filters([
                HrTableFilters::stringPeriodFilter('periode_payroll', 'rentang_periode', 'Periode Payroll'),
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
            'index'  => Pages\ListPotTunjangans::route('/'),
            'create' => Pages\CreatePotTunjangan::route('/create'),
            'edit'   => Pages\EditPotTunjangan::route('/{record}/edit'),
        ];
    }
}