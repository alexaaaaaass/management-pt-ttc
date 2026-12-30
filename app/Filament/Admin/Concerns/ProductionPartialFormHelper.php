<?php

namespace App\Filament\Admin\Concerns;

use App\Models\MasterProsesProduksi;
use App\Models\MasterSpk;
use App\Services\Production\DailyProductionReportService;
use Filament\Forms;
use Illuminate\Support\HtmlString;

class ProductionPartialFormHelper
{
    public static function spkOptionLabel(MasterSpk $record, string $station): string
    {
        $collection = match ($station) {
            DailyProductionReportService::STATION_PRINTING  => $record->printings,
            DailyProductionReportService::STATION_DIEMAKING => $record->diemakings,
            default                                         => $record->finishings,
        };

        if ($collection->isEmpty()) {
            return $record->no_spk . ' (Belum Mulai)';
        }

        $hasFinal = $collection->where('status_laporan', 'selesai')->isNotEmpty();
        $totalGood = (int) $collection->sum('hasil_baik');
        $lastUnit = $collection->sortBy('id')->last()?->satuan_unit ?? 'pcs';
        $target = (int) $record->order_qty;
        $fmtGood = number_format($totalGood, 0, ',', '.');
        $fmtTarget = number_format($target, 0, ',', '.');

        if ($hasFinal) {
            return "{$record->no_spk} (Selesai: {$fmtGood} {$lastUnit})";
        }

        $progress = ($lastUnit === 'pcs' && $target > 0)
            ? "{$fmtGood} / {$fmtTarget} pcs"
            : "{$fmtGood} {$lastUnit} · {$collection->count()} lap.";

        return "{$record->no_spk} (Parsial: {$progress})";
    }

