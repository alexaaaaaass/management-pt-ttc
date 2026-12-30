<?php

namespace App\Models;

use App\Models\Concerns\HasDigitalApprovals;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class PurchaseOrder extends Model
{
    use HasDigitalApprovals;
      protected $fillable = [
        'no_po',
        'po_type',
        'tax_type',
        'purchase_request_id',
        'supplier_id',
        'po_date',
        'eta',
        'currency',
        'ppn',
        'ongkir',
        'dp',
        'status',
    ];
    
      public function purchaseRequest()
    {
        return $this->belongsTo(PurchaseRequest::class);
    }

    public function supplier()
    {
        return $this->belongsTo(MasterSupplier::class,'supplier_id');
    }

    public function items()
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }
    public function fakturs()
    {
        return $this->hasMany(TransFaktur::class);
    }

    public function penerimaanBarangs()
    {
        return $this->hasMany(PenerimaanBarang::class, 'purchase_order_id');
    }

    public function poBillings()
    {
        return $this->hasMany(PoBilling::class, 'purchase_order_id');
    }

    public function getReceivingProgressAttribute(): array
    {
        return app(\App\Services\PurchaseOrder\PurchaseOrderService::class)->getReceivingProgress($this);
    }

    public function getResolvedTaxTypeAttribute(): string
    {
        if (! empty($this->attributes['tax_type'])) {
            return \App\Support\TaxType::normalize($this->attributes['tax_type']);
        }

        if ($this->purchase_request_id) {
            return $this->purchaseRequest?->resolved_tax_type ?? \App\Support\TaxType::DEFAULT;
        }

        return ((float) ($this->ppn ?? 0)) > 0 ? \App\Support\TaxType::PPN : \App\Support\TaxType::NON_PPN;
    }

    protected static function booted()
    {
        static::creating(function ($po) {
            if (empty($po->no_po)) {
                $po->no_po = app(\App\Services\PurchaseOrder\PurchaseOrderService::class)->generateNoPo($po->po_date);
            }

            if ($po->purchase_request_id && empty($po->tax_type)) {
                $prTax = PurchaseRequest::where('id', $po->purchase_request_id)->value('tax_type');
                $po->tax_type = \App\Support\TaxType::normalize($prTax);
            } else {
                $po->tax_type = \App\Support\TaxType::normalize($po->tax_type);
            }

            if (\App\Support\TaxType::isNonPpn($po->tax_type)) {
                $po->ppn = 0;
            }
        });

        static::updating(function ($po) {
            if (! empty($po->tax_type)) {
                $po->tax_type = \App\Support\TaxType::normalize($po->tax_type);
                if (\App\Support\TaxType::isNonPpn($po->tax_type)) {
                    $po->ppn = 0;
                }
            }
        });

        static::deleting(function ($po) {
            if ($po->poBillings()->exists()) {
                throw new \Exception('Purchase Order tidak dapat dihapus karena sudah memiliki Tagihan Supplier (PO Billing) terkait.');
            }

            if ($po->penerimaanBarangs()->exists()) {
                throw new \Exception('Purchase Order tidak dapat dihapus karena sudah memiliki Penerimaan Barang terkait.');
            }

            if ($po->fakturs()->exists()) {
                throw new \Exception('Purchase Order tidak dapat dihapus karena sudah memiliki Faktur terkait.');
            }
        });
    }
}