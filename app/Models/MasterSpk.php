<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class MasterSpk extends Model
{
    protected $table = 'master_spk';

   protected $fillable = [
    'no_spk',
    'kode_ik',
    'sales_order_id',
    'tax_type',
    'production_plan',
    'status',
    'tanggal_estimasi_selesai',
    'tanggal_po',

    // 🔥 tambahan
    'up_satu',
    'up_dua',
    'up_tiga',
    'ukuran_potong',
    'ukuran_cetak',
    'spesifikasi_kertas',
];

    // 🔥 RELASI LENGKAP STASIUN PRODUKSI
    public function salesOrder()
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function getResolvedTaxTypeAttribute(): string
    {
        if (! empty($this->attributes['tax_type'])) {
            return \App\Support\TaxType::normalize($this->attributes['tax_type']);
        }

        if ($this->sales_order_id) {
            return $this->salesOrder?->resolved_tax_type ?? \App\Support\TaxType::DEFAULT;
        }

        return \App\Support\TaxType::DEFAULT;
    }

    public function pracetaks()
    {
        return $this->hasMany(PracetakProcess::class, 'spk_id');
    }

    public function diemakings()
    {
        return $this->hasMany(DieMaking::class, 'spk_id');
    }

    public function printings()
    {
        return $this->hasMany(Printing::class, 'spk_id');
    }

    public function finishings()
    {
        return $this->hasMany(MasterFinishing::class, 'spk_id');
    }

    public function packagings()
    {
        return $this->hasMany(Packaging::class, 'spk_id');
    }

    public function suratJalans()
    {
        return $this->hasMany(SuratJalan::class, 'spk_id');
    }

    public function subcountOutItems()
    {
        return $this->hasMany(SubcountOutItem::class, 'spk_id');
    }

    public function subcountInItems()
    {
        return $this->hasMany(SubcountInItem::class, 'spk_id');
    }

    public function scopeSubcount($query)
    {
        return $query->where(function ($q) {
            $q->whereRaw('UPPER(COALESCE(production_plan, "")) LIKE ?', ['%SUBCOUNT%'])
                ->orWhereRaw('UPPER(COALESCE(production_plan, "")) LIKE ?', ['%MAKLON%'])
                ->orWhereHas('subcountOutItems');
        });
    }

    public function getIsSubcountAttribute(): bool
    {
        if ($this->relationLoaded('subcountOutItems') ? $this->subcountOutItems->isNotEmpty() : $this->subcountOutItems()->exists()) {
            return true;
        }

        $plan = strtoupper((string) ($this->production_plan ?? ''));
        return str_contains($plan, 'SUBCOUNT') || str_contains($plan, 'MAKLON');
    }

    public function getExecutionModeAttribute(): string
    {
        if ($this->is_subcount) {
            return 'SUBCOUNT / MAKLON';
        }

        return 'PRODUKSI INTERNAL';
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS & HITUNGAN STOK
    |--------------------------------------------------------------------------
    */

    public function getOrderQtyAttribute(): int
    {
        if (! $this->salesOrder) {
            return 0;
        }

        if ($this->salesOrder->fulfillment_type === 'PARTIAL_STOCK' && (float) ($this->salesOrder->qty_to_produce ?? 0) > 0) {
            return (int) $this->salesOrder->qty_to_produce;
        }

        return (int) ($this->salesOrder->qty ?? 0);
    }

    public function getTotalGoodPackedAttribute(): int
    {
        $packed = (int) $this->packagings()
            ->where('jenis_transfer', '!=', 'blokir')
            ->sum('grand_total');

        $subcountReceived = (int) $this->subcountInItems()
            ->where('tipe_hasil', 'finish_good')
            ->sum('qty_diterima');

        return $packed + $subcountReceived;
    }

    public function getTotalBlockedPackedAttribute(): int
    {
        return (int) $this->packagings()
            ->where('jenis_transfer', 'blokir')
            ->sum('grand_total');
    }

    public function getTotalFinishingGoodAttribute(): int
    {
        if ($this->relationLoaded('finishings')) {
            return (int) $this->finishings->sum('hasil_baik');
        }

        return (int) $this->finishings()->sum('hasil_baik');
    }

    public function getUnpackedFinishingQtyAttribute(): int
    {
        return max(0, $this->total_finishing_good - $this->total_good_packed);
    }

    public function getBufferExcessQtyAttribute(): int
    {
        return max(0, $this->total_good_packed - $this->order_qty);
    }

    public function getTotalShippedAttribute(): int
    {
        return (int) $this->suratJalans()->sum('qty_pengiriman');
    }

    public function getOnHandStockAttribute(): int
    {
        return max(0, $this->total_good_packed - $this->total_shipped);
    }

    public function getCompletionRateAttribute(): float
    {
        $orderQty = $this->order_qty;
        if ($orderQty <= 0) {
            return 0.0;
        }

        return round(min(100.0, ($this->total_good_packed / $orderQty) * 100), 1);
    }

    public function getProductionProgressAttribute(): array
    {
        return app(\App\Services\Production\ProductionService::class)->getProductionProgress($this);
    }

    // 🔥 MODEL HOOKS & VALIDASI PROTEKSI
    protected static function booted()
    {
        static::creating(function ($model) {
            if (empty($model->no_spk)) {
                $model->no_spk = app(\App\Services\Production\ProductionService::class)->generateNoSpk($model->kode_ik ?: '01');
            }

            if ($model->sales_order_id) {
                $so = SalesOrder::with(['orderConfirmation', 'customer'])->find($model->sales_order_id);
                if ($so) {
                    if (empty($model->tanggal_po)) {
                        $model->tanggal_po = $so->tanggal_po;
                    }
                    $model->tax_type = $so->resolved_tax_type;
                }
            } else {
                $model->tax_type = \App\Support\TaxType::normalize($model->tax_type);
            }
        });

        static::deleting(function (MasterSpk $spk) {
            if ($spk->suratJalans()->exists()) {
                throw new \Exception("SPK {$spk->no_spk} tidak dapat dihapus karena sudah memiliki riwayat Surat Jalan.");
            }
            if ($spk->packagings()->exists()) {
                throw new \Exception("SPK {$spk->no_spk} tidak dapat dihapus karena sudah ada hasil produksi packaging.");
            }
            if ($spk->finishings()->exists() || $spk->diemakings()->exists() || $spk->printings()->exists() || $spk->pracetaks()->exists()) {
                throw new \Exception("SPK {$spk->no_spk} tidak dapat dihapus karena sudah masuk antrean proses kerja lantai pabrik.");
            }
        });
    }

    
}