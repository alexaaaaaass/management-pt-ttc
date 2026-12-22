<?php

namespace App\Filament\Admin\Resources\MasterSupplierResource\Pages;

use App\Filament\Admin\Resources\MasterSupplierResource;
use App\Models\MasterSupplier;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;

class ListMasterSuppliers extends ListRecords
{
    protected static string $resource = MasterSupplierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make()
                ->label('+ Tambah Supplier / Vendor'),
        ];
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Semua')
                ->badge(fn (): int => MasterSupplier::count()),

            'material' => Tab::make('Supplier Material')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('kategori_vendor', MasterSupplier::KATEGORI_MATERIAL))
                ->badge(fn (): int => MasterSupplier::where('kategori_vendor', MasterSupplier::KATEGORI_MATERIAL)->count()),

            'jasa' => Tab::make('Vendor Barang & Jasa')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('kategori_vendor', MasterSupplier::KATEGORI_JASA))
                ->badge(fn (): int => MasterSupplier::where('kategori_vendor', MasterSupplier::KATEGORI_JASA)->count()),

            'subcount' => Tab::make('Subcount')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('kategori_vendor', MasterSupplier::KATEGORI_SUBCOUNT))
                ->badge(fn (): int => MasterSupplier::where('kategori_vendor', MasterSupplier::KATEGORI_SUBCOUNT)->count()),

            'hybrid' => Tab::make('Hybrid')
                ->modifyQueryUsing(fn (Builder $query) => $query->where('kategori_vendor', MasterSupplier::KATEGORI_HYBRID))
                ->badge(fn (): int => MasterSupplier::where('kategori_vendor', MasterSupplier::KATEGORI_HYBRID)->count()),
        ];
    }
}
