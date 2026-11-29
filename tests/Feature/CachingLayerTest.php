<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\FinanceHrdSyncPage;
use App\Filament\Admin\Pages\HrdApprovalPage;
use App\Filament\Admin\Resources\IssueMaterialResource;
use App\Filament\Admin\Resources\NpbApprovalResource;
use App\Filament\Admin\Resources\NpbRequestResource;
use App\Filament\Admin\Resources\PracetakPlateArchiveResource;
use App\Filament\Admin\Resources\RoleResource;
use App\Models\Cuti;
use App\Models\HrPayrollSetting;
use App\Models\Karyawan;
use App\Models\MasterSupplier;
use App\Models\NpbRequest;
use App\Support\AppCache;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CachingLayerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        AppCache::flushAll();
    }

    public function test_navigation_badges_execute_zero_sql_queries_on_cache_hit(): void
    {
        // Cold request: populates cache
        IssueMaterialResource::getNavigationBadge();
        NpbRequestResource::getNavigationBadge();
        NpbApprovalResource::getNavigationBadge();
        PracetakPlateArchiveResource::getNavigationBadge();
        RoleResource::getNavigationBadge();
        FinanceHrdSyncPage::getNavigationBadge();
        HrdApprovalPage::getNavigationBadge();

        // Simulate next HTTP request by clearing in-process static memo (cache store stays warm)
        AppCache::clearRequestMemo();

        DB::flushQueryLog();
        DB::enableQueryLog();

        IssueMaterialResource::getNavigationBadge();
        NpbRequestResource::getNavigationBadge();
        NpbApprovalResource::getNavigationBadge();
        PracetakPlateArchiveResource::getNavigationBadge();
        RoleResource::getNavigationBadge();
        FinanceHrdSyncPage::getNavigationBadge();
        HrdApprovalPage::getNavigationBadge();

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'Seluruh navigation badge harus dilayani dari Cache (0 SQL query pada request berikutnya).');
    }

    public function test_navigation_badge_auto_invalidates_when_npb_or_hrd_approval_changes(): void
    {
        $initialNpb = AppCache::badgeNpbPending();

        NpbRequest::create([
            'nomor_pengajuan'   => 'NPB/CACHE/TEST/' . strtoupper(uniqid()),
            'tanggal_pengajuan' => now()->toDateString(),
            'departemen_kode'   => 'KEU',
            'periode_utama'     => 'November 2026',
            'perihal'           => 'Test Auto Invalidation Badge',
            'status'            => 'DRAFT',
        ]);

        // Tanpa panggil flush manual, badge langsung naik +1
        $this->assertEquals($initialNpb + 1, AppCache::badgeNpbPending());

        // Test HRD approval badge auto-invalidation
        $karyawan = Karyawan::first();
        if ($karyawan) {
            $initialHrd = AppCache::badgeHrdApprovalPending();
            Cuti::create([
                'karyawan_id'     => $karyawan->id,
                'jenis_cuti'      => 'Cuti Tahunan',
                'tanggal_mulai'   => now()->toDateString(),
                'tanggal_selesai' => now()->toDateString(),
                'jumlah_hari'     => 1,
                'alasan'          => 'Test cache invalidation',
                'status'          => 'Pending',
            ]);
            $this->assertEquals($initialHrd + 1, AppCache::badgeHrdApprovalPending());
        }
    }

    public function test_master_data_cache_aside_serves_zero_queries_and_auto_invalidates(): void
    {
        // Cold load
        $coas = AppCache::coaAllOptions();
        $cashCoas = AppCache::coaCashBankOptions();
        $paySrcCoas = AppCache::coaPaymentSourceOptions();
        $suppliers = AppCache::supplierOptions();
        $vendors = AppCache::subcountVendorOptions();
        $setting = HrPayrollSetting::current();

        $this->assertNotEmpty($coas);
        $this->assertNotEmpty($cashCoas);
        $this->assertNotEmpty($paySrcCoas);
        $this->assertNotEmpty($suppliers);
        $this->assertNotEmpty($vendors);
        $this->assertNotNull($setting->id);

        // Simulate next HTTP request
        AppCache::clearRequestMemo();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->assertSame($coas, AppCache::coaAllOptions());
        $this->assertSame($cashCoas, AppCache::coaCashBankOptions());
        $this->assertSame($paySrcCoas, AppCache::coaPaymentSourceOptions());
        $this->assertSame($suppliers, AppCache::supplierOptions());
        $this->assertSame($vendors, AppCache::subcountVendorOptions());
        $this->assertEquals($setting->id, HrPayrollSetting::current()->id);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertCount(0, $queries, 'Data master (COA, Supplier, HrPayrollSetting) harus dilayani 0 SQL query dari cache.');

        // Mutasi MasterSupplier -> cache langsung ter-invalidate otomatis
        $newSup = MasterSupplier::create([
            'kode_supplier'  => 'SUP-TST-' . strtoupper(uniqid()),
            'nama_supplier'  => 'CV Cache Test Vendor',
            'jenis_supplier' => 'Subcount / Maklon',
        ]);

        $freshSuppliers = AppCache::supplierOptions();
        $freshVendors = AppCache::subcountVendorOptions();
        $this->assertArrayHasKey($newSup->id, $freshSuppliers);
        $this->assertArrayHasKey($newSup->id, $freshVendors);

        // Mutasi HrPayrollSetting -> cache langsung ter-invalidate otomatis
        $oldToleransi = $setting->toleransi_telat_menit;
        $newToleransi = $oldToleransi === 15 ? 12 : 15;
        $setting->update(['toleransi_telat_menit' => $newToleransi]);

        $this->assertEquals($newToleransi, HrPayrollSetting::current()->toleransi_telat_menit);
    }

    public function test_redis_session_isolation_config_and_warmup_command(): void
    {
        $this->assertEquals('default', config('permission.cache.store'));
        $this->assertArrayHasKey('session', config('database.redis'));
        $this->assertEquals('2', (string) config('database.redis.session.database'));

        $this->artisan('ttc:cache-warmup', ['--flush' => true])
            ->assertExitCode(0);
    }
}
