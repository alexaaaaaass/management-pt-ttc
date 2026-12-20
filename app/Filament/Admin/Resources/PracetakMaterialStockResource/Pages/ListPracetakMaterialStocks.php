<?php

namespace App\Filament\Admin\Resources\PracetakMaterialStockResource\Pages;

use App\Filament\Admin\Resources\PracetakMaterialStockResource;
use App\Models\PracetakMaterialStock;
use App\Support\TaxType;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListPracetakMaterialStocks extends ListRecords
{
    protected static string $resource = PracetakMaterialStockResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->badge(fn () => PracetakMaterialStock::count()),
            'ppn' => Tab::make('Plate PPN')
                ->badge(fn () => PracetakMaterialStock::where('tax_type', TaxType::PPN)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('tax_type', TaxType::PPN)),
            'non_ppn' => Tab::make('Plate Non-PPN')
                ->badge(fn () => PracetakMaterialStock::where('tax_type', TaxType::NON_PPN)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('tax_type', TaxType::NON_PPN)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
