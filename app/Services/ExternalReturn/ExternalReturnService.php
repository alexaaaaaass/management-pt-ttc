<?php

namespace App\Services\ExternalReturn;

use App\Models\ExternalReturn;
use App\Models\MasterMaterialPlate;
use App\Services\Inventory\StockService;
use App\Services\Pracetak\PracetakStockService;
use App\Support\TaxType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class ExternalReturnService
{
    public function approve(ExternalReturn $return): void
    {
        DB::transaction(function () use ($return) {
            if ($return->status !== 'draft') {
                return;
            }

            $return->loadMissing([
                'penerimaanBarang.purchaseOrder',
                'items.penerimaanBarangItem.purchaseOrderItem.purchaseOrder',
                'items.penerimaanBarangItem.purchaseOrderItem.item',
            ]);

            $stockService = app(StockService::class);
            $pracetakService = app(PracetakStockService::class);

            foreach ($return->items as $item) {
                if ((float) $item->qty_return <= 0) {
                    continue;
                }

                $pbItem = $item->penerimaanBarangItem;
                if (! $pbItem || ! $pbItem->purchaseOrderItem) {
                    continue;
                }

                $poItem = $pbItem->purchaseOrderItem;
                $taxType = $return->penerimaanBarang?->resolved_tax_type
                    ?? $poItem->purchaseOrder?->resolved_tax_type
                    ?? TaxType::PPN;

                $plate = MasterMaterialPlate::where('master_item_id', $poItem->item_id)->first();
                if ($plate) {
                    $pracetakService->rollbackFromLpb(
                        plate: $plate,
                        reference: $return,
                        qty: (float) $item->qty_return,
                        unitPrice: (float) ($poItem->price ?? 0),
                        supplierId: $poItem->purchaseOrder?->supplier_id ?: $plate->supplier_id,
                        userId: auth()->id(),
                        nomorTransaksi: 'RET-' . ($return->no_return ?: $return->id),
                        catatan: 'Retur Eksternal ke Supplier (' . ($return->no_return ?: ('#' . $return->id)) . ')',
                        jenisTransaksi: 'OUT',
                        taxType: $taxType
                    );
                    continue;
                }

                try {
                    $stockService->decreaseStock(
                        itemId: (int) $poItem->item_id,
                        qty: (float) $item->qty_return,
                        reference: $return,
                        remarks: 'Retur Eksternal ke Supplier (' . ($return->no_return ?: ('#' . $return->id)) . ') [' . TaxType::label($taxType) . ']',
                        taxType: $taxType
                    );
                } catch (InvalidArgumentException $e) {
                    throw ValidationException::withMessages(['stock' => $e->getMessage()]);
                }
            }

            $return->update([
                'status' => 'approved',
            ]);
        });
    }

    public function cancel(ExternalReturn $return): void
    {
        DB::transaction(function () use ($return) {
            if ($return->status !== 'approved') {
                return;
            }

            $return->loadMissing([
                'penerimaanBarang.purchaseOrder',
                'items.penerimaanBarangItem.purchaseOrderItem.purchaseOrder',
            ]);

            $stockService = app(StockService::class);
            $pracetakService = app(PracetakStockService::class);

            foreach ($return->items as $item) {
                $poItem = $item->penerimaanBarangItem?->purchaseOrderItem;
                if (! $poItem || (float) $item->qty_return <= 0) {
                    continue;
                }

                $taxType = $return->penerimaanBarang?->resolved_tax_type
                    ?? $poItem->purchaseOrder?->resolved_tax_type
                    ?? TaxType::PPN;

                $plate = MasterMaterialPlate::where('master_item_id', $poItem->item_id)->first();
                if ($plate) {
                    $pracetakService->receiveFromLpb(
                        plate: $plate,
                        reference: $return,
                        qty: (float) $item->qty_return,
                        unitPrice: (float) ($poItem->price ?? 0),
                        supplierId: $poItem->purchaseOrder?->supplier_id ?: $plate->supplier_id,
                        userId: auth()->id(),
                        nomorTransaksi: 'CXL-RET-' . ($return->no_return ?: $return->id),
                        catatan: 'Batal Retur Eksternal (' . ($return->no_return ?: ('#' . $return->id)) . ')',
                        taxType: $taxType
                    );
                    continue;
                }

                $stockService->increaseStock(
                    itemId: (int) $poItem->item_id,
                    qty: (float) $item->qty_return,
                    reference: $return,
                    remarks: 'Batal Retur Eksternal (' . ($return->no_return ?: ('#' . $return->id)) . ') [' . TaxType::label($taxType) . ']',
                    taxType: $taxType
                );
            }

            $return->update([
                'status' => 'cancel',
            ]);
        });
    }
}
