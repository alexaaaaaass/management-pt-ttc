<?php

namespace Tests\Feature;

use App\Models\CoaMonthlyBalance;
use App\Models\CoaMovement;
use App\Models\MasterCOA;
use App\Services\Finance\CoaMonthlyBalanceService;
use App\Services\Finance\FinancialReportService;
use App\Services\Finance\TreasuryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CoaMonthlyBalanceCqrsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_read_model_matches_raw_coa_movements_for_all_time_full_month_and_mid_month(): void
    {
        $svc = app(CoaMonthlyBalanceService::class);

        // 1. All-Time (Trial Balance) parity + uses coa_monthly_balances
        DB::flushQueryLog();
        DB::enableQueryLog();
        $cqrsAll = $svc->getAllTimeAggregates();
        $queriesAll = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertTrue(
            collect($queriesAll)->contains(fn ($q) => str_contains($q['query'], 'coa_monthly_balances')),
            'Trial Balance all-time aggregate harus membaca dari materialized table coa_monthly_balances.'
        );

        $rawAll = CoaMovement::query()
            ->selectRaw('coa_id, COALESCE(SUM(debit),0) as total_debit, COALESCE(SUM(kredit),0) as total_kredit, COUNT(*) as tx_count')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');

        $this->assertEquals($rawAll->count(), $cqrsAll->count());
        foreach ($rawAll as $coaId => $raw) {
            $cqrs = $cqrsAll->get($coaId);
            $this->assertNotNull($cqrs);
            $this->assertEquals(round((float) $raw->total_debit, 2), round((float) $cqrs->total_debit, 2));
            $this->assertEquals(round((float) $raw->total_kredit, 2), round((float) $cqrs->total_kredit, 2));
            $this->assertEquals((int) $raw->tx_count, (int) $cqrs->tx_count);
        }

        // 2. Full-month Date Range (Income Statement: 2026-01-01 s/d 2026-11-30) -> 100% from read-model
        DB::flushQueryLog();
        DB::enableQueryLog();
        $cqrsFullRange = $svc->getAggregatesForDateRange('2026-01-01', '2026-11-30');
        $queriesFull = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertFalse(
            collect($queriesFull)->contains(fn ($q) => str_contains($q['query'], 'from `coa_movements`')),
            'Rentang bulan penuh (tgl 1 s/d akhir bulan) tidak perlu memindai tabel mentah coa_movements.'
        );

        $rawFullRange = CoaMovement::query()
            ->where('tanggal', '>=', '2026-01-01')
            ->where('tanggal', '<=', '2026-11-30')
            ->selectRaw('coa_id, COALESCE(SUM(debit),0) as total_debit, COALESCE(SUM(kredit),0) as total_kredit')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');

        $this->assertEquals($rawFullRange->count(), $cqrsFullRange->count());
        foreach ($rawFullRange as $coaId => $raw) {
            $cqrs = $cqrsFullRange->get($coaId);
            $this->assertEquals(round((float) $raw->total_debit, 2), round((float) $cqrs->total_debit, 2));
            $this->assertEquals(round((float) $raw->total_kredit, 2), round((float) $cqrs->total_kredit, 2));
        }

        // 3. Mid-Month Date Range (2026-01-15 s/d 2026-11-15) -> hybrid exact match
        $cqrsMidRange = $svc->getAggregatesForDateRange('2026-01-15', '2026-11-15');
        $rawMidRange = CoaMovement::query()
            ->where('tanggal', '>=', '2026-01-15')
            ->where('tanggal', '<=', '2026-11-15')
            ->selectRaw('coa_id, COALESCE(SUM(debit),0) as total_debit, COALESCE(SUM(kredit),0) as total_kredit')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');

        $this->assertEquals($rawMidRange->count(), $cqrsMidRange->count());
        foreach ($rawMidRange as $coaId => $raw) {
            $cqrs = $cqrsMidRange->get($coaId);
            $this->assertEquals(round((float) $raw->total_debit, 2), round((float) $cqrs->total_debit, 2));
            $this->assertEquals(round((float) $raw->total_kredit, 2), round((float) $cqrs->total_kredit, 2));
        }

        // 4. Mid-Month Up-To-Date (Balance Sheet per 2026-11-15) -> hybrid exact match
        $cqrsUpTo = $svc->getAggregatesUpToDate('2026-11-15');
        $rawUpTo = CoaMovement::query()
            ->where('tanggal', '<=', '2026-11-15')
            ->selectRaw('coa_id, COALESCE(SUM(debit),0) as total_debit, COALESCE(SUM(kredit),0) as total_kredit')
            ->groupBy('coa_id')
            ->get()
            ->keyBy('coa_id');

        $this->assertEquals($rawUpTo->count(), $cqrsUpTo->count());
        foreach ($rawUpTo as $coaId => $raw) {
            $cqrs = $cqrsUpTo->get($coaId);
            $this->assertEquals(round((float) $raw->total_debit, 2), round((float) $cqrs->total_debit, 2));
            $this->assertEquals(round((float) $raw->total_kredit, 2), round((float) $cqrs->total_kredit, 2));
        }

        // 5. Smoke test seluruh laporan FinancialReportService
        $reports = app(FinancialReportService::class);
        $is = $reports->getIncomeStatement('2026-01-01', '2026-11-30');
        $bs = $reports->getBalanceSheet('2026-11-30');
        $tb = $reports->getTrialBalanceReport();

        $this->assertArrayHasKey('laba_bersih', $is);
        $this->assertArrayHasKey('total_aktiva', $bs);
        $this->assertArrayHasKey('rows', $tb);
    }

    public function test_treasury_post_and_mass_delete_auto_sync_monthly_balances(): void
    {
        $coa = MasterCOA::where('kode_akun', '502.302')->first() ?? MasterCOA::firstOrFail();
        $ts = app(TreasuryService::class);
        $testDate = '2098-07-14';
        $testPeriode = '2098-07';

        $this->assertNull(
            CoaMonthlyBalance::where('coa_id', $coa->id)->where('periode', $testPeriode)->first()
        );

        // Post mutasi baru via TreasuryService -> bucket bulanan langsung terbuat otomatis
        $ts->postMovement([
            'coa_id'         => $coa->id,
            'tanggal'        => $testDate,
            'reference_type' => 'CQRS_TEST',
            'reference_id'   => 999999,
            'reference_no'   => 'CQRS-TEST-001',
            'movement_type'  => 'DEBIT',
            'nominal'        => 1234567.89,
            'remarks'        => 'Test CQRS auto-sync insert',
        ]);

        $bucket = CoaMonthlyBalance::where('coa_id', $coa->id)->where('periode', $testPeriode)->first();
        $this->assertNotNull($bucket);
        $this->assertEquals(1234567.89, round((float) $bucket->total_debit, 2));
        $this->assertEquals(0.00, round((float) $bucket->total_kredit, 2));
        $this->assertEquals(1, (int) $bucket->tx_count);

        // Mass delete via TreasuryService::deleteMovementsFor -> bucket kosong langsung dihapus otomatis
        $ts->deleteMovementsFor('CQRS_TEST', 999999);

        $this->assertNull(
            CoaMonthlyBalance::where('coa_id', $coa->id)->where('periode', $testPeriode)->first(),
            'Bucket coa_monthly_balances harus otomatis dibersihkan saat mutasi dihapus massal via TreasuryService.'
        );
    }

    public function test_rebuild_coa_balances_command_succeeds(): void
    {
        $this->artisan('ttc:rebuild-coa-balances')
            ->assertExitCode(0);

        $this->assertGreaterThan(0, CoaMonthlyBalance::count());
    }
}
