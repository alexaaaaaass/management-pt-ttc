<?php

namespace App\Services\Inventory;

use App\Models\MaterialMovement;
use App\Support\TaxType;

class RecordMaterialMovement
{
    public static function record(
        int $itemId,
        string $movementType,
        float $qty,
        float $before,
        float $after,
        ?string $remarks = null,
        ?string $referenceType = null,
        ?int $referenceId = null,
        string $taxType = TaxType::PPN
    ): MaterialMovement {
        return MaterialMovement::create([
            'item_id'        => $itemId,
            'tax_type'       => TaxType::assertValid($taxType),
            'created_by'     => auth()->id(),
            'reference_type' => $referenceType ?: 'MANUAL',
            'reference_id'   => $referenceId,
            'movement_type'  => strtoupper($movementType),
            'qty'            => $qty,
            'stock_before'   => $before,
            'stock_after'    => $after,
            'remarks'        => $remarks,
        ]);
    }
}
