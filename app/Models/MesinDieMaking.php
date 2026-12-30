<?php

namespace App\Models;

use App\Models\Concerns\HasMachineCosting;
use Illuminate\Database\Eloquent\Model;

class MesinDieMaking extends Model
{
    use HasMachineCosting;

    protected $table = 'mesin_die_makings';

    protected $fillable = [
        'nama_mesin',
        'jenis_mesin',
        'kapasitas',
        'proses',
        'status',
        'nilai_perolehan',
        'nilai_residu',
        'umur_ekonomis_bulan',
        'jam_kerja_per_bulan',
        'tarif_penyusutan_per_jam_override',
        'biaya_listrik_per_jam',
        'biaya_maintenance_per_jam',
        'biaya_operator_per_jam',
        'kecepatan_standar',
        'waktu_setup_default',
    ];

    protected $casts = [
        'nilai_perolehan' => 'float',
        'nilai_residu' => 'float',
        'umur_ekonomis_bulan' => 'integer',
        'jam_kerja_per_bulan' => 'float',
        'tarif_penyusutan_per_jam_override' => 'float',
        'biaya_listrik_per_jam' => 'float',
        'biaya_maintenance_per_jam' => 'float',
        'biaya_operator_per_jam' => 'float',
        'kecepatan_standar' => 'float',
        'waktu_setup_default' => 'float',
    ];
}