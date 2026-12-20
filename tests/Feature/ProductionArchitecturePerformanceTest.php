<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\AdminResource\Widgets\PemasukanChart;
use App\Filament\Admin\Resources\AdminResource\Widgets\PengeluaranChart;
use App\Filament\Admin\Resources\FinishGoodStockResource\Pages\ListFinishGoodStocks;
use App\Filament\Admin\Resources\KaryawanResource\Pages\ListKaryawans;
use App\Filament\Admin\Resources\MasterItemResource\Pages\ListMasterItems;
use App\Filament\Admin\Resources\PackagingResource\Pages\ListPackagings;
use App\Filament\Admin\Resources\UserResource\Pages\ListUsers;
use App\Filament\Admin\Widgets\OrderOperationsOverview;
use App\Filament\Admin\Widgets\PracetakOverviewWidget;
use App\Filament\Admin\Widgets\PracetakStageChart;
use App\Filament\Admin\Widgets\PracetakStockChart;
use App\Filament\Admin\Widgets\StatistikPembelianChart;
use App\Filament\Admin\Widgets\StatistikPenjualanChart;
use App\Filament\Admin\Widgets\StatsOverview;
use App\Models\User;
use App\Services\Dashboard\RoleDashboardService;
use App\Support\AppCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use ReflectionProperty;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductionArchitecturePerformanceTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->admin = User::factory()->create(['name' => 'Perf Admin Test']);
        $role = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $this->admin->assignRole($role);
        $this->actingAs($this->admin);
    }

    public function test_all_dashboard_and_chart_widgets_disable_5s_background_polling(): void
    {
        $widgets = [
            OrderOperationsOverview::class,
            StatsOverview::class,
            StatistikPenjualanChart::class,
            StatistikPembelianChart::class,
            PemasukanChart::class,
            PengeluaranChart::class,
            PracetakOverviewWidget::class,
            PracetakStageChart::class,
            PracetakStockChart::class,
        ];

        foreach ($widgets as $widgetClass) {
            $prop = new ReflectionProperty($widgetClass, 'pollingInterval');
            $prop->setAccessible(true);
            $this->assertNull(
                $prop->getValue(),
                "Widget {$widgetClass} masih mengaktifkan pollingInterval bawaan 5s!"
            );
        }
    }

    public function test_schema_metadata_and_widget_cache_avoid_repeated_queries(): void
    {
        AppCache::clearRequestMemo();

        // Warm first call
        $this->assertTrue(AppCache::hasTable('invoices'));
        $this->assertTrue(AppCache::hasColumn('sales_orders', 'fulfillment_type'));

        // Subsequent calls within request must trigger ZERO SQL queries
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->assertTrue(AppCache::hasTable('invoices'));
        $this->assertTrue(AppCache::hasColumn('sales_orders', 'fulfillment_type'));
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();

        // Versioned widget cache invalidates in O(1)
        $runs = 0;
        $v1 = AppCache::rememberWidget('unit_probe', function () use (&$runs) {
            $runs++;
            return 'first';
        });
        $v2 = AppCache::rememberWidget('unit_probe', function () use (&$runs) {
            $runs++;
            return 'second';
        });
        $this->assertSame('first', $v1);
        $this->assertSame('first', $v2);
        $this->assertSame(1, $runs);

        AppCache::forgetWidgets();
        $v3 = AppCache::rememberWidget('unit_probe', function () use (&$runs) {
            $runs++;
            return 'after_invalidation';
        });
        $this->assertSame('after_invalidation', $v3);
        $this->assertSame(2, $runs);
    }

    public function test_role_dashboard_service_and_widget_rendering_work_cleanly_with_cache(): void
    {
        AppCache::flushAll();

        $dashboard = app(RoleDashboardService::class)->buildForUser($this->admin);
        $this->assertCount(4, $dashboard['kpis']);
        $this->assertSame(AppCache::badgeNpbPending(), AppCache::badgeNpbApprovalPending());

        // Render key dashboard widgets without errors
        Livewire::test(OrderOperationsOverview::class)->assertSuccessful();
        Livewire::test(StatsOverview::class)->assertSuccessful();
        Livewire::test(StatistikPenjualanChart::class)->assertSuccessful();
        Livewire::test(StatistikPembelianChart::class)->assertSuccessful();
        Livewire::test(PemasukanChart::class)->assertSuccessful();
        Livewire::test(PengeluaranChart::class)->assertSuccessful();
    }

    public function test_eager_loaded_filament_tables_render_without_errors_or_mount_sync(): void
    {
        Livewire::test(ListMasterItems::class)->assertSuccessful();
        Livewire::test(ListKaryawans::class)->assertSuccessful();
        Livewire::test(ListUsers::class)->assertSuccessful();
        Livewire::test(ListPackagings::class)->assertSuccessful();
        Livewire::test(ListFinishGoodStocks::class)->assertSuccessful();
    }
}
