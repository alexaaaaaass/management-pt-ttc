<?php

namespace App\Filament\Admin\Resources\SubcountInResource\Pages;

use App\Filament\Admin\Resources\SubcountInResource;
use App\Services\Subcontract\SubcontractService;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Str;

class EditSubcountIn extends EditRecord
{
    protected static string $resource = SubcountInResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->record->loadMissing([
            'subcountOut.supplier',
            'supplier',
            'items.itemAsal.satuan',
            'items.itemHasil.satuan',
            'items.satuanAsal',
            'items.satuanHasil',
            'items.spk.salesOrder.itemable',
            'items.subcountOut',
        ]);

        $resolvedOut = $this->record->resolved_subcount_out;
        $data['subcount_out_id'] = $data['subcount_out_id'] ?? $resolvedOut?->id;
        $data['supplier_id'] = $data['supplier_id'] ?? $this->record->resolved_supplier?->id;

        $keyedItems = [];
        foreach ($this->record->items as $item) {
            $arr = $item->toArray();
            $arr['nama_item_asal'] = $item->itemAsal?->nama_master_item
                ?? ($item->spk?->salesOrder?->itemable?->nama_barang
                    ?? $item->spk?->salesOrder?->product_name
                    ?? $item->spk?->no_spk
                    ?? '-');
            $arr['qty_asal_dipakai'] = $item->effective_qty_asal_dipakai;
            $arr['qty_waste'] = (float) ($item->qty_waste ?? 0);
            $arr['satuan_asal_id'] = $item->satuan_asal_id ?? $item->itemAsal?->satuan_id;
            $arr['satuan_asal_label'] = $item->satuanAsal?->nama_satuan ?? $item->itemAsal?->satuan?->nama_satuan ?? 'Unit';
            $arr['satuan_hasil_id'] = $item->satuan_hasil_id ?? $item->itemHasil?->satuan_id ?? $arr['satuan_asal_id'];
            $arr['satuan_hasil_label'] = $item->satuanHasil?->nama_satuan ?? $item->itemHasil?->satuan?->nama_satuan ?? $arr['satuan_asal_label'];
            $keyedItems[(string) Str::uuid()] = $arr;
        }
        $data['items'] = $keyedItems;

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->hidden(fn ($record) => ! app(SubcontractService::class)->canDeleteSubcountIn($record))
                ->using(fn ($record) => app(SubcontractService::class)->deleteSubcountIn($record)),
        ];
    }
}
