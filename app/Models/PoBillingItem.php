<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PoBillingItem extends Model
{
    protected $fillable = [
        'po_billing_id',
        'item_id',
        'subcount_in_item_id',
        'spk_id',
        'finish_good_item_id',
        'item_name',
        'qty',
        'harga',
        'diskon',
        'subtotal',
    ];

    public function billing()
    {
        return $this->belongsTo(
            PoBilling::class,
            'po_billing_id'
        );
    }

    public function subcountInItem()
    {
        return $this->belongsTo(SubcountInItem::class, 'subcount_in_item_id');
    }

    public function spk()
    {
        return $this->belongsTo(MasterSpk::class, 'spk_id');
    }

    public function finishGoodItem()
    {
        return $this->belongsTo(FinishGoodItem::class, 'finish_good_item_id');
    }
}