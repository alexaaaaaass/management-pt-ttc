<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OperasionalPayItem extends Model
{
    use HasFactory;

    protected $table = 'operasional_pay_items';

    protected $fillable = [
        'operasional_pay_id',
        'nama_item',
        'qty',
        'satuan',
        'harga_satuan',
        'subtotal',
        'catatan',
    ];

    protected $casts = [
        'qty'          => 'float',
        'harga_satuan' => 'float',
        'subtotal'     => 'float',
    ];

    protected static function booted(): void
    {
        static::saving(function (OperasionalPayItem $item): void {
            $qty = max(0.0, (float) ($item->qty ?? 0));
            $harga = max(0.0, (float) ($item->harga_satuan ?? 0));
            $item->subtotal = round($qty * $harga, 2);
        });
    }

    public function operasionalPay()
    {
        return $this->belongsTo(OperasionalPay::class, 'operasional_pay_id');
    }
}
