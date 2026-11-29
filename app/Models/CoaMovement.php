<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CoaMovement extends Model
{
    use HasFactory;

    protected $table = 'coa_movements';

    protected $fillable = [
        'coa_id',
        'tanggal',
        'reference_type',
        'reference_id',
        'reference_no',
        'movement_type',
        'nominal',
        'debit',
        'kredit',
        'balance_before',
        'balance_after',
        'remarks',
        'created_by',
    ];

    protected $casts = [
        'tanggal'        => 'date',
        'nominal'        => 'float',
        'debit'          => 'float',
        'kredit'         => 'float',
        'balance_before' => 'float',
        'balance_after'  => 'float',
    ];

    /*
    |--------------------------------------------------------------------------
    | Relations
    |--------------------------------------------------------------------------
    */

    public function coa()
    {
        return $this->belongsTo(MasterCOA::class, 'coa_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /*
    |--------------------------------------------------------------------------
    | Helpers
    |--------------------------------------------------------------------------
    */

    public function getReferenceAttribute(): string
    {
        return "{$this->reference_type}-{$this->reference_id}";
    }

    protected static function booted(): void
    {
        static::created(function (CoaMovement $movement): void {
            if ($movement->coa_id && $movement->tanggal) {
                app(\App\Services\Finance\CoaMonthlyBalanceService::class)
                    ->refreshBucket((int) $movement->coa_id, $movement->tanggal->format('Y-m'));
            }
        });

        static::updated(function (CoaMovement $movement): void {
            // Lewati bila hanya saldo berjalan (balance_before / balance_after) yang berubah
            if (! $movement->wasChanged(['coa_id', 'tanggal', 'debit', 'kredit'])) {
                return;
            }

            $svc = app(\App\Services\Finance\CoaMonthlyBalanceService::class);
            if ($movement->coa_id && $movement->tanggal) {
                $svc->refreshBucket((int) $movement->coa_id, $movement->tanggal->format('Y-m'));
            }

            $origCoaId = $movement->getOriginal('coa_id');
            $origTanggal = $movement->getOriginal('tanggal');
            if ($origCoaId && $origTanggal) {
                $origPeriode = \Carbon\Carbon::parse($origTanggal)->format('Y-m');
                $currPeriode = $movement->tanggal?->format('Y-m');
                if ((int) $origCoaId !== (int) $movement->coa_id || $origPeriode !== $currPeriode) {
                    $svc->refreshBucket((int) $origCoaId, $origPeriode);
                }
            }
        });

        static::deleted(function (CoaMovement $movement): void {
            if ($movement->coa_id && $movement->tanggal) {
                app(\App\Services\Finance\CoaMonthlyBalanceService::class)
                    ->refreshBucket((int) $movement->coa_id, $movement->tanggal->format('Y-m'));
            }
        });
    }
}
