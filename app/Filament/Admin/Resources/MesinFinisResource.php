<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Concerns\MachineCostingFormSchema;
use App\Filament\Admin\Resources\MesinFinisResource\Pages;
use App\Models\MesinFinis;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;

class MesinFinisResource extends Resource
{
    protected static ?string $model = MesinFinis::class;

    protected static ?string $navigationGroup = 'Finishing';

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Mesin Finish';

    protected static ?string $modelLabel = 'Mesin Finish';
    protected static ?int $navigationSort = 4;

    protected static ?string $pluralModelLabel = 'Mesin Finish';

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Identitas Mesin Finishing')
                    ->schema([
                        Forms\Components\TextInput::make('nama_mesin')
                            ->label('Nama Mesin')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\Select::make('jenis_mesin')
                            ->label('Jenis Mesin')
                            ->options([
                                'manual' => 'Manual',
                                'semi_otomatis' => 'Semi Otomatis',
                                'otomatis' => 'Otomatis',
                            ])
                            ->searchable()
                            ->required(),

                        Forms\Components\TextInput::make('kapasitas')
                            ->label('Kapasitas')
                            ->numeric()
                            ->required(),

                        Forms\Components\TextInput::make('proses')
                            ->label('Proses')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\Select::make('status')
                            ->label('Status')
                            ->options([
                                '1' => 'Aktif',
                                '2' => 'Maintenance',
                                '0' => 'Non Aktif',
                            ])
                            ->default('1')
                            ->required(),
                    ])
                    ->columns(2),

                ...MachineCostingFormSchema::formSections('pcs/jam', 'Contoh: 20000'),
            ])
            ->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('nama_mesin')
                    ->label('Nama Mesin')
                    ->searchable()
                    ->sortable(),

                Tables\Columns\TextColumn::make('jenis_mesin')
                    ->label('Jenis Mesin')
                    ->badge()
                    ->sortable(),

                Tables\Columns\TextColumn::make('kapasitas')
                    ->label('Kapasitas')
                    ->sortable(),

                Tables\Columns\TextColumn::make('proses')
                    ->label('Proses')
                    ->searchable(),

                ...MachineCostingFormSchema::tableColumns(),

                Tables\Columns\TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn ($state): string => match ((string) $state) {
                        '1', 'aktif' => 'Aktif',
                        '2', 'maintenance' => 'Maintenance',
                        default => 'Non Aktif',
                    })
                    ->color(fn ($state): string => match ((string) $state) {
                        '1', 'aktif' => 'success',
                        '2', 'maintenance' => 'warning',
                        default => 'danger',
                    }),
            ])
            ->filters([
                //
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

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMesinFinis::route('/'),
            'create' => Pages\CreateMesinFinis::route('/create'),
            'edit' => Pages\EditMesinFinis::route('/{record}/edit'),
        ];
    }
}