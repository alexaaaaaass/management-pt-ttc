<?php

namespace App\Models;

use App\Models\Concerns\HasDigitalApprovals;
use App\Models\PurchaseRequestItem;
use Illuminate\Database\Eloquent\Model;

class PurchaseRequest extends Model
{
    use HasDigitalApprovals;
protected $fillable = [
    'nomor_pr',
    'departemen_id',
    'tanggal_pr',
    'tax_type',
    'status',
];

public function getResolvedTaxTypeAttribute(): string
{
    return \App\Support\TaxType::normalize($this->attributes['tax_type'] ?? null);
}

public function departemen()
{
    return $this->belongsTo(MasterDepartemen::class,'departemen_id');
}

public function items()
{
    return $this->hasMany(PurchaseRequestItem::class);
}
public function purchaseOrders()
{
return $this->hasMany(PurchaseOrder::class);
}

}