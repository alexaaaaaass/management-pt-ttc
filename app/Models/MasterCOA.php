<?php

namespace App\Models;

use App\Services\Finance\TreasuryService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

class MasterCOA extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'master_coas';

    protected $fillable = [
        'karyawan_id',
        'coa_class_id',
        'periode',
        'gudang',
        'kode_akun',
        'nama_akun',
        'saldo_debit',
        'saldo_kredit',
        'nominal_default',
        'keterangan',
        'status',
        'deleted_by',

        // Detail COA dari Excel
        'parent_code',
        'level',
        'account_type',
        'account_class',
        'financial_statement',
        'cash_flow_type',
        'posting',
        'normal_balance',
    ];

    protected $casts = [
        'saldo_debit'     => 'float',
        'saldo_kredit'    => 'float',
        'nominal_default' => 'float',
        'level'           => 'integer',
    ];

    protected static function booted(): void
    {
        static::deleting(function (MasterCOA $coa): void {
            $blocker = app(TreasuryService::class)->coaDeletionBlocker($coa);
            if ($blocker !== null) {
                throw ValidationException::withMessages([
                    'kode_akun' => "Akun COA {$coa->kode_akun} tidak dapat dihapus: {$blocker}.",
                ]);
            }

            if (! $coa->isForceDeleting() && auth()->check()) {
                $coa->deleted_by = auth()->id();
                $coa->saveQuietly();
            }
        });

        static::restoring(function (MasterCOA $coa): void {
            $coa->deleted_by = null;
        });
    }

    public function deletedByUser()
    {
        return $this->belongsTo(User::class, 'deleted_by');
    }

    public function karyawan()
    {
        return $this->belongsTo(Karyawan::class);
    }

    public function coaClass()
    {
        return $this->belongsTo(CoaClass::class);
    }

    public function movements()
    {
        return $this->hasMany(CoaMovement::class, 'coa_id');
    }

    public function getSaldoAwalAttribute(): float
    {
        return (float) ($this->saldo_debit - $this->saldo_kredit);
    }

    public function getSaldoBerjalanAttribute(): float
    {
        $lastMovement = $this->movements()
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->first();

        if ($lastMovement) {
            return (float) $lastMovement->balance_after;
        }

        return $this->saldo_awal;
    }
}