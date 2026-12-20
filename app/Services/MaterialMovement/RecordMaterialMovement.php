<?php

namespace App\Services\MaterialMovement;

use App\Models\MaterialMovement;
use App\Support\TaxType;

class RecordMaterialMovement
{
    public function handle(array $data): MaterialMovement
    {
        return MaterialMovement::create([
            'item_id'        => $data['item_id'],
            'tax_type'       => TaxType::normalize($data['tax_type'] ?? null),
            'created_by'     => $data['created_by'] ?? $data['user_id'] ?? auth()->id(),
            'reference_type' => $data['reference_type'],
            'reference_id'   => $data['reference_id'],
            'movement_type'  => strtoupper($data['movement_type']),
            'qty'            => (float) $data['qty'],
            'stock_before'   => (float) ($data['stock_before'] ?? 0),
            'stock_after'    => (float) ($data['stock_after'] ?? 0),
            'remarks'        => $data['remarks'] ?? null,
        ]);
    }
}
