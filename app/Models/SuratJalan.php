<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SuratJalan extends Model
{
    use HasFactory;

    protected $fillable = [

        'kode_surat_jalan',

        'sales_order_id',

        'spk_id',

        'tax_type',

        // Khusus SPK
        'qty_pengiriman',

        'tanggal_surat_jalan',

        'alamat_tujuan',

        'transportasi',

        'no_polisi',

        'driver',

        'pengirim',

        'keterangan',

    ];

    public function salesOrder()
    {
        return $this->belongsTo(
            SalesOrder::class
        )->withTrashed();
    }

    public function spk()
    {
        return $this->belongsTo(
            MasterSpk::class,
            'spk_id'
        );
    }

    public function invoice()
    {
        return $this->hasOne(
            Invoice::class
        );
    }

    public function items()
    {
        return $this->hasMany(
            SuratJalanItem::class
        );
    }

    /*
    |--------------------------------------------------------------------------
    | BOOTED & MODEL HOOKS
    |--------------------------------------------------------------------------
    */
    public function getResolvedTaxTypeAttribute(): string
    {
        if (! empty($this->attributes['tax_type'])) {
            return \App\Support\TaxType::normalize($this->attributes['tax_type']);
        }
        if ($this->spk_id && $this->spk) {
            return $this->spk->resolved_tax_type;
        }
        if ($this->sales_order_id && $this->salesOrder) {
            return $this->salesOrder->resolved_tax_type;
        }

        return \App\Support\TaxType::DEFAULT;
    }

    protected static function booted(): void
    {
        static::creating(function ($model) {
            if (empty($model->kode_surat_jalan)) {
                $tanggal = Carbon::now()->format('Ymd');
                $count = self::whereDate('created_at', today())->count() + 1;

                $model->kode_surat_jalan = 'SJ-' . $tanggal . '-' . str_pad($count, 3, '0', STR_PAD_LEFT);
            }

            if ($model->spk_id) {
                $spk = MasterSpk::with('salesOrder')->find($model->spk_id);
                $model->tax_type = $spk?->resolved_tax_type ?? \App\Support\TaxType::normalize($model->tax_type);
            } elseif ($model->sales_order_id) {
                $so = SalesOrder::withTrashed()->find($model->sales_order_id);
                $model->tax_type = $so?->resolved_tax_type ?? \App\Support\TaxType::normalize($model->tax_type);
            } else {
                $model->tax_type = \App\Support\TaxType::normalize($model->tax_type);
            }
        });

        static::deleting(function (SuratJalan $suratJalan) {
            if ($suratJalan->invoice()->exists()) {
                throw new \Exception('Tidak dapat menghapus Surat Jalan karena sudah memiliki Invoice terkait.');
            }

            // Kembalikan stok material bila Surat Jalan dibatalkan/dihapus sesuai jalur pajak asalnya
            $suratJalan->loadMissing(['items', 'salesOrder', 'spk']);
            $stockService = app(\App\Services\Inventory\StockService::class);
            $taxType = $suratJalan->resolved_tax_type;

            foreach ($suratJalan->items as $item) {
                if ($item->qty_kirim > 0 && $item->master_item_id) {
                    $stockService->increaseStock(
                        itemId: $item->master_item_id,
                        qty: (float) $item->qty_kirim,
                        reference: $suratJalan,
                        remarks: 'Rollback Hapus Surat Jalan - ' . $suratJalan->kode_surat_jalan,
                        taxType: $taxType
                    );
                }
            }

            $suratJalan->items()->delete();
        });
    }
}