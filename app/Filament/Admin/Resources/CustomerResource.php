<?php

namespace App\Filament\Admin\Resources;

use App\Filament\Admin\Resources\CustomerResource\Pages;
use App\Models\Customer;
use App\Support\TaxType;
use Filament\Forms\Components\Select;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Tables\Columns\TextColumn;


class CustomerResource extends Resource
{
    protected static ?string $navigationGroup = 'Marketing';
    protected static ?int $navigationSort = 1;
    protected static ?string $model = Customer::class;
    protected static ?string $navigationIcon = 'heroicon-o-users';

 public static function form(Form $form): Form
{
    return $form
        ->schema([
            TextInput::make('kode_customer')
                ->required()
                ->unique(ignoreRecord: true),

            TextInput::make('nama_customer')
                ->required(),

            Textarea::make('alamat_lengkap')
                ->required()
                ->columnSpanFull(),

            Textarea::make('alamat_kedua')
                ->columnSpanFull(),

            Textarea::make('alamat_ketiga')
                ->columnSpanFull(),

            TextInput::make('kode_group')
                ->required(),

            TextInput::make('nama_group')
                ->required(),

            TextInput::make('nama_pic') // field baru
                ->label('Nama PIC')
                ->required(),

            Select::make('default_tax_type')
                ->label('Default Status Pajak (PPN / Non-PPN)')
                ->options(TaxType::options())
                ->default(TaxType::PPN)
                ->native(false)
                ->required()
                ->helperText('Otomatis menjadi default pada Order Confirmation & Sales Order customer ini.'),
        ])
        ->columns(2);
}

public static function getNavigationLabel(): string
{
    return 'Customer';
}
   public static function table(Table $table): Table
{
    return $table
        ->columns([
            TextColumn::make('kode_customer')
                ->searchable(),

            TextColumn::make('nama_customer')
                ->searchable()
                ->sortable(),

            TextColumn::make('nama_group')
                ->label('Group'),

            TextColumn::make('default_tax_type')
                ->label('Default Pajak')
                ->badge()
                ->formatStateUsing(fn (?string $state): string => TaxType::label($state))
                ->color(fn (?string $state): string => TaxType::badgeColor($state)),

            TextColumn::make('alamat_lengkap')
                ->limit(40),
        ])
        ->filters([
            Tables\Filters\SelectFilter::make('default_tax_type')
                ->label('Status Pajak')
                ->options(TaxType::shortOptions()),
        ])
        ->actions([
            Tables\Actions\ActionGroup::make([
                Tables\Actions\EditAction::make(),
                Tables\Actions\DeleteAction::make(),
            ])
                ->label('Aksi')
                ->icon('heroicon-m-ellipsis-vertical')
                ->size('sm')
                ->color('primary')
                ->button()
                ->dropdownPlacement('bottom-end'),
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
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}