<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FinishGoodItemMaterial extends Model
{
    protected $fillable = [
        'finish_good_item_id',
        'master_item_id',
        'departemen_id',
        'qty',
        'basis_qty',
        'satuan_id',
        'waste',
        'is_kertas_utama',
        'keterangan',
    ];

    protected $casts = [
        'qty' => 'float',
        'basis_qty' => 'integer',
        'satuan_id' => 'integer',
        'waste' => 'float',
        'is_kertas_utama' => 'boolean',
    ];

    public function finishGoodItem()
    {
        return $this->belongsTo(FinishGoodItem::class);
    }

    public function item()
    {
        return $this->belongsTo(MasterItem::class, 'master_item_id');
    }

    public function departemen()
    {
        return $this->belongsTo(MasterDepartemen::class, 'departemen_id');
    }

    public function satuan()
    {
        return $this->belongsTo(MasterSatuan::class, 'satuan_id');
    }

    public function material()
    {
        return $this->belongsTo(MasterItem::class, 'master_item_id');
    }

    public function getResolvedSatuanNameAttribute(): string
    {
        return $this->satuan?->nama_satuan
            ?? $this->material?->satuan?->nama_satuan
            ?? 'unit';
    }

    public static function normalizeMetricUnit(?string $unitName): ?string
    {
        $u = strtolower(trim((string) $unitName));
        if ($u === '') {
            return null;
        }

        if (str_contains($u, 'kilogram') || preg_match('/\bkg\b/', $u)) {
            return 'kg';
        }
        if (str_contains($u, 'gram') || preg_match('/\b(gr|g)\b/', $u)) {
            return 'gram';
        }
        if (str_contains($u, 'mililiter') || str_contains($u, 'milliliter') || preg_match('/\bml\b/', $u)) {
            return 'ml';
        }
        if (str_contains($u, 'liter') || str_contains($u, 'litre') || preg_match('/\b(ltr|l)\b/', $u)) {
            return 'liter';
        }
        if (str_contains($u, 'milimeter') || str_contains($u, 'millimeter') || preg_match('/\bmm\b/', $u)) {
            return 'mm';
        }
        if (str_contains($u, 'centimeter') || str_contains($u, 'sentimeter') || preg_match('/\bcm\b/', $u)) {
            return 'cm';
        }
        if (str_contains($u, 'meter') || preg_match('/\b(mtr|m)\b/', $u)) {
            return 'meter';
        }

        return null;
    }

    public static function resolveUnitConversionFactor(?string $fromUnit, ?string $toUnit): float
    {
        $from = self::normalizeMetricUnit($fromUnit);
        $to = self::normalizeMetricUnit($toUnit);

        if (! $from || ! $to || $from === $to) {
            return 1.0;
        }

        $map = [
            'gram->kg' => 0.001,
            'kg->gram' => 1000.0,
            'ml->liter' => 0.001,
            'liter->ml' => 1000.0,
            'mm->meter' => 0.001,
            'cm->meter' => 0.01,
            'meter->cm' => 100.0,
            'meter->mm' => 1000.0,
            'mm->cm' => 0.1,
            'cm->mm' => 10.0,
        ];

        return $map["{$from}->{$to}"] ?? 1.0;
    }

    public function getUnitConversionFactorToStock(): float
    {
        $bomSatuanId = $this->satuan_id;
        $stockSatuanId = $this->material?->satuan_id;

        if (! $bomSatuanId || ! $stockSatuanId || (int) $bomSatuanId === (int) $stockSatuanId) {
            return 1.0;
        }

        $bomUnitName = $this->satuan?->nama_satuan;
        $stockUnitName = $this->material?->satuan?->nama_satuan;

        return self::resolveUnitConversionFactor($bomUnitName, $stockUnitName);
    }

    public function calculateNetRequirement(float $orderQty): float
    {
        return max(0.0, $orderQty) * max(0.0, (float) ($this->qty ?? 0));
    }

    public function calculateGrossRequirement(float $orderQty): float
    {
        $net = $this->calculateNetRequirement($orderQty);
        $wastePct = max(0.0, (float) ($this->waste ?? 0));

        return $net * (1.0 + ($wastePct / 100.0));
    }

    public function calculateGrossRequirementInStockUnit(float $orderQty): float
    {
        return $this->calculateGrossRequirement($orderQty) * $this->getUnitConversionFactorToStock();
    }

    public function calculateEstimatedCost(float $orderQty, ?float $unitPrice = null): float
    {
        $price = $unitPrice ?? (float) ($this->material?->resolved_hpp_price ?? 0.0);

        return $this->calculateGrossRequirementInStockUnit($orderQty) * max(0.0, $price);
    }

    public static function detectMainPaper(?MasterItem $item): bool
    {
        if (! $item) {
            return false;
        }

        $name = strtolower(trim((string) ($item->nama_master_item ?? '')));
        if ($name === '') {
            return false;
        }

        // Bahan penolong / non-kertas utama tidak boleh terdeteksi sebagai kertas utama
        foreach (['foil', 'grenjeng', 'tinta', 'ink', 'lem', 'glue', 'lakban', 'tape', 'plastik', 'opp', 'bopp', 'shrink', 'karton', 'dus', 'box', 'core', 'alkohol', 'solvent', 'vernish', 'varnish', 'kimia', 'pisau', 'plate', 'spons', 'rubber'] as $excluded) {
            if (str_contains($name, $excluded)) {
                return false;
            }
        }

        foreach (['kertas', 'ivory', 'art paper', 'art carton', 'duplex', 'kraft', 'hvs', 'paper'] as $keyword) {
            if (str_contains($name, $keyword)) {
                return true;
            }
        }

        return false;
    }

    public static function formatPrecisionQty(float $qty): string
    {
        if ($qty <= 0) {
            return '0';
        }

        $formatted = number_format($qty, 6, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }
}