    public static function renderAccumulationPanel(
        mixed $spkId,
        string $station,
        mixed $currentInputGood,
        ?string $currentUnitCode,
        ?int $excludeRecordId = null
    ): HtmlString {
        if (! filled($spkId)) {
            return new HtmlString('');
        }

        $acc = app(DailyProductionReportService::class)->getStationAccumulation(
            (int) $spkId,
            $station,
            $excludeRecordId
        );

        if (! $acc['found']) {
            return new HtmlString('-');
        }

        $defaultUnit = match ($station) {
            DailyProductionReportService::STATION_PRINTING  => 'm',
            DailyProductionReportService::STATION_DIEMAKING => 'lbr',
            default                                         => 'pcs',
        };
        $unitCode = $currentUnitCode ?: ($acc['unit_code'] ?: $defaultUnit);
        $unitSuffix = MasterProsesProduksi::satuanSuffix($unitCode, $defaultUnit);

        $inputNow = max(0, (int) $currentInputGood);
        $prevGood = (int) $acc['total_good_prev'];
        $projectedGood = $prevGood + $inputNow;
        $targetPcs = (int) $acc['target_order_pcs'];
        $estMeter = (float) $acc['est_target_meter'];

        $fmtInt = fn (int $n): string => number_format($n, 0, ',', '.');

        $statusLabel = match ($acc['station_status']) {
            'selesai' => 'Stasiun Selesai',
            'parsial' => 'Sedang Berjalan (Parsial)',
            default   => 'Laporan Pertama',
        };
        $statusStyle = match ($acc['station_status']) {
            'selesai' => 'background: rgba(16,185,129,0.16); color: #059669;',
            'parsial' => 'background: rgba(245,158,11,0.16); color: #d97706;',
            default   => 'background: rgba(37,99,235,0.14); color: #2563eb;',
        };

        $targetSub = ($station === DailyProductionReportService::STATION_PRINTING && $estMeter > 0)
            ? 'Est. Web Flexo: ' . number_format($estMeter, 0, ',', '.') . ' m'
            : 'Target produksi SPK';

        $sisaText = '-';
        $overNote = '';
        if ($unitCode === 'pcs' && $targetPcs > 0) {
            $sisa = max(0, $targetPcs - $projectedGood);
            $pct = round(min(100.0, ($projectedGood / $targetPcs) * 100.0), 1);
            $sisaText = $sisa > 0
                ? 'Sisa: ' . $fmtInt($sisa) . ' pcs (' . $pct . '%)'
                : 'Target terpenuhi (' . $pct . '%)';

            if ($projectedGood > ($targetPcs * 1.1)) {
                $excess = $projectedGood - $targetPcs;
                $overNote = '<div style="margin-top: 8px; padding: 6px 10px; border-radius: 6px; border: 1px solid rgba(245,158,11,0.4); background: rgba(245,158,11,0.1); font-size: 11.5px; color: #d97706;">'
                    . 'Perhatian: Akumulasi hasil baik melebihi target SPK sebesar <strong>' . $fmtInt($excess) . ' pcs</strong>. Pastikan tidak ada kelebihan digit angka.'
                    . '</div>';
            }
        } elseif ($unitCode === 'm' && $estMeter > 0) {
            $sisaM = max(0, (int) round($estMeter - $projectedGood));
            $pctM = round(min(100.0, ($projectedGood / $estMeter) * 100.0), 1);
            $sisaText = $sisaM > 0
                ? 'Est. Sisa: ' . $fmtInt($sisaM) . ' m (' . $pctM . '%)'
                : 'Est. target meter tercapai';
        } else {
            $sisaText = 'Akumulasi dalam satuan ' . e($unitSuffix);
        }

        $finalWarn = $acc['has_final_entry']
            ? '<div style="margin-top: 8px; padding: 6px 10px; border-radius: 6px; border: 1px solid rgba(37,99,235,0.35); background: rgba(37,99,235,0.08); font-size: 11.5px;">'
                . 'Info: SPK ini sudah pernah ditandai <strong>Selesai</strong> pada laporan sebelumnya. Entri ini akan dicatat sebagai laporan susulan ke-<strong>#' . (int) $acc['next_laporan_ke'] . '</strong>.'
                . '</div>'
            : '';

        return new HtmlString(
            '<div style="border: 1px solid rgba(148,163,184,0.28); border-radius: 10px; padding: 12px 14px; font-variant-numeric: tabular-nums;">'
            . '<div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; padding-bottom: 8px; border-bottom: 1px solid rgba(148,163,184,0.2);">'
            . '<div style="font-size: 12.5px;">'
            . '<strong>' . e($acc['product_name']) . '</strong>'
            . ' <span style="opacity: 0.72;">(' . e($acc['customer_name']) . ')</span>'
            . '</div>'
            . '<div style="display: flex; align-items: center; gap: 8px;">'
            . '<span style="font-size: 11px; font-weight: 600; padding: 2px 8px; border-radius: 999px; background: rgba(148,163,184,0.16);">Laporan Ke-#' . (int) $acc['next_laporan_ke'] . '</span>'
            . '<span style="font-size: 11px; font-weight: 600; padding: 2px 9px; border-radius: 999px; ' . $statusStyle . '">' . $statusLabel . '</span>'
            . '</div>'
            . '</div>'
            . '<div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(145px, 1fr)); gap: 10px; padding-top: 10px; font-size: 12px;">'
            . '<div><div style="font-size: 11px; opacity: 0.7;">Target SPK</div><div style="font-size: 14px; font-weight: 600; margin-top: 2px;">' . $fmtInt($targetPcs) . ' pcs</div><div style="font-size: 11px; opacity: 0.68;">' . $targetSub . '</div></div>'
            . '<div><div style="font-size: 11px; opacity: 0.7;">Sudah Dilaporkan</div><div style="font-size: 14px; font-weight: 600; margin-top: 2px;">' . $fmtInt($prevGood) . ' ' . e($unitSuffix) . '</div><div style="font-size: 11px; opacity: 0.68;">Dari ' . (int) $acc['entries_count'] . ' laporan sebelumnya</div></div>'
            . '<div><div style="font-size: 11px; opacity: 0.7;">Input Sesi Ini</div><div style="font-size: 14px; font-weight: 600; color: #3b82f6; margin-top: 2px;">+' . $fmtInt($inputNow) . ' ' . e($unitSuffix) . '</div><div style="font-size: 11px; opacity: 0.68;">Hasil baik hari / shift ini</div></div>'
            . '<div><div style="font-size: 11px; opacity: 0.7;">Proyeksi Akumulasi</div><div style="font-size: 14px; font-weight: 600; color: #10b981; margin-top: 2px;">' . $fmtInt($projectedGood) . ' ' . e($unitSuffix) . '</div><div style="font-size: 11px; opacity: 0.78;">' . $sisaText . '</div></div>'
            . '</div>'
            . $overNote
            . $finalWarn
            . '</div>'
        );
    }

