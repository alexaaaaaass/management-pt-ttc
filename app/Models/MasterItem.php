<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MasterItem extends Model
{
    protected $table = 'master_items';

   protected $fillable = [
    'kode_master_item',
    'nama_master_item',
    'min_stock',
    'min_order',

    'qty',
    'panjang',
    'lebar',
    'tinggi',
    'berat',
    'harga_standar',

    'satuan_id',
    'category_item_id',
    'type_item_id'
];

    protected $casts = [
        'harga_standar' => 'float',
    ];

    protected ?float $cachedLatestPoPrice = null;
    protected bool $hasLoadedLatestPoPrice = false;

    public function purchaseOrderItems()
    {
        return $this->hasMany(PurchaseOrderItem::class, 'item_id');
    }

    public function getLatestPoPriceAttribute(): float
    {
        if ($this->hasLoadedLatestPoPrice) {
            return (float) ($this->cachedLatestPoPrice ?? 0.0);
        }

        $latestPrice = PurchaseOrderItem::query()
            ->where('item_id', $this->id)
            ->where('price', '>', 0)
            ->whereHas('purchaseOrder', function ($query) {
                $query->where(function ($q) {
                    $q->whereNull('status')
                        ->orWhereNotIn('status', ['cancelled', 'CANCELLED', 'batal', 'BATAL', 'rejected', 'REJECTED']);
                });
            })
            ->latest('id')
            ->value('price');

        $this->cachedLatestPoPrice = $latestPrice !== null ? (float) $latestPrice : 0.0;
        $this->hasLoadedLatestPoPrice = true;

        return $this->cachedLatestPoPrice;
    }

    public function getResolvedHppPriceAttribute(): float
    {
        $standard = (float) ($this->harga_standar ?? 0);
        if ($standard > 0) {
            return $standard;
        }

        return $this->latest_po_price;
    }

    public function getHppPriceSourceAttribute(): string
    {
        if ((float) ($this->harga_standar ?? 0) > 0) {
            return 'standar';
        }

        if ($this->latest_po_price > 0) {
            return 'po_terakhir';
        }

        return 'kosong';
    }

    public function satuan()
    {
        return $this->belongsTo(MasterSatuan::class, 'satuan_id');
    }

    public function imrPrintingItems()
    {
        return $this->hasMany(
            ImrPrintingItem::class,
            'item_id'
        );
    }

    public function kategori()
    {
        return $this->belongsTo(CategoryItem::class, 'category_item_id');
    }

    public function typeItem()
    {
        return $this->belongsTo(TypeItem::class, 'type_item_id');
    }
    public function salesOrders()
    {
        return $this->morphMany(SalesOrder::class, 'itemable');
    }
    public function stock()
    {
        return $this->hasOne(MaterialStock::class, 'item_id')
            ->orderByRaw("CASE WHEN tax_type = 'PPN' THEN 0 ELSE 1 END");
    }

    public function stocks()
    {
        return $this->hasMany(MaterialStock::class, 'item_id');
    }

    public function stockPpn()
    {
        return $this->hasOne(MaterialStock::class, 'item_id')->where('tax_type', \App\Support\TaxType::PPN);
    }

    public function stockNonPpn()
    {
        return $this->hasOne(MaterialStock::class, 'item_id')->where('tax_type', \App\Support\TaxType::NON_PPN);
    }

    public function getStockForTaxType(string $taxType): ?MaterialStock
    {
        $normalized = \App\Support\TaxType::assertValid($taxType);
        if ($this->relationLoaded('stocks')) {
            return $this->stocks->firstWhere('tax_type', $normalized);
        }

        return $this->stocks()->where('tax_type', $normalized)->first();
    }

    public function movements()
    {
        return $this->hasMany(
            MaterialMovement::class,
            'item_id'
        );
    }

    public function materialPlate()
    {
        return $this->hasOne(
            MasterMaterialPlate::class,
            'master_item_id'
        );
    }
}