<?php

namespace App\Services\InternalReturn;

use App\Models\InternalReturn;
use App\Services\Inventory\StockService;
use App\Support\TaxType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InternalReturnService
{
    public function approve(InternalReturn $return): void
    {
        DB::transaction(function () use ($return) {
            if ($return->status !== 'draft') {
                return;
            }

            $return->loadMissing(['imr.spk.salesOrder', 'items.imrItem.item']);
            $taxType = $return->imr?->resolved_tax_type ?? TaxType::PPN;
            $stockService = app(StockService::class);

            foreach ($return->items as $item) {
                if ((float) $item->qty_return <= 0) {
                    continue;
                }

                $imrItem = $item->imrItem;
                if (! $imrItem) {
                    continue;
                }

                // Validasi: Qty return tidak boleh melebihi qty issued - qty returned
                $available = $imrItem->qty_available_return;
                if ((float) $item->qty_return > $available) {
                    $namaItem = $imrItem->item?->nama_master_item ?? 'Material';
                    throw ValidationException::withMessages([
                        'qty_return' => "Qty return untuk {$namaItem} ({$item->qty_return}) melebihi kuantiti yang tersedia untuk direturn ({$available}).",
                    ]);
                }

                $imrItem->increment('qty_returned', $item->qty_return);

                $itemId = $item->item_id ?: $imrItem->item_id;
                if ($itemId) {
                    $stockService->increaseStock(
                        itemId: (int) $itemId,
                        qty: (float) $item->qty_return,
                        reference: $return,
                        remarks: 'Retur Internal Produksi ' . ($return->no_return ?: ('#' . $return->id)) . ' [' . TaxType::label($taxType) . ']',
                        taxType: $taxType
                    );
                }
            }

            $return->update([
                'status' => 'approved',
            ]);
        });
    }

    public function cancel(InternalReturn $return): void
    {
        DB::transaction(function () use ($return) {
            if ($return->status !== 'approved') {
                return;
            }

            $return->loadMissing(['imr.spk.salesOrder', 'items.imrItem']);
            $taxType = $return->imr?->resolved_tax_type ?? TaxType::PPN;
            $stockService = app(StockService::class);

            foreach ($return->items as $item) {
                if ((float) $item->qty_return <= 0) {
                    continue;
                }

                $imrItem = $item->imrItem;
                if ($imrItem) {
                    $imrItem->decrement('qty_returned', $item->qty_return);
                }

                $itemId = $item->item_id ?: $imrItem?->item_id;
                if ($itemId) {
                    $stockService->decreaseStock(
                        itemId: (int) $itemId,
                        qty: (float) $item->qty_return,
                        reference: $return,
                        remarks: 'Batal Retur Internal Produksi ' . ($return->no_return ?: ('#' . $return->id)) . ' [' . TaxType::label($taxType) . ']',
                        allowNegative: true,
                        taxType: $taxType
                    );
                }
            }

            $return->update([
                'status' => 'cancel',
            ]);
        });
    }
}
