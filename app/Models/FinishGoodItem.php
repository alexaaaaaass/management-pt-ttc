<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\FinishGoodItemMaterial;
use Illuminate\Database\Eloquent\SoftDeletes;

class FinishGoodItem extends Model
{
    use SoftDeletes;
    protected $fillable = [
        'customer_id',
        'type_item_id',
        'tax_type',
        'satuan_id',
        'kode_material_produk',
        'kode_barcode',
        'pc_number',
        'nama_barang',
        'deskripsi',
        'spesifikasi_kertas',
        'kertas_items',

        // Spesifikasi Produk Cetak & Kemasan
        'jenis',
        'komponen',
        'isi',
        'warna',
        'finishing',

        'gramasi',
        'tebal_kertas',

        'up_satu',
        'up_dua',
        'up_tiga',
        'ukuran_potong',
        'ukuran_cetak',
        'panjang',
        'lebar',
        'tinggi',
        'berat_kotor',
        'berat_bersih',
    ];

    protected $casts = [
        'kertas_items' => 'array',
    ];

    protected $attributes = [
        'tax_type' => \App\Support\TaxType::PPN,
    ];

    public function getResolvedTaxTypeAttribute(): string
    {
        return \App\Support\TaxType::normalize($this->attributes['tax_type'] ?? null);
    }

    /**
     * Accessor: jika kertas_items masih kosong tapi ada spesifikasi_kertas legacy, kembalikan 1 item otomatis.
     */
    public function getKertasItemsAttribute($value)
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;
        if (!empty($decoded) && is_array($decoded)) {
            return $decoded;
        }

        if (!empty($this->spesifikasi_kertas) || !empty($this->gramasi) || !empty($this->up_satu)) {
            return [
                [
                    'nama_kertas'    => $this->spesifikasi_kertas,
                    'bagian_kemasan' => $this->komponen ?: 'Utama',
                    'gramasi'        => $this->gramasi,
                    'tebal_kertas'   => $this->tebal_kertas,
                    'up'             => $this->up_satu,
                    'ukuran_cetak'   => $this->ukuran_cetak,
                    'keterangan'     => null,
                ]
            ];
        }

        return [];
    }

    // Relasi
    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function typeItem()
    {
        return $this->belongsTo(TypeItem::class);
    }

    public function satuan()
    {
        return $this->belongsTo(MasterSatuan::class);
    }

    public function materials()
    {
        return $this->hasMany(FinishGoodItemMaterial::class);
    }

    public function getBomStatusAttribute(): string
    {
        $materials = $this->relationLoaded('materials')
            ? $this->materials
            : $this->materials()->get(['id', 'qty']);

        if ($materials->isEmpty()) {
            return 'empty';
        }

        $hasZeroQty = $materials->contains(fn ($mat) => (float) ($mat->qty ?? 0) <= 0);

        return $hasZeroQty ? 'incomplete' : 'complete';
    }

    public function hasCompleteBom(): bool
    {
        return $this->bom_status === 'complete';
    }

    public function getEstimatedBomCostPerUnitAttribute(): float
    {
        $materials = $this->relationLoaded('materials')
            ? $this->materials
            : $this->materials()->with('material')->get();

        $total = 0.0;
        foreach ($materials as $mat) {
            $total += $mat->calculateEstimatedCost(1.0);
        }

        return round($total, 4);
    }

    public function salesOrders()
    {
        return $this->morphMany(SalesOrder::class, 'itemable');
    }

    public function stock()
    {
        return $this->hasOne(FinishGoodStock::class, 'finish_good_item_id')
            ->orderByRaw("CASE WHEN tax_type = 'PPN' THEN 0 ELSE 1 END");
    }

    public function stocks()
    {
        return $this->hasMany(FinishGoodStock::class, 'finish_good_item_id');
    }

    public function stockPpn()
    {
        return $this->hasOne(FinishGoodStock::class, 'finish_good_item_id')->where('tax_type', \App\Support\TaxType::PPN);
    }

    public function stockNonPpn()
    {
        return $this->hasOne(FinishGoodStock::class, 'finish_good_item_id')->where('tax_type', \App\Support\TaxType::NON_PPN);
    }

    public function movements()
    {
        return $this->hasMany(FinishGoodMovement::class, 'finish_good_item_id');
    }

    protected static function booted()
    {
        static::saving(function ($model) {
            $items = $model->kertas_items;
            if (is_string($items)) {
                $items = json_decode($items, true);
            }

            if (!empty($items) && is_array($items)) {
                $paperNames = [];
                foreach ($items as $item) {
                    $name = trim($item['nama_kertas'] ?? $item['spesifikasi_kertas'] ?? '');
                    if ($name !== '') {
                        // Cegah duplikasi label kurung siku seperti "[Etiket] [Etiket]" saat disimpan ulang
                        $name = trim((string) preg_replace('/(\[[^\]]+\])(?:\s*\1)+/i', '$1', $name));
                        $partRaw = trim((string) ($item['bagian_kemasan'] ?? ''));
                        $part = ($partRaw !== '' && ! str_contains(strtolower($name), '[' . strtolower($partRaw) . ']'))
                            ? " [{$partRaw}]"
                            : '';
                        $gsmRaw = trim((string) ($item['gramasi'] ?? ''));
                        $gsm = ($gsmRaw !== '' && ! str_contains(strtolower($name), 'gsm'))
                            ? " {$gsmRaw} GSM"
                            : '';
                        $paperNames[] = trim($name . $gsm . $part);
                    }
                }

                if (!empty($paperNames)) {
                    $model->spesifikasi_kertas = implode(' + ', $paperNames);
                }

                // Sinkronkan data item pertama ke kolom legacy untuk menjaga kompatibilitas
                $first = $items[0] ?? [];
                if (!empty($first)) {
                    $model->gramasi = $first['gramasi'] ?? $model->gramasi;
                    $model->tebal_kertas = $first['tebal_kertas'] ?? $model->tebal_kertas;
                    $model->up_satu = $first['up'] ?? $first['up_satu'] ?? $model->up_satu;
                    $model->ukuran_cetak = $first['ukuran_cetak'] ?? $model->ukuran_cetak;
                }
            }
        });

        static::creating(function ($model) {
            $model->tax_type = \App\Support\TaxType::normalize($model->tax_type);
        });

        static::created(function ($model) {
            FinishGoodStock::firstOrCreate(
                ['finish_good_item_id' => $model->id, 'tax_type' => $model->resolved_tax_type],
                ['on_hand' => 0, 'blocked' => 0]
            );
        });

        static::deleting(function ($model) {
            $model->materials()->delete();
        });
    }
}