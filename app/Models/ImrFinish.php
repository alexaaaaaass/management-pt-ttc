<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ImrFinish extends Model
{
    use HasFactory;

    protected $table = 'imr_finishes';

    protected $fillable = [
        'no_imr',
        'spk_id',
        'tax_type',
        'departemen_id',
        'tanggal_request',
        'status',
        'catatan',
    ];

    public function getResolvedTaxTypeAttribute(): string
    {
        if ($this->spk_id) {
            return $this->spk?->resolved_tax_type ?? \App\Support\TaxType::normalize($this->attributes['tax_type'] ?? null);
        }

        return \App\Support\TaxType::normalize($this->attributes['tax_type'] ?? null);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            if ($model->spk_id) {
                $spk = MasterSpk::with('salesOrder')->find($model->spk_id);
                $model->tax_type = $spk?->resolved_tax_type ?? \App\Support\TaxType::normalize($model->tax_type);
            } else {
                $model->tax_type = \App\Support\TaxType::normalize($model->tax_type);
            }
        });

        static::created(function (self $model) {
            if (empty($model->no_imr)) {
                $model->updateQuietly([
                    'no_imr' => 'IMRF-' . now()->format('Ym') . '-' . str_pad((string) $model->id, 4, '0', STR_PAD_LEFT),
                ]);
            }
        });
    }

    public function spk()
    {
        return $this->belongsTo(MasterSpk::class, 'spk_id');
    }

    public function departemen()
    {
        return $this->belongsTo(MasterDepartemen::class, 'departemen_id');
    }

    public function items()
    {
        return $this->hasMany(ImrFinishItem::class, 'imr_finish_id');
    }
}
