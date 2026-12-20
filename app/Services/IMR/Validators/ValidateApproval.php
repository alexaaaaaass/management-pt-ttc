<?php

namespace App\Services\IMR\Validators;

use App\Models\ImrPrinting;
use App\Models\MaterialStock;
use App\Support\TaxType;
use Illuminate\Validation\ValidationException;

class ValidateApproval
{
    public function handle(ImrPrinting $imr, array $data): void
    {
        $imr->loadMissing('spk.salesOrder');
        $taxType = $imr->resolved_tax_type;
        $taxLabel = TaxType::label($taxType);
        $otherTax = $taxType === TaxType::PPN ? TaxType::NON_PPN : TaxType::PPN;
        $otherLabel = TaxType::label($otherTax);

        foreach ($imr->items as $index => $item) {
            $qtyApproved = (float) ($data['items'][$index]['qty_approved'] ?? 0);

            if ($qtyApproved < 0) {
                throw ValidationException::withMessages([
                    "items.$index.qty_approved" => 'Qty approve tidak boleh minus.',
                ]);
            }

            if ($qtyApproved > (float) $item->qty_request) {
                throw ValidationException::withMessages([
                    "items.$index.qty_approved" => 'Qty approve melebihi qty request.',
                ]);
            }

            if ($qtyApproved <= 0) {
                continue;
            }

            $stock = MaterialStock::where('item_id', $item->item_id)
                ->where('tax_type', $taxType)
                ->lockForUpdate()
                ->first();

            $namaItem = $item->item?->nama_master_item ?? "Item #{$item->item_id}";
            $otherAvailable = (float) optional(
                MaterialStock::where('item_id', $item->item_id)->where('tax_type', $otherTax)->first()
            )->available;
            $hint = $otherAvailable > 0
                ? " (Stok {$otherLabel}: {$otherAvailable} — tidak dapat digunakan untuk SPK {$taxLabel})"
                : '';

            if (! $stock) {
                throw ValidationException::withMessages([
                    'stock' => "Stok {$taxLabel} untuk {$namaItem} belum tersedia di gudang{$hint}.",
                ]);
            }

            if ((float) $stock->available < $qtyApproved) {
                throw ValidationException::withMessages([
                    'stock' => "Stok {$taxLabel} {$namaItem} hanya tersedia {$stock->available} (butuh {$qtyApproved}){$hint}.",
                ]);
            }
        }
    }
}
