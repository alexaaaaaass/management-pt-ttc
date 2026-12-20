<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinishGoodStock extends Model
{
    protected $fillable = [
        'finish_good_item_id',
        'tax_type',
        'on_hand',
        'reserved',
        'blocked',
    ];

    protected $attributes = [
        'tax_type' => \App\Support\TaxType::PPN,
    ];

    public function scopeTaxType($query, string $taxType)
    {
        return $query->where('tax_type', \App\Support\TaxType::assertValid($taxType));
    }

    protected $casts = [
        'on_hand'  => 'float',
        'reserved' => 'float',
        'blocked'  => 'float',
    ];

    public function finishGoodItem()
    {
        return $this->belongsTo(FinishGoodItem::class, 'finish_good_item_id');
    }

    public function movements()
    {
        return $this->hasMany(
            FinishGoodMovement::class,
            'finish_good_item_id',
            'finish_good_item_id'
        );
    }

    public function getAvailableAttribute(): float
    {
        return max(0.0, (float) $this->on_hand - (float) ($this->reserved ?? 0));
    }
}

