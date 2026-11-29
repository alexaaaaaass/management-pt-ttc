<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoaMonthlyBalance extends Model
{
    protected $table = 'coa_monthly_balances';

    protected $fillable = [
        'coa_id',
        'periode',
        'total_debit',
        'total_kredit',
        'tx_count',
    ];

    protected $casts = [
        'total_debit'  => 'float',
        'total_kredit' => 'float',
        'tx_count'     => 'integer',
    ];

    public function coa()
    {
        return $this->belongsTo(MasterCOA::class, 'coa_id');
    }
}
