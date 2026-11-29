<?php

namespace App\Services\Finance;

use App\Models\CoaMonthlyBalance;
use App\Models\CoaMovement;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Materialized Read-Model (CQRS Ringan) untuk ringkasan mutasi COA bulanan.
 *
 * Mempercepat Laporan Laba Rugi, Neraca, dan Trial Balance agar tidak perlu
 * memindai puluhan/ratusan ribu baris `coa_movements` di setiap permintaan laporan.
 */
class CoaMonthlyBalanceService
{
    protected static ?bool $tableExistsCache = null;

    public function isAvailable(): bool
    {
        if (self::$tableExistsCache === null) {
            self::$tableExistsCache = Schema::hasTable('coa_monthly_balances');
        }

        return self::$tableExistsCache;
    }

    /**
     * Sinkronisasi ulang satu bucket (coa_id, YYYY-MM) secara presisi dari coa_movements.
     */
    public function refreshBucket(int $coaId, string $periode): void
    {
        if (! $this->isAvailable() || ! preg_match('/^\d{4}-\d{2}$/', $periode)) {
            return;
        }

        $start = Carbon::createFromFormat('Y-m-d', $periode . '-01')->startOfMonth()->toDateString();
        $end = Carbon::createFromFormat('Y-m-d', $periode . '-01')->endOfMonth()->toDateString();

        $agg = CoaMovement::query()
            ->where('coa_id', $coaId)
            ->where('tanggal', '>=', $start)
            ->where('tanggal', '<=', $end)
            ->selectRaw('COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
            ->first();

        $txCount = (int) ($agg->tx_count ?? 0);

        if ($txCount <= 0) {
            CoaMonthlyBalance::where('coa_id', $coaId)
                ->where('periode', $periode)
                ->delete();

            return;
        }

        CoaMonthlyBalance::updateOrCreate(
            ['coa_id' => $coaId, 'periode' => $periode],
            [
                'total_debit'  => round((float) $agg->total_debit, 2),
                'total_kredit' => round((float) $agg->total_kredit, 2),
                'tx_count'     => $txCount,
            ]
        );
    }

    /**
     * Bangun ulang seluruh tabel coa_monthly_balances secara atomik dari coa_movements.
     */
    public function rebuildAll(): int
    {
        if (! $this->isAvailable()) {
            return 0;
        }

        return DB::transaction(function () {
            DB::table('coa_monthly_balances')->delete();

            $now = now()->toDateTimeString();
            DB::statement("
                INSERT INTO coa_monthly_balances (coa_id, periode, total_debit, total_kredit, tx_count, created_at, updated_at)
                SELECT
                    coa_id,
                    DATE_FORMAT(tanggal, '%Y-%m') AS periode,
                    ROUND(COALESCE(SUM(debit), 0), 2) AS total_debit,
                    ROUND(COALESCE(SUM(kredit), 0), 2) AS total_kredit,
                    COUNT(*) AS tx_count,
                    ? AS created_at,
                    ? AS updated_at
                FROM coa_movements
                WHERE tanggal IS NOT NULL
                GROUP BY coa_id, DATE_FORMAT(tanggal, '%Y-%m')
            ", [$now, $now]);

            return (int) DB::table('coa_monthly_balances')->count();
        });
    }

    /**
     * Agregasi mutasi seluruh waktu per COA (untuk Trial Balance).
     *
     * @return Collection<int, object>
     */
    public function getAllTimeAggregates(): Collection
    {
        if ($this->shouldUseReadModel()) {
            return CoaMonthlyBalance::query()
                ->selectRaw('coa_id, COALESCE(SUM(total_debit), 0) as total_debit, COALESCE(SUM(total_kredit), 0) as total_kredit, COALESCE(SUM(tx_count), 0) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
        }

        return CoaMovement::query()
            ->selectRaw('coa_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');
    }

    /**
     * Agregasi mutasi kumulatif hingga tanggal tertentu (untuk Laporan Neraca / Balance Sheet).
     * Menggunakan hybrid read-model: bulan-bulan penuh dari `coa_monthly_balances` + sisa hari bulan berjalan dari `coa_movements`.
     *
     * @return Collection<int, object>
     */
    public function getAggregatesUpToDate(string $asOfDate): Collection
    {
        $end = Carbon::parse($asOfDate);

        if (! $this->shouldUseReadModel()) {
            return CoaMovement::query()
                ->where('tanggal', '<=', $end->toDateString())
                ->selectRaw('coa_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
        }

        $endMonth = $end->format('Y-m');

        // Jika tanggal akhir adalah hari terakhir bulan, 100% langsung dari read-model!
        if ($end->isSameDay($end->copy()->endOfMonth())) {
            return CoaMonthlyBalance::query()
                ->where('periode', '<=', $endMonth)
                ->selectRaw('coa_id, COALESCE(SUM(total_debit), 0) as total_debit, COALESCE(SUM(total_kredit), 0) as total_kredit, COALESCE(SUM(tx_count), 0) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
        }

        // Hybrid: seluruh bulan sebelum bulan berjalan (read-model) + hari 1 s/d $end di bulan berjalan (indexed coa_movements)
        $priorMonths = CoaMonthlyBalance::query()
            ->where('periode', '<', $endMonth)
            ->selectRaw('coa_id, COALESCE(SUM(total_debit), 0) as total_debit, COALESCE(SUM(total_kredit), 0) as total_kredit, COALESCE(SUM(tx_count), 0) as tx_count')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');

        $currentMonthSlice = CoaMovement::query()
            ->where('tanggal', '>=', $end->copy()->startOfMonth()->toDateString())
            ->where('tanggal', '<=', $end->toDateString())
            ->selectRaw('coa_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');

        return $this->mergeAggregateMaps($priorMonths, $currentMonthSlice);
    }

    /**
     * Agregasi mutasi dalam rentang tanggal tertentu (untuk Laporan Laba Rugi / Income Statement).
     *
     * @return Collection<int, object>
     */
    public function getAggregatesForDateRange(string $startDate, string $endDate): Collection
    {
        $start = Carbon::parse($startDate);
        $end = Carbon::parse($endDate);

        if ($start->gt($end)) {
            return collect();
        }

        if (! $this->shouldUseReadModel()) {
            return CoaMovement::query()
                ->where('tanggal', '>=', $start->toDateString())
                ->where('tanggal', '<=', $end->toDateString())
                ->selectRaw('coa_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
        }

        $isStartFullMonth = $start->isSameDay($start->copy()->startOfMonth());
        $isEndFullMonth = $end->isSameDay($end->copy()->endOfMonth());

        // Kasus umum (Bulan Ini / Bulan Lalu / Kuartal / Tahun): 100% dari coa_monthly_balances
        if ($isStartFullMonth && $isEndFullMonth) {
            return CoaMonthlyBalance::query()
                ->where('periode', '>=', $start->format('Y-m'))
                ->where('periode', '<=', $end->format('Y-m'))
                ->selectRaw('coa_id, COALESCE(SUM(total_debit), 0) as total_debit, COALESCE(SUM(total_kredit), 0) as total_kredit, COALESCE(SUM(tx_count), 0) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
        }

        // Jika dalam bulan yang sama (sebagian bulan), cukup scan 1 bulan di indexed coa_movements
        if ($start->format('Y-m') === $end->format('Y-m')) {
            return CoaMovement::query()
                ->where('tanggal', '>=', $start->toDateString())
                ->where('tanggal', '<=', $end->toDateString())
                ->selectRaw('coa_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
        }

        // Rentang lintas bulan dengan batas tanggal tengah bulan: gabungkan bulan penuh (read-model) + batas parsial
        $merged = collect();

        $fullStartMonth = $isStartFullMonth ? $start->copy() : $start->copy()->addMonthNoOverflow()->startOfMonth();
        $fullEndMonth = $isEndFullMonth ? $end->copy() : $end->copy()->subMonthNoOverflow()->endOfMonth();

        if ($fullStartMonth->lte($fullEndMonth)) {
            $interior = CoaMonthlyBalance::query()
                ->where('periode', '>=', $fullStartMonth->format('Y-m'))
                ->where('periode', '<=', $fullEndMonth->format('Y-m'))
                ->selectRaw('coa_id, COALESCE(SUM(total_debit), 0) as total_debit, COALESCE(SUM(total_kredit), 0) as total_kredit, COALESCE(SUM(tx_count), 0) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
            $merged = $this->mergeAggregateMaps($merged, $interior);
        }

        if (! $isStartFullMonth) {
            $headSlice = CoaMovement::query()
                ->where('tanggal', '>=', $start->toDateString())
                ->where('tanggal', '<=', $start->copy()->endOfMonth()->toDateString())
                ->selectRaw('coa_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
            $merged = $this->mergeAggregateMaps($merged, $headSlice);
        }

        if (! $isEndFullMonth) {
            $tailSlice = CoaMovement::query()
                ->where('tanggal', '>=', $end->copy()->startOfMonth()->toDateString())
                ->where('tanggal', '<=', $end->toDateString())
                ->selectRaw('coa_id, COALESCE(SUM(debit), 0) as total_debit, COALESCE(SUM(kredit), 0) as total_kredit, COUNT(*) as tx_count')
                ->groupBy('coa_id')
                ->get()
                ->keyBy('coa_id');
            $merged = $this->mergeAggregateMaps($merged, $tailSlice);
        }

        return $merged;
    }

    protected function shouldUseReadModel(): bool
    {
        if (! $this->isAvailable()) {
            return false;
        }

        // Jika read-model kosong padahal coa_movements punya data, fallback aman agar laporan tidak pernah kosong
        if (! CoaMonthlyBalance::query()->exists() && CoaMovement::query()->exists()) {
            return false;
        }

        return true;
    }

    /**
     * @param Collection<int, object> $a
     * @param Collection<int, object> $b
     * @return Collection<int, object>
     */
    protected function mergeAggregateMaps(Collection $a, Collection $b): Collection
    {
        $result = collect();

        foreach ([$a, $b] as $map) {
            foreach ($map as $coaId => $row) {
                $existing = $result->get($coaId);
                if (! $existing) {
                    $result->put($coaId, (object) [
                        'coa_id'       => (int) $coaId,
                        'total_debit'  => round((float) ($row->total_debit ?? 0), 2),
                        'total_kredit' => round((float) ($row->total_kredit ?? 0), 2),
                        'tx_count'     => (int) ($row->tx_count ?? 0),
                    ]);
                } else {
                    $existing->total_debit = round($existing->total_debit + (float) ($row->total_debit ?? 0), 2);
                    $existing->total_kredit = round($existing->total_kredit + (float) ($row->total_kredit ?? 0), 2);
                    $existing->tx_count += (int) ($row->tx_count ?? 0);
                }
            }
        }

        return $result;
    }
}
