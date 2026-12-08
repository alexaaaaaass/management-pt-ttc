<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SubcountInItem extends Model
{
    protected $fillable = [
        'subcount_in_id',
        'subcount_out_id',
        'tipe_hasil',
        'spk_id',
        'item_asal_id',
        'item_hasil_id',
        'finish_good_item_id',
        'qty_dikirim',
        'qty_asal_dipakai',
        'satuan_asal_id',
        'qty_diterima',
        'qty_waste',
        'satuan_hasil_id',
        'keterangan',
    ];

    protected $casts = [
        'qty_dikirim'      => 'float',
        'qty_asal_dipakai' => 'float',
        'qty_diterima'     => 'float',
        'qty_waste'        => 'float',
    ];

    /**
     * Qty bahan asal (dalam satuan asal) yang dianggap terpakai/selesai dari Subcount Out.
     * Fallback ke qty_diterima untuk data historis lama agar 100% backward-compatible.
     */
    public function getEffectiveQtyAsalDipakaiAttribute(): float
    {
        $consumed = (float) ($this->qty_asal_dipakai ?? 0);

        return $consumed > 0 ? $consumed : (float) ($this->qty_diterima ?? 0);
    }

    public function subcountIn()
    {
        return $this->belongsTo(SubcountIn::class);
    }

    public function subcountOut()
    {
        return $this->belongsTo(SubcountOut::class);
    }

    public function spk()
    {
        return $this->belongsTo(MasterSpk::class, 'spk_id');
    }

    public function finishGoodItem()
    {
        return $this->belongsTo(FinishGoodItem::class, 'finish_good_item_id');
    }

    public function itemAsal()
    {
        return $this->belongsTo(
            MasterItem::class,
            'item_asal_id'
        );
    }

    public function itemHasil()
    {
        return $this->belongsTo(
            MasterItem::class,
            'item_hasil_id'
        );
    }

    public function satuanAsal()
    {
        return $this->belongsTo(MasterSatuan::class, 'satuan_asal_id');
    }

    public function satuanHasil()
    {
        return $this->belongsTo(MasterSatuan::class, 'satuan_hasil_id');
    }
}