<?php

namespace App\Models\Concerns;

use App\Support\MoneyHelper;

trait HasMachineCosting
{
    /**
     * Hitung ringkasan biaya operasional dan penyusutan garis lurus (Straight-Line) per bulan & per jam.
     *
     * @param  array<string, mixed>  $data
     * @return array{
     *     nilai_perolehan: float,
     *     nilai_residu: float,
     *     umur_ekonomis_bulan: int,
     *     jam_kerja_per_bulan: float,
     *     penyusutan_per_bulan: float,
     *     penyusutan_per_jam_otomatis: float,
     *     penyusutan_per_jam: float,
     *     is_override_penyusutan: bool,
     *     biaya_listrik_per_jam: float,
     *     biaya_maintenance_per_jam: float,
     *     biaya_operator_per_jam: float,
     *     tarif_operasional_per_jam: float,
     *     total_tarif_per_jam: float
     * }
     */
    public static function calculateCostingSummary(array $data): array
    {
        $nilaiPerolehan = max(0.0, (float) (MoneyHelper::clean($data['nilai_perolehan'] ?? 0) ?? 0));
        $nilaiResidu = max(0.0, (float) (MoneyHelper::clean($data['nilai_residu'] ?? 0) ?? 0));
        $umurBulan = max(0, (int) ($data['umur_ekonomis_bulan'] ?? 60));
        $jamKerjaBulan = max(0.0, (float) ($data['jam_kerja_per_bulan'] ?? 176.0));

        $overrideRaw = $data['tarif_penyusutan_per_jam_override'] ?? null;
        $overrideVal = ($overrideRaw !== null && $overrideRaw !== '')
            ? (float) (MoneyHelper::clean($overrideRaw) ?? 0)
            : 0.0;

        $penyusutanPerBulan = ($umurBulan > 0 && $nilaiPerolehan > $nilaiResidu)
            ? ($nilaiPerolehan - $nilaiResidu) / $umurBulan
            : 0.0;

        $penyusutanPerJamOtomatis = ($jamKerjaBulan > 0 && $penyusutanPerBulan > 0)
            ? $penyusutanPerBulan / $jamKerjaBulan
            : 0.0;

        $isOverride = $overrideVal > 0;
        $penyusutanPerJam = $isOverride ? $overrideVal : $penyusutanPerJamOtomatis;

        $listrik = max(0.0, (float) (MoneyHelper::clean($data['biaya_listrik_per_jam'] ?? 0) ?? 0));
        $maintenance = max(0.0, (float) (MoneyHelper::clean($data['biaya_maintenance_per_jam'] ?? 0) ?? 0));
        $operator = max(0.0, (float) (MoneyHelper::clean($data['biaya_operator_per_jam'] ?? 0) ?? 0));

        $tarifOperasionalPerJam = $listrik + $maintenance + $operator;
        $totalTarifPerJam = $tarifOperasionalPerJam + $penyusutanPerJam;

        return [
            'nilai_perolehan' => round($nilaiPerolehan, 2),
            'nilai_residu' => round($nilaiResidu, 2),
            'umur_ekonomis_bulan' => $umurBulan,
            'jam_kerja_per_bulan' => round($jamKerjaBulan, 2),
            'penyusutan_per_bulan' => round($penyusutanPerBulan, 2),
            'penyusutan_per_jam_otomatis' => round($penyusutanPerJamOtomatis, 2),
            'penyusutan_per_jam' => round($penyusutanPerJam, 2),
            'is_override_penyusutan' => $isOverride,
            'biaya_listrik_per_jam' => round($listrik, 2),
            'biaya_maintenance_per_jam' => round($maintenance, 2),
            'biaya_operator_per_jam' => round($operator, 2),
            'tarif_operasional_per_jam' => round($tarifOperasionalPerJam, 2),
            'total_tarif_per_jam' => round($totalTarifPerJam, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getCostingSummary(): array
    {
        return static::calculateCostingSummary([
            'nilai_perolehan' => $this->nilai_perolehan,
            'nilai_residu' => $this->nilai_residu,
            'umur_ekonomis_bulan' => $this->umur_ekonomis_bulan,
            'jam_kerja_per_bulan' => $this->jam_kerja_per_bulan,
            'tarif_penyusutan_per_jam_override' => $this->tarif_penyusutan_per_jam_override,
            'biaya_listrik_per_jam' => $this->biaya_listrik_per_jam,
            'biaya_maintenance_per_jam' => $this->biaya_maintenance_per_jam,
            'biaya_operator_per_jam' => $this->biaya_operator_per_jam,
        ]);
    }

    public function getPenyusutanPerBulanAttribute(): float
    {
        return (float) $this->getCostingSummary()['penyusutan_per_bulan'];
    }

    public function getPenyusutanPerJamAttribute(): float
    {
        return (float) $this->getCostingSummary()['penyusutan_per_jam'];
    }

    public function getTarifOperasionalPerJamAttribute(): float
    {
        return (float) $this->getCostingSummary()['tarif_operasional_per_jam'];
    }

    public function getTotalTarifPerJamAttribute(): float
    {
        return (float) $this->getCostingSummary()['total_tarif_per_jam'];
    }
}
