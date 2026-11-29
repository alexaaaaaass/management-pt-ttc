<?php

namespace Tests\Feature;

use App\Jobs\GenerateMonthlyPayrollJob;
use App\Models\Gaji;
use App\Models\Karyawan;
use App\Services\HR\PayrollService;
use Filament\Facades\Filament;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PerformanceOptimizationTest extends TestCase
{
    use DatabaseTransactions;

    public function test_composite_performance_indexes_exist_on_heavy_tables(): void
    {
        $expected = [
            'coa_movements'     => ['idx_coa_mov_tanggal_coa', 'idx_coa_mov_reftype_tanggal'],
            'invoices'          => ['idx_invoices_sisa_tgl', 'idx_invoices_status_tgl'],
            'po_billings'       => ['idx_po_billings_src_tgl'],
            'absensis'          => ['idx_absensis_kar_scan', 'idx_absensis_pin_scan'],
            'gajis'             => ['idx_gajis_periode_status', 'idx_gajis_kar_periode'],
            'cutis'             => ['idx_cutis_status_mulai'],
            'izins'             => ['idx_izins_status_tgl'],
            'lemburs'           => ['idx_lemburs_status_tgl'],
            'peng_pinjamans'    => ['idx_pinjamans_status_tgl'],
            'imr_printing'      => ['idx_imr_status_created', 'idx_imr_plate_pending'],
            'sales_orders'      => ['idx_so_type_itemable'],
            'packagings'        => ['idx_pkg_spk_transfer'],
            'subcount_in_items' => ['idx_sub_in_out_spk', 'idx_sub_in_out_asal'],
        ];

        foreach ($expected as $table => $indexNames) {
            $existing = collect(DB::select("SHOW INDEX FROM `{$table}`"))
                ->pluck('Key_name')
                ->unique()
                ->all();

            foreach ($indexNames as $indexName) {
                $this->assertContains($indexName, $existing, "Composite index {$indexName} tidak ditemukan pada tabel {$table}.");
            }
        }
    }

    public function test_filament_admin_panel_has_spa_mode_enabled_with_pdf_exceptions(): void
    {
        $panel = Filament::getPanel('admin');

        $this->assertTrue($panel->hasSpaMode(), 'Filament Admin panel harus mengaktifkan SPA Mode.');
        $exceptions = $panel->getSpaUrlExceptions();
        $this->assertContains('*/pdf/*', $exceptions);
        $this->assertContains('*/preview*', $exceptions);
        $this->assertContains('*/download*', $exceptions);
    }

    public function test_generate_monthly_payroll_job_is_queueable_and_idempotent(): void
    {
        $job = new GenerateMonthlyPayrollJob(
            periode: '2099-12',
            tipeGaji: 'Bulanan',
            tanggalMulai: '2099-11-26',
            tanggalSelesai: '2099-12-25',
            tanggalPembayaran: '2099-12-28',
        );

        $this->assertInstanceOf(ShouldQueue::class, $job);

        // 1. Verifikasi bisa di-push ke Queue secara async
        Queue::fake();
        dispatch($job);
        Queue::assertPushed(GenerateMonthlyPayrollJob::class, function (GenerateMonthlyPayrollJob $pushed) {
            return $pushed->periode === '2099-12' && $pushed->tipeGaji === 'Bulanan';
        });

        // 2. Verifikasi eksekusi idempotent (tidak menduplikasi slip Bulanan pada run kedua)
        $activeBulanan = Karyawan::where('status_pegawai', 'Aktif')->where('tipe_gaji', 'Bulanan')->count();
        $firstCount = $job->handle(app(PayrollService::class));
        $this->assertEquals($activeBulanan, $firstCount);

        $secondCount = $job->handle(app(PayrollService::class));
        $this->assertEquals(0, $secondCount, 'Run kedua GenerateMonthlyPayrollJob tidak boleh membuat slip Bulanan duplikat.');
        $this->assertEquals($activeBulanan, Gaji::where('periode', '2099-12')->where('tipe_payroll', 'Bulanan')->count());
    }
}