    /**
     * Opsi 2A: otomatis sarankan status `selesai` saat akumulasi mencapai target SPK (untuk satuan pcs).
     */
    public static function syncSuggestedStatus(Forms\Get $get, Forms\Set $set, string $station, ?int $excludeRecordId = null): void
    {
        $spkId = $get('spk_id');
        if (! filled($spkId)) {
            return;
        }

        $unitCode = (string) ($get('satuan_hasil') ?: '');
        if ($unitCode !== 'pcs') {
            return;
        }

        $acc = app(DailyProductionReportService::class)->getStationAccumulation((int) $spkId, $station, $excludeRecordId);
        $targetPcs = (int) ($acc['target_order_pcs'] ?? 0);
        if ($targetPcs <= 0) {
            return;
        }

        $projected = (int) $acc['total_good_prev'] + max(0, (int) ($get('hasil_baik') ?? 0));
        if ($projected >= $targetPcs) {
            $set('status_laporan', 'selesai');
        }
    }

    /**
     * Opsi 1A: Hasil Baik wajib > 0, kecuali checkbox `is_tanpa_hasil_baik` aktif dan ada catatan waste > 0.
     */
    public static function hasilBaikRule(Forms\Get $get): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
            $good = (float) ($value ?? 0);
            $allowZero = (bool) ($get('is_tanpa_hasil_baik') ?? false);

            if (! $allowZero && $good <= 0) {
                $fail('Hasil Baik wajib lebih besar dari 0 pada setiap input harian. Jika sesi ini khusus setting atau 100% waste, aktifkan opsi "Khusus Setting / Tanpa Hasil Baik".');

                return;
            }

            if ($allowZero && $good <= 0) {
                $rusak = (float) ($get('hasil_rusak') ?? 0);
                $semi = (float) ($get('semi_waste') ?? 0);
                if (($rusak + $semi) <= 0) {
                    $fail('Untuk sesi tanpa hasil baik, wajib mengisi Hasil Rusak atau Semi Waste lebih dari 0.');
                }
            }
        };
    }

    /**
     * Prefill nilai form Create saat user klik tombol cepat "+ Lanjut Input" dari baris SPK Parsial.
     *
     * @return array<string, mixed>
     */
    public static function buildQuickContinueDefaults(int $spkId, string $station): array
    {
        $acc = app(DailyProductionReportService::class)->getStationAccumulation($spkId, $station);
        $last = $acc['last_entry'] ?? null;

        $defaults = [
            'spk_id'              => $spkId,
            'tanggal_entri'       => now()->toDateString(),
            'shift'               => 'Shift 1',
            'status_laporan'      => 'parsial',
            'is_tanpa_hasil_baik' => false,
            'hasil_baik'          => null,
            'hasil_rusak'         => 0,
            'semi_waste'          => 0,
        ];

        if (is_array($last)) {
            $defaults['satuan_hasil'] = $last['satuan_hasil'];
            if (! empty($last['proses_list'])) {
                $defaults['proses_list'] = $last['proses_list'];
            }
            if ($station === DailyProductionReportService::STATION_FINISHING) {
                if (! empty($last['mesin_id'])) {
                    $defaults['mesin_finishing_id'] = $last['mesin_id'];
                }
            } else {
                if (! empty($last['mesin_id'])) {
                    $defaults['mesin_id'] = $last['mesin_id'];
                }
            }
        }

        return $defaults;
    }
}
