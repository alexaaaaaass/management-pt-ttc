<?php

namespace App\Services\Production;

use App\Models\DieMaking;
use App\Models\MasterFinishing;
use App\Models\MasterProsesProduksi;
use App\Models\MasterSpk;
use App\Models\Printing;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class DailyProductionReportService
{
    public const STATION_PRINTING = 'printing';
    public const STATION_DIEMAKING = 'diemaking';
    public const STATION_FINISHING = 'finishing';

    /** @return array<string, string> */
    public static function shiftOptions(): array
    {
        return [
            'Shift 1'   => 'Shift 1',
            'Shift 2'   => 'Shift 2',
            'Shift 3'   => 'Shift 3',
            'Non-Shift' => 'Non-Shift',
        ];
    }

    /** @return array<string, string> */
    public static function stationOptions(): array
    {
        return [
            self::STATION_PRINTING  => 'Printing',
            self::STATION_DIEMAKING => 'Die Making',
            self::STATION_FINISHING => 'Finishing',
        ];
    }

    public static function stationLabel(string $station): string
    {
        return self::stationOptions()[$station] ?? ucfirst($station);
    }

    /**
     * Hitung akumulasi progres parsial untuk 1 SPK pada stasiun tertentu.
     *
     * @return array<string, mixed>
     */
    public function getStationAccumulation(int $spkId, string $station, ?int $excludeRecordId = null): array
    {
        $spk = MasterSpk::with(['salesOrder.customer', 'salesOrder.itemable', 'salesOrder.orderConfirmation.items'])
            ->find($spkId);

        if (! $spk) {
            return [
                'found'                 => false,
                'spk_no'                => '-',
                'product_name'          => '-',
                'customer_name'         => '-',
                'target_order_pcs'      => 0,
                'est_target_meter'      => 0.0,
                'total_good_prev'       => 0,
                'total_rusak_prev'      => 0,
                'total_semi_waste_prev' => 0,
                'entries_count'         => 0,
                'next_laporan_ke'       => 1,
                'has_final_entry'       => false,
                'station_status'        => 'belum_mulai',
                'unit_code'             => $this->defaultUnitForStation($station),
                'unit_suffix'           => MasterProsesProduksi::satuanSuffix($this->defaultUnitForStation($station), 'pcs'),
                'sisa_target_pcs'       => 0,
                'progress_pct'          => 0.0,
                'last_entry'            => null,
            ];
        }

        $query = match ($station) {
            self::STATION_PRINTING  => Printing::query()->where('spk_id', $spkId),
            self::STATION_DIEMAKING => DieMaking::query()->where('spk_id', $spkId),
            default                 => MasterFinishing::query()->where('spk_id', $spkId),
        };

        if ($excludeRecordId) {
            $query->where('id', '!=', $excludeRecordId);
        }

        $entries = $query->orderBy('tanggal_entri')->orderBy('id')->get();
        $last = $entries->last();

        $targetPcs = (int) $spk->order_qty;
        $estTargetMeter = $this->resolveEstimatedPrintingMeter($spk);

        $totalGoodPrev = (int) $entries->sum('hasil_baik');
        $totalRusakPrev = (int) $entries->sum('hasil_rusak');
        $totalSemiWastePrev = (int) $entries->sum('semi_waste');
        $entriesCount = $entries->count();
        $maxLaporanKe = (int) ($entries->max('laporan_ke') ?? $entriesCount);
        $hasFinal = $entries->contains(fn ($row) => ($row->status_laporan ?? '') === 'selesai');

        $defaultUnit = $this->defaultUnitForStation($station);
        $unitCode = $last?->satuan_hasil ?: $defaultUnit;
        $unitSuffix = MasterProsesProduksi::satuanSuffix($unitCode, $defaultUnit);

        $stationStatus = 'belum_mulai';
        if ($entriesCount > 0) {
            $stationStatus = $hasFinal ? 'selesai' : 'parsial';
        }

        $sisaTargetPcs = $unitCode === 'pcs' ? max(0, $targetPcs - $totalGoodPrev) : null;
        $progressPct = null;
        if ($unitCode === 'pcs' && $targetPcs > 0) {
            $progressPct = round(min(100.0, ($totalGoodPrev / $targetPcs) * 100.0), 1);
        } elseif ($unitCode === 'm' && $estTargetMeter > 0) {
            $progressPct = round(min(100.0, ($totalGoodPrev / $estTargetMeter) * 100.0), 1);
        }

        $lastEntryInfo = null;
        if ($last) {
            $lastEntryInfo = [
                'id'            => $last->id,
                'tanggal_entri' => $last->tanggal_entri?->toDateString(),
                'shift'         => $last->shift ?: 'Shift 1',
                'laporan_ke'    => (int) ($last->laporan_ke ?: $entriesCount),
                'hasil_baik'    => (int) $last->hasil_baik,
                'satuan_hasil'  => $last->satuan_hasil ?: $defaultUnit,
                'proses_list'   => $last->proses_labels,
                'mesin_id'      => $station === self::STATION_FINISHING ? $last->mesin_finishing_id : $last->mesin_id,
                'operator_id'   => $station === self::STATION_FINISHING ? $last->operator_finishing_id : $last->operator_id,
            ];
        }

        return [
            'found'                 => true,
            'spk_no'                => $spk->no_spk,
            'product_name'          => $spk->salesOrder?->product_name ?: ($spk->salesOrder?->itemable?->nama_barang ?: '-'),
            'customer_name'         => $spk->salesOrder?->customer?->nama_customer ?: '-',
            'target_order_pcs'      => $targetPcs,
            'est_target_meter'      => round($estTargetMeter, 1),
            'total_good_prev'       => $totalGoodPrev,
            'total_rusak_prev'      => $totalRusakPrev,
            'total_semi_waste_prev' => $totalSemiWastePrev,
            'entries_count'         => $entriesCount,
            'next_laporan_ke'       => $maxLaporanKe + 1,
            'has_final_entry'       => $hasFinal,
            'station_status'        => $stationStatus,
            'unit_code'             => $unitCode,
            'unit_suffix'           => $unitSuffix,
            'sisa_target_pcs'       => $sisaTargetPcs,
            'progress_pct'          => $progressPct,
            'last_entry'            => $lastEntryInfo,
        ];
    }

    /**
     * Ringkasan status 3 stasiun produksi dari koleksi relasi SPK yang sudah eager-loaded (tanpa N+1 query).
     *
     * @return array<string, array<string, mixed>>
     */
    public function getSpkStationSummary(MasterSpk $spk): array
    {
        return [
            self::STATION_PRINTING  => $this->summarizeStationCollection($spk->printings, 'm', (int) $spk->order_qty),
            self::STATION_DIEMAKING => $this->summarizeStationCollection($spk->diemakings, 'lbr', (int) $spk->order_qty),
            self::STATION_FINISHING => $this->summarizeStationCollection($spk->finishings, 'pcs', (int) $spk->order_qty),
        ];
    }

    /**
     * Kumpulkan data lengkap Laporan Produksi Harian lintas divisi untuk halaman web dan PDF Manager Produksi.
     *
     * @return array<string, mixed>
     */
    public function getDailyReportData(
        string $startDate,
        string $endDate,
        ?string $station = null,
        ?string $shift = null,
        ?int $spkId = null
    ): array {
        $start = Carbon::parse($startDate)->toDateString();
        $end = Carbon::parse($endDate)->toDateString();
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $stationsToLoad = ($station && in_array($station, [self::STATION_PRINTING, self::STATION_DIEMAKING, self::STATION_FINISHING], true))
            ? [$station]
            : [self::STATION_PRINTING, self::STATION_DIEMAKING, self::STATION_FINISHING];

        $entries = collect();

        if (in_array(self::STATION_PRINTING, $stationsToLoad, true)) {
            $q = Printing::with(['spk.salesOrder.customer', 'spk.salesOrder.itemable', 'mesin', 'operator', 'wastes.errorProduction', 'errorProduction'])
                ->whereDate('tanggal_entri', '>=', $start)
                ->whereDate('tanggal_entri', '<=', $end);
            if ($shift) {
                $q->where('shift', $shift);
            }
            if ($spkId) {
                $q->where('spk_id', $spkId);
            }
            foreach ($q->orderBy('tanggal_entri')->orderBy('id')->get() as $row) {
                $entries->push($this->normalizeEntryRow($row, self::STATION_PRINTING));
            }
        }

        if (in_array(self::STATION_DIEMAKING, $stationsToLoad, true)) {
            $q = DieMaking::with(['spk.salesOrder.customer', 'spk.salesOrder.itemable', 'mesin', 'operator', 'wastes.errorProduction', 'errorProduction'])
                ->whereDate('tanggal_entri', '>=', $start)
                ->whereDate('tanggal_entri', '<=', $end);
            if ($shift) {
                $q->where('shift', $shift);
            }
            if ($spkId) {
                $q->where('spk_id', $spkId);
            }
            foreach ($q->orderBy('tanggal_entri')->orderBy('id')->get() as $row) {
                $entries->push($this->normalizeEntryRow($row, self::STATION_DIEMAKING));
            }
        }

        if (in_array(self::STATION_FINISHING, $stationsToLoad, true)) {
            $q = MasterFinishing::with(['spk.salesOrder.customer', 'spk.salesOrder.itemable', 'mesinFinishing', 'operatorFinishing', 'wastes.errorProduction', 'errorProduction'])
                ->whereDate('tanggal_entri', '>=', $start)
                ->whereDate('tanggal_entri', '<=', $end);
            if ($shift) {
                $q->where('shift', $shift);
            }
            if ($spkId) {
                $q->where('spk_id', $spkId);
            }
            foreach ($q->orderBy('tanggal_entri')->orderBy('id')->get() as $row) {
                $entries->push($this->normalizeEntryRow($row, self::STATION_FINISHING));
            }
        }

        // Hitung akumulasi kumulatif s/d setiap entri per (station, spk_id) tanpa N+1 query
        $spkIdsByStation = [
            self::STATION_PRINTING  => $entries->where('station', self::STATION_PRINTING)->pluck('spk_id')->filter()->unique()->values()->all(),
            self::STATION_DIEMAKING => $entries->where('station', self::STATION_DIEMAKING)->pluck('spk_id')->filter()->unique()->values()->all(),
            self::STATION_FINISHING => $entries->where('station', self::STATION_FINISHING)->pluck('spk_id')->filter()->unique()->values()->all(),
        ];

        $cumulativeMap = $this->buildCumulativeMap($spkIdsByStation);

        $enrichedEntries = $entries->map(function (array $row) use ($cumulativeMap): array {
            $key = $row['station'] . ':' . $row['id'];
            $cumGood = $cumulativeMap[$key] ?? $row['hasil_baik'];
            $targetPcs = (int) $row['target_spk'];

            $row['akumulasi_baik'] = $cumGood;
            $row['sisa_target'] = ($row['satuan_code'] === 'pcs' && $targetPcs > 0)
                ? max(0, $targetPcs - $cumGood)
                : null;
            $row['progress_pct'] = ($row['satuan_code'] === 'pcs' && $targetPcs > 0)
                ? round(min(100.0, ($cumGood / $targetPcs) * 100.0), 1)
                : null;

            return $row;
        })->sortByDesc(fn (array $r) => $r['tanggal_raw'] . '-' . str_pad((string) $r['id'], 10, '0', STR_PAD_LEFT))->values();

        // Ringkasan KPI global & per divisi
        $byStation = [];
        foreach ([self::STATION_PRINTING, self::STATION_DIEMAKING, self::STATION_FINISHING] as $st) {
            $stRows = $enrichedEntries->where('station', $st);
            $good = (int) $stRows->sum('hasil_baik');
            $waste = (int) $stRows->sum('waste_total');
            $totalOut = $good + $waste;
            $byStation[$st] = [
                'label'       => self::stationLabel($st),
                'entries'     => $stRows->count(),
                'parsial'     => $stRows->where('status_laporan', 'parsial')->count(),
                'selesai'     => $stRows->where('status_laporan', 'selesai')->count(),
                'hasil_baik'  => $good,
                'waste_total' => $waste,
                'waste_pct'   => $totalOut > 0 ? round(($waste / $totalOut) * 100.0, 2) : 0.0,
                'unit_suffix' => $stRows->first()['satuan_unit'] ?? MasterProsesProduksi::satuanSuffix($this->defaultUnitForStation($st), 'pcs'),
            ];
        }

        // Rekap Progres SPK yang dikerjakan pada periode ini
        $allSpkIds = $enrichedEntries->pluck('spk_id')->filter()->unique()->values()->all();
        $spkProgress = collect();
        if (! empty($allSpkIds)) {
            $spks = MasterSpk::with(['salesOrder.customer', 'salesOrder.itemable', 'printings', 'diemakings', 'finishings', 'packagings', 'suratJalans'])
                ->whereIn('id', $allSpkIds)
                ->orderByDesc('id')
                ->get();

            foreach ($spks as $spk) {
                $stSummary = $this->getSpkStationSummary($spk);
                $periodRows = $enrichedEntries->where('spk_id', $spk->id);

                $spkProgress->push([
                    'spk_id'              => $spk->id,
                    'no_spk'              => $spk->no_spk,
                    'customer'            => $spk->salesOrder?->customer?->nama_customer ?? '-',
                    'produk'              => $spk->salesOrder?->product_name ?: ($spk->salesOrder?->itemable?->nama_barang ?: '-'),
                    'order_qty'           => (int) $spk->order_qty,
                    'status_spk'          => $spk->status ?: 'ON PROCESS',
                    'period_entries'      => $periodRows->count(),
                    'printing'            => $stSummary[self::STATION_PRINTING],
                    'diemaking'           => $stSummary[self::STATION_DIEMAKING],
                    'finishing'           => $stSummary[self::STATION_FINISHING],
                    'total_packed'        => (int) $spk->total_good_packed,
                    'completion_rate'     => (float) $spk->completion_rate,
                ]);
            }
        }

        // Rekap performa per Mesin & per Operator
        $machineStats = $this->aggregateByGroup($enrichedEntries, 'mesin');
        $operatorStats = $this->aggregateByGroup($enrichedEntries, 'operator');

        return [
            'period' => [
                'start'   => $start,
                'end'     => $end,
                'station' => $station,
                'shift'   => $shift,
                'spk_id'  => $spkId,
            ],
            'summary' => [
                'total_entries'   => $enrichedEntries->count(),
                'parsial_count'   => $enrichedEntries->where('status_laporan', 'parsial')->count(),
                'selesai_count'   => $enrichedEntries->where('status_laporan', 'selesai')->count(),
                'spk_count'       => count($allSpkIds),
                'by_station'      => $byStation,
            ],
            'entries'        => $enrichedEntries->all(),
            'spk_progress'   => $spkProgress->all(),
            'machine_stats'  => $machineStats,
            'operator_stats' => $operatorStats,
        ];
    }

    /**
     * @param  Collection<int, mixed>  $collection
     * @return array<string, mixed>
     */
    protected function summarizeStationCollection(Collection $collection, string $defaultUnit, int $orderQty): array
    {
        $count = $collection->count();
        $good = (int) $collection->sum('hasil_baik');
        $rusak = (int) $collection->sum('hasil_rusak');
        $semi = (int) $collection->sum('semi_waste');
        $hasFinal = $collection->contains(fn ($r) => ($r->status_laporan ?? '') === 'selesai');
        $last = $collection->sortBy('id')->last();
        $unitCode = $last?->satuan_hasil ?: $defaultUnit;
        $unitSuffix = MasterProsesProduksi::satuanSuffix($unitCode, $defaultUnit);

        $status = 'belum_mulai';
        if ($count > 0) {
            $status = $hasFinal ? 'selesai' : 'parsial';
        }

        $pct = ($unitCode === 'pcs' && $orderQty > 0)
            ? round(min(100.0, ($good / $orderQty) * 100.0), 1)
            : null;

        return [
            'count'       => $count,
            'good'        => $good,
            'waste'       => $rusak + $semi,
            'status'      => $status,
            'unit_code'   => $unitCode,
            'unit_suffix' => $unitSuffix,
            'pct'         => $pct,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function normalizeEntryRow(Printing|DieMaking|MasterFinishing $row, string $station): array
    {
        $defaultUnit = $this->defaultUnitForStation($station);
        $unitCode = $row->satuan_hasil ?: $defaultUnit;
        $unitSuffix = MasterProsesProduksi::satuanSuffix($unitCode, $defaultUnit);

        $mesin = $station === self::STATION_FINISHING
            ? ($row->mesinFinishing?->nama_mesin ?? '-')
            : ($row->mesin?->nama_mesin ?? '-');

        $operator = $station === self::STATION_FINISHING
            ? ($row->operatorFinishing?->nama_operator ?? '-')
            : ($row->operator?->nama_operator ?? '-');

        $wasteNotes = '-';
        if ($row->wastes && $row->wastes->isNotEmpty()) {
            $wasteNotes = $row->wastes->map(function ($w) use ($unitSuffix) {
                $name = $w->errorProduction?->nama_error ?? '-';
                $qty = rtrim(rtrim(number_format((float) $w->qty_waste, 2, ',', '.'), '0'), ',');

                return "{$name} ({$qty} {$unitSuffix})";
            })->implode(', ');
        } elseif ($row->errorProduction) {
            $wasteNotes = $row->errorProduction->nama_error;
        }

        $good = (int) ($row->hasil_baik ?? 0);
        $rusak = (int) ($row->hasil_rusak ?? 0);
        $semi = (int) ($row->semi_waste ?? 0);

        $jamRange = null;
        if ($row->jam_mulai || $row->jam_selesai) {
            $jm = $row->jam_mulai ? substr((string) $row->jam_mulai, 0, 5) : '-';
            $js = $row->jam_selesai ? substr((string) $row->jam_selesai, 0, 5) : '-';
            $jamRange = "{$jm} - {$js}";
        }

        return [
            'id'                  => $row->id,
            'station'             => $station,
            'station_label'       => self::stationLabel($station),
            'spk_id'              => $row->spk_id,
            'no_spk'              => $row->spk?->no_spk ?? '-',
            'customer'            => $row->spk?->salesOrder?->customer?->nama_customer ?? '-',
            'produk'              => $row->spk?->salesOrder?->product_name ?: ($row->spk?->salesOrder?->itemable?->nama_barang ?: '-'),
            'target_spk'          => (int) ($row->spk?->order_qty ?? 0),
            'tanggal_raw'         => $row->tanggal_entri ? $row->tanggal_entri->toDateString() : ($row->created_at?->toDateString() ?? ''),
            'tanggal_fmt'         => $row->tanggal_entri ? $row->tanggal_entri->format('d/m/Y') : '-',
            'shift'               => $row->shift ?: 'Shift 1',
            'jam_kerja'           => $jamRange,
            'laporan_ke'          => (int) ($row->laporan_ke ?: 1),
            'mesin'               => $mesin,
            'operator'            => $operator,
            'proses'              => $row->proses_summary,
            'satuan_code'         => $unitCode,
            'satuan_unit'         => $unitSuffix,
            'hasil_baik'          => $good,
            'hasil_rusak'         => $rusak,
            'semi_waste'          => $semi,
            'waste_total'         => $rusak + $semi,
            'waste_notes'         => $wasteNotes,
            'is_tanpa_hasil_baik' => (bool) ($row->is_tanpa_hasil_baik ?? false),
            'status_laporan'      => ($row->status_laporan ?? 'parsial') === 'selesai' ? 'selesai' : 'parsial',
        ];
    }

    /**
     * Hitung running cumulative hasil_baik per (station, spk_id) dari seluruh riwayat SPK.
     *
     * @param  array<string, array<int, int>>  $spkIdsByStation
     * @return array<string, int>
     */
    protected function buildCumulativeMap(array $spkIdsByStation): array
    {
        $map = [];

        $sources = [
            self::STATION_PRINTING  => Printing::class,
            self::STATION_DIEMAKING => DieMaking::class,
            self::STATION_FINISHING => MasterFinishing::class,
        ];

        foreach ($sources as $station => $modelClass) {
            $ids = $spkIdsByStation[$station] ?? [];
            if (empty($ids)) {
                continue;
            }

            $rows = $modelClass::query()
                ->select(['id', 'spk_id', 'tanggal_entri', 'hasil_baik'])
                ->whereIn('spk_id', $ids)
                ->orderBy('spk_id')
                ->orderBy('tanggal_entri')
                ->orderBy('id')
                ->get();

            $running = [];
            foreach ($rows as $r) {
                $spkKey = (int) $r->spk_id;
                $running[$spkKey] = ($running[$spkKey] ?? 0) + (int) ($r->hasil_baik ?? 0);
                $map["{$station}:{$r->id}"] = $running[$spkKey];
            }
        }

        return $map;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $entries
     * @return array<int, array<string, mixed>>
     */
    protected function aggregateByGroup(Collection $entries, string $field): array
    {
        return $entries
            ->groupBy(fn (array $r) => $r['station'] . '|' . ($r[$field] ?: '-'))
            ->map(function (Collection $group) use ($field): array {
                $first = $group->first();
                $good = (int) $group->sum('hasil_baik');
                $waste = (int) $group->sum('waste_total');
                $total = $good + $waste;

                return [
                    'station'       => $first['station'],
                    'station_label' => $first['station_label'],
                    'name'          => $first[$field] ?: '-',
                    'entries'       => $group->count(),
                    'spk_count'     => $group->pluck('spk_id')->unique()->count(),
                    'hasil_baik'    => $good,
                    'waste_total'   => $waste,
                    'waste_pct'     => $total > 0 ? round(($waste / $total) * 100.0, 2) : 0.0,
                    'unit_suffix'   => $first['satuan_unit'],
                ];
            })
            ->sortByDesc('hasil_baik')
            ->values()
            ->all();
    }

    protected function resolveEstimatedPrintingMeter(MasterSpk $spk): float
    {
        $oc = $spk->salesOrder?->orderConfirmation;
        if (! $oc || $oc->items->isEmpty()) {
            return 0.0;
        }

        $fgId = $spk->salesOrder?->itemable_id;
        $matched = $oc->items->first(fn ($it) => $fgId && (int) $it->finish_good_item_id === (int) $fgId)
            ?? $oc->items->first();

        if (! $matched) {
            return 0.0;
        }

        if ((float) ($matched->kebutuhan_kertas_meter ?? 0) > 0) {
            return (float) $matched->kebutuhan_kertas_meter;
        }

        $hpp = is_array($matched->kalkulasi_hpp_data) ? $matched->kalkulasi_hpp_data : [];

        return (float) ($hpp['total_panjang_bahan'] ?? 0);
    }

    protected function defaultUnitForStation(string $station): string
    {
        return match ($station) {
            self::STATION_PRINTING  => 'm',
            self::STATION_DIEMAKING => 'lbr',
            default                 => 'pcs',
        };
    }
}
