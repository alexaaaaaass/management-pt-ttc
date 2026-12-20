<?php

namespace App\Models;

use App\Services\Subcontract\SubcontractService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SubcountIn extends Model
{
    use HasFactory;

    protected $fillable = [
        'no_subcount',
        'subcount_out_id',
        'supplier_id',
        'tax_type',
        'tanggal_subcount',
        'surat_jalan_pengiriman',
        'admin_produksi',
        'supervisor',
        'admin_mainstore',
        'keterangan',
    ];

    protected $casts = [
        'tanggal_subcount' => 'date',
    ];

    public function subcountOut()
    {
        return $this->belongsTo(SubcountOut::class, 'subcount_out_id');
    }

    public function supplier()
    {
        return $this->belongsTo(MasterSupplier::class, 'supplier_id');
    }

    public function items()
    {
        return $this->hasMany(SubcountInItem::class);
    }

    public function poBilling()
    {
        return $this->hasOne(PoBilling::class, 'subcount_in_id');
    }

    public function getResolvedSubcountOutAttribute(): ?SubcountOut
    {
        return $this->subcountOut ?? $this->items->first()?->subcountOut;
    }

    public function getResolvedSupplierAttribute(): ?MasterSupplier
    {
        return $this->supplier ?? $this->resolved_subcount_out?->supplier;
    }

    public function getResolvedTaxTypeAttribute(): string
    {
        if (! empty($this->attributes['tax_type'])) {
            return \App\Support\TaxType::normalize($this->attributes['tax_type']);
        }

        return $this->resolved_subcount_out?->resolved_tax_type ?? \App\Support\TaxType::DEFAULT;
    }

    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->no_subcount) || $model->no_subcount === 'AUTO') {
                $model->no_subcount = app(SubcontractService::class)->generateSubcountInNumber();
            }

            if ($model->subcount_out_id) {
                $outTax = SubcountOut::where('id', $model->subcount_out_id)->value('tax_type');
                $model->tax_type = \App\Support\TaxType::normalize($outTax ?: $model->tax_type);
            } else {
                $model->tax_type = \App\Support\TaxType::normalize($model->tax_type);
            }
        });

        static::deleting(function (SubcountIn $model) {
            if ($model->poBilling()->exists()) {
                throw new \Exception('Tidak dapat menghapus Subcount In karena sudah memiliki Tagihan Vendor (Billing). Hapus tagihan terlebih dahulu.');
            }
        });
    }
}
