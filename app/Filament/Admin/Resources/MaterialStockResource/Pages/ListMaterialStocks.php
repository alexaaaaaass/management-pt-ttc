<?php

namespace App\Filament\Admin\Resources\MaterialStockResource\Pages;

use App\Filament\Admin\Resources\MaterialStockResource;
use App\Filament\Admin\Widgets\StockMinimumAlertWidget;
use App\Models\MaterialStock;
use App\Support\TaxType;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListMaterialStocks extends ListRecords
{
    protected static string $resource = MaterialStockResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->badge(fn () => MaterialStock::count()),
            'ppn' => Tab::make('Stok PPN')
                ->badge(fn () => MaterialStock::where('tax_type', TaxType::PPN)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('tax_type', TaxType::PPN)),
            'non_ppn' => Tab::make('Stok NPN')
                ->badge(fn () => MaterialStock::where('tax_type', TaxType::NON_PPN)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('tax_type', TaxType::NON_PPN)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('Update IMR')
                ->icon('heroicon-o-plus-circle')
                ->color('success'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            StockMinimumAlertWidget::class,
        ];
    }
}