<?php

namespace App\Filament\Admin\Resources\FinishGoodStockResource\Pages;

use App\Filament\Admin\Resources\FinishGoodStockResource;
use App\Models\FinishGoodStock;
use App\Services\Inventory\FinishGoodStockService;
use App\Support\TaxType;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListFinishGoodStocks extends ListRecords
{
    protected static string $resource = FinishGoodStockResource::class;

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->badge(fn () => FinishGoodStock::count()),
            'ppn' => Tab::make('Stok PPN')
                ->badge(fn () => FinishGoodStock::where('tax_type', TaxType::PPN)->count())
                ->badgeColor('info')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('tax_type', TaxType::PPN)),
            'non_ppn' => Tab::make('Stok Non-PPN')
                ->badge(fn () => FinishGoodStock::where('tax_type', TaxType::NON_PPN)->count())
                ->badgeColor('warning')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('tax_type', TaxType::NON_PPN)),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('sync_stock')
                ->label('Sinkronkan Stok Produksi')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->action(function () {
                    $count = app(FinishGoodStockService::class)->syncExistingStock();
                    Notification::make()
                        ->title('Sinkronisasi Stok Selesai')
                        ->body("{$count} item barang jadi telah disinkronkan dengan riwayat Packaging, Subcount In, dan Surat Jalan.")
                        ->success()
                        ->send();
                }),
        ];
    }
}

