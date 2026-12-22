<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MasterSupplier extends Model
{
    public const KATEGORI_MATERIAL = 'MATERIAL';
    public const KATEGORI_JASA = 'JASA';
    public const KATEGORI_SUBCOUNT = 'SUBCOUNT';
    public const KATEGORI_HYBRID = 'HYBRID';

    public const KATEGORI_OPTIONS = [
        self::KATEGORI_MATERIAL => 'Supplier Material',
        self::KATEGORI_JASA     => 'Vendor Barang & Jasa',
        self::KATEGORI_SUBCOUNT => 'Vendor Subcount / Makloon',
        self::KATEGORI_HYBRID   => 'Material & Jasa (Hybrid)',
    ];

    public const KATEGORI_SHORT_LABELS = [
        self::KATEGORI_MATERIAL => 'Material',
        self::KATEGORI_JASA     => 'Vendor Barang & Jasa',
        self::KATEGORI_SUBCOUNT => 'Subcount',
        self::KATEGORI_HYBRID   => 'Hybrid',
    ];

    protected $table = 'master_suppliers';

    protected $fillable = [
        'kode_supplier',
        'nama_supplier',
        'kategori_vendor',
        'jenis_supplier',
        'alamat',
        'pic_nama',
        'no_telp',
        'email',
        'nama_bank',
        'atas_nama_rekening',
        'no_rekening',
        'npwp',
        'is_pkp',
        'default_pph23_rate',
        'termin_hari',
        'default_coa_beban_id',
        'is_active',
        'keterangan',
    ];

    protected $casts = [
        'is_pkp'             => 'boolean',
        'is_active'          => 'boolean',
        'default_pph23_rate' => 'float',
        'termin_hari'        => 'integer',
    ];

    public static function generateNextCode(string $kategori = self::KATEGORI_MATERIAL): string
    {
        $prefix = match ($kategori) {
            self::KATEGORI_JASA     => 'VND-JSA-',
            self::KATEGORI_SUBCOUNT => 'SUP-SUB-',
            self::KATEGORI_HYBRID   => 'VND-HYB-',
            default                 => 'SUP-MAT-',
        };

        $seq = static::where('kode_supplier', 'like', "{$prefix}%")->count() + 1;
        while (static::where('kode_supplier', $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT))->exists()) {
            $seq++;
        }

        return $prefix . str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForPurchasing(Builder $query): Builder
    {
        return $query->active()->whereIn('kategori_vendor', [
            self::KATEGORI_MATERIAL,
            self::KATEGORI_HYBRID,
        ]);
    }

    public function scopeForFinanceJasa(Builder $query): Builder
    {
        return $query->active()->whereIn('kategori_vendor', [
            self::KATEGORI_JASA,
            self::KATEGORI_HYBRID,
            self::KATEGORI_SUBCOUNT,
        ]);
    }

    public function scopeForSubcount(Builder $query): Builder
    {
        return $query->active()->whereIn('kategori_vendor', [
            self::KATEGORI_SUBCOUNT,
            self::KATEGORI_JASA,
            self::KATEGORI_HYBRID,
        ]);
    }

    public function getKategoriLabelAttribute(): string
    {
        return self::KATEGORI_SHORT_LABELS[$this->kategori_vendor ?? self::KATEGORI_MATERIAL]
            ?? (string) ($this->kategori_vendor ?: 'Material');
    }

    public function getDisplayLabelAttribute(): string
    {
        $sub = filled($this->jenis_supplier) ? $this->jenis_supplier : $this->kategori_label;

        return "{$this->nama_supplier} — {$sub}";
    }

    public function getBankSummaryAttribute(): ?string
    {
        if (blank($this->nama_bank) && blank($this->no_rekening)) {
            return null;
        }

        $parts = array_filter([
            $this->nama_bank,
            $this->no_rekening,
            $this->atas_nama_rekening ? "a.n {$this->atas_nama_rekening}" : null,
        ]);

        return implode(' · ', $parts);
    }

    public function defaultCoaBeban(): BelongsTo
    {
        return $this->belongsTo(MasterCOA::class, 'default_coa_beban_id');
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'supplier_id');
    }

    public function externalReturns(): HasMany
    {
        return $this->hasMany(ExternalReturn::class, 'supplier_id');
    }

    public function subcountOuts(): HasMany
    {
        return $this->hasMany(SubcountOut::class, 'supplier_id');
    }

    public function subcountIns(): HasMany
    {
        return $this->hasMany(SubcountIn::class, 'supplier_id');
    }

    public function poBillings(): HasMany
    {
        return $this->hasMany(PoBilling::class, 'supplier_id');
    }

    public function transKasBanks(): HasMany
    {
        return $this->hasMany(TransKasBank::class, 'supplier_id');
    }

    public function transKas(): HasMany
    {
        return $this->hasMany(TransKas::class, 'supplier_id');
    }

    public function operasionalPays(): HasMany
    {
        return $this->hasMany(OperasionalPay::class, 'supplier_id');
    }

    public function deletionBlocker(): ?string
    {
        if ($this->purchaseOrders()->exists()) {
            return 'Masih memiliki Purchase Order terkait';
        }
        if ($this->subcountOuts()->exists() || $this->subcountIns()->exists()) {
            return 'Masih memiliki transaksi Subcount terkait';
        }
        if ($this->poBillings()->exists()) {
            return 'Masih memiliki Tagihan Vendor (Billing) terkait';
        }
        if ($this->transKasBanks()->exists() || $this->transKas()->exists() || $this->operasionalPays()->exists()) {
            return 'Masih memiliki transaksi Keuangan (Bank/Kas/Operasional) terkait';
        }
        if ($this->externalReturns()->exists()) {
            return 'Masih memiliki External Return terkait';
        }

        return null;
    }

    public function canDelete(): bool
    {
        return $this->deletionBlocker() === null;
    }
}
