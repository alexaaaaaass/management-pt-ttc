<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\LaporanProduksiHarianPage;
use App\Filament\Admin\Resources\DieMakingResource\Pages\ListDieMakings;
use App\Filament\Admin\Resources\MasterFinishingResource\Pages\ListMasterFinishings;
use App\Filament\Admin\Resources\PrintingResource\Pages\CreatePrinting;
use App\Filament\Admin\Resources\PrintingResource\Pages\ListPrintings;
use App\Filament\Admin\Resources\ReportProduksiResource\Pages\ListReportProduksis;
use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\DieMaking;
use App\Models\FinishGoodItem;
use App\Models\MasterFinishing;
use App\Models\MasterOperator;
use App\Models\MasterPrinting;
use App\Models\MasterSatuan;
use App\Models\MasterSpk;
use App\Models\MesinDieMaking;
use App\Models\MesinFinis;
use App\Models\OperatorDiemaking;
use App\Models\OperatorFinishing;
use App\Models\Printing;
use App\Models\SalesOrder;
use App\Models\TypeItem;
use App\Models\User;
use App\Services\Production\DailyProductionReportService;
use App\Services\Production\ProductionService;
use App\Support\TaxType;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PartialDailyProductionTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function createUserWithRole(string $roleName): User
    {
        $user = User::create([
            'name'     => 'User ' . ucfirst($roleName),
            'email'    => "prod.{$roleName}." . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole(Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']));

        return $user;
    }

    /**
     * @return array{spk: MasterSpk, mesinPrint: MasterPrinting, opPrint: MasterOperator, mesinDie: MesinDieMaking, opDie: OperatorDiemaking, mesinFin: MesinFinis, opFin: OperatorFinishing}
     */
    private function createProductionFixtures(int $orderQty = 1000, string $fulfillment = 'PRODUCTION', int $qtyToProduce = 1000): array
    {
        $suffix = substr(uniqid(), -5);

        $customer = Customer::first() ?? Customer::create([
            'kode_customer' => 'CUST-PRD-' . $suffix,
            'nama_customer' => 'Customer Produksi ' . $suffix,
        ]);
        $satuan = MasterSatuan::first() ?? MasterSatuan::create(['kode_satuan' => 'PCS-' . $suffix, 'nama_satuan' => 'Pcs']);
        $cat = CategoryItem::first() ?? CategoryItem::create(['kode_category' => 'CAT-' . $suffix, 'nama_category' => 'PRODUK']);
        $type = TypeItem::first() ?? TypeItem::create(['kode_type_item' => 'TYP-' . $suffix, 'nama_type_item' => 'Etiket', 'category_item_id' => $cat->id]);

        $fg = FinishGoodItem::create([
            'customer_id'          => $customer->id,
            'type_item_id'         => $type->id,
            'satuan_id'            => $satuan->id,
            'kode_material_produk' => 'FG-PRD-' . $suffix,
            'nama_barang'          => 'Etiket Uji Parsial ' . $suffix,
        ]);

        $so = SalesOrder::create([
            'no_sales_order'   => 'SO/PRD/' . $suffix,
            'customer_id'      => $customer->id,
            'order_type'       => 'SPK',
            'itemable_type'    => FinishGoodItem::class,
            'itemable_id'      => $fg->id,
            'product_name'     => $fg->nama_barang,
            'qty'              => $orderQty,
            'fulfillment_type' => $fulfillment,
            'qty_to_produce'   => $qtyToProduce,
            'qty_from_stock'   => max(0, $orderQty - $qtyToProduce),
            'tax_type'         => TaxType::PPN,
            'tanggal_po'       => now()->toDateString(),
        ]);

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK/PARSIAL/' . $suffix,
            'kode_ik'        => 'IK-01',
            'sales_order_id' => $so->id,
            'tax_type'       => TaxType::PPN,
            'status'         => 'ON PROCESS',
        ]);

        $mesinPrint = MasterPrinting::first() ?? MasterPrinting::create([
            'nama_mesin' => 'Flexo Test ' . $suffix,
            'jenis_mesin' => 'Flexo',
            'kapasitas' => 100,
            'proses' => 'Printing',
            'status' => true,
        ]);
        $opPrint = MasterOperator::first() ?? MasterOperator::create([
            'nama_operator' => 'Operator Print ' . $suffix,
            'status' => 1,
        ]);

        $mesinDie = MesinDieMaking::first() ?? MesinDieMaking::create([
            'nama_mesin' => 'Die Cut Test ' . $suffix,
            'jenis_mesin' => 'Auto',
            'kapasitas' => 5000,
            'proses' => 'Pond',
            'status' => 'aktif',
        ]);
        $opDie = OperatorDiemaking::first() ?? OperatorDiemaking::create([
            'nama_operator' => 'Operator Die ' . $suffix,
            'status' => 'aktif',
        ]);

        $mesinFin = MesinFinis::first() ?? MesinFinis::create([
            'nama_mesin' => 'Finishing Test ' . $suffix,
            'jenis_mesin' => 'otomatis',
            'kapasitas' => 5000,
            'proses' => 'Lem',
            'status' => '1',
        ]);
        $opFin = OperatorFinishing::first() ?? OperatorFinishing::create([
            'nama_operator' => 'Operator Fin ' . $suffix,
            'status' => 'aktif',
        ]);

        return compact('spk', 'mesinPrint', 'opPrint', 'mesinDie', 'opDie', 'mesinFin', 'opFin');
    }

    public function test_partial_daily_entries_accumulate_sequentially_and_track_remaining_target_across_all_three_stations(): void
    {
        // Uji skenario SPK dengan Partial Stock (SO 1.200, wajib produksi SPK 1.000 pcs)
        $fx = $this->createProductionFixtures(orderQty: 1200, fulfillment: 'PARTIAL_STOCK', qtyToProduce: 1000);
        $spk = $fx['spk'];
        $svc = app(DailyProductionReportService::class);

        // Printing Hari 1: 350 pcs (Parsial)
        $p1 = Printing::create([
            'spk_id'         => $spk->id,
            'mesin_id'       => $fx['mesinPrint']->id,
            'operator_id'    => $fx['opPrint']->id,
            'tanggal_entri'  => '2026-12-27',
            'shift'          => 'Shift 1',
            'proses_list'    => ['Color Printing'],
            'status_laporan' => 'parsial',
            'satuan_hasil'   => 'pcs',
            'hasil_baik'     => 350,
            'hasil_rusak'    => 10,
            'semi_waste'     => 5,
            'keterangan_spk' => 'REGULER',
        ]);
        $this->assertSame(1, (int) $p1->laporan_ke);

        $acc1 = $svc->getStationAccumulation($spk->id, DailyProductionReportService::STATION_PRINTING);
        $this->assertSame(1000, $acc1['target_order_pcs']);
        $this->assertSame(350, $acc1['total_good_prev']);
        $this->assertSame(650, $acc1['sisa_target_pcs']);
        $this->assertSame('parsial', $acc1['station_status']);
        $this->assertSame(2, $acc1['next_laporan_ke']);

        // Printing Hari 2: 400 pcs (Parsial)
        $p2 = Printing::create([
            'spk_id'         => $spk->id,
            'mesin_id'       => $fx['mesinPrint']->id,
            'operator_id'    => $fx['opPrint']->id,
            'tanggal_entri'  => '2026-12-28',
            'shift'          => 'Shift 2',
            'proses_list'    => ['Color Printing'],
            'status_laporan' => 'parsial',
            'satuan_hasil'   => 'pcs',
            'hasil_baik'     => 400,
            'hasil_rusak'    => 5,
            'semi_waste'     => 0,
            'keterangan_spk' => 'REGULER',
        ]);
        $this->assertSame(2, (int) $p2->laporan_ke);

        // Printing Hari 3: 250 pcs (Selesai -> total 1.000 pcs)
        $p3 = Printing::create([
            'spk_id'         => $spk->id,
            'mesin_id'       => $fx['mesinPrint']->id,
            'operator_id'    => $fx['opPrint']->id,
            'tanggal_entri'  => '2026-12-29',
            'shift'          => 'Shift 1',
            'proses_list'    => ['Color Printing'],
            'status_laporan' => 'selesai',
            'satuan_hasil'   => 'pcs',
            'hasil_baik'     => 250,
            'hasil_rusak'    => 0,
            'semi_waste'     => 0,
            'keterangan_spk' => 'REGULER',
        ]);
        $this->assertSame(3, (int) $p3->laporan_ke);

        $acc3 = $svc->getStationAccumulation($spk->id, DailyProductionReportService::STATION_PRINTING);
        $this->assertSame(1000, $acc3['total_good_prev']);
        $this->assertSame(0, $acc3['sisa_target_pcs']);
        $this->assertSame('selesai', $acc3['station_status']);

        // Die Making parsial 300 pcs
        $d1 = DieMaking::create([
            'spk_id'         => $spk->id,
            'mesin_id'       => $fx['mesinDie']->id,
            'operator_id'    => $fx['opDie']->id,
            'tanggal_entri'  => '2026-12-28',
            'shift'          => 'Shift 1',
            'proses_list'    => ['Pond / Die-Cutting'],
            'status_laporan' => 'parsial',
            'satuan_hasil'   => 'pcs',
            'hasil_baik'     => 300,
            'hasil_rusak'    => 4,
            'semi_waste'     => 0,
            'keterangan_spk' => 'Reguler',
        ]);
        $this->assertSame(1, (int) $d1->laporan_ke);

        // Finishing parsial 300 pcs -> harus langsung terbaca di MasterSpk untuk Packaging
        $f1 = MasterFinishing::create([
            'spk_id'                => $spk->id,
            'mesin_finishing_id'    => $fx['mesinFin']->id,
            'operator_finishing_id' => $fx['opFin']->id,
            'tanggal_entri'         => '2026-12-29',
            'shift'                 => 'Shift 1',
            'proses_list'           => ['Lem / Folder Gluer'],
            'status_laporan'        => 'parsial',
            'satuan_hasil'          => 'pcs',
            'hasil_baik'            => 300,
            'hasil_rusak'           => 2,
            'semi_waste'            => 0,
            'keterangan_spk'        => 'reguler',
        ]);
        $this->assertSame(1, (int) $f1->laporan_ke);

        $freshSpk = $spk->fresh(['printings', 'diemakings', 'finishings', 'packagings', 'salesOrder']);
        $this->assertSame(300, $freshSpk->total_finishing_good);
        $this->assertSame(300, $freshSpk->unpacked_finishing_qty);

        // ProductionService::getProductionProgress harus pakai order_qty (1000), bukan SO qty (1200)
        $progress = app(ProductionService::class)->getProductionProgress($freshSpk);
        $this->assertSame(1000, $progress['order_qty']);
        $this->assertSame(1000, $progress['printing_good']);
        $this->assertSame('selesai', $progress['printing_status']);
        $this->assertSame(3, $progress['printing_entries']);
        $this->assertSame('parsial', $progress['diemaking_status']);
        $this->assertSame('parsial', $progress['finishing_status']);
    }

    public function test_hasil_baik_validation_enforces_positive_output_unless_setting_mode_with_waste(): void
    {
        $admin = $this->createUserWithRole('super_admin');
        $this->actingAs($admin);

        $fx = $this->createProductionFixtures(orderQty: 1000, fulfillment: 'PRODUCTION', qtyToProduce: 1000);

        // 1. Hasil Baik = 0 tanpa toggle setting -> HARUS ditolak
        Livewire::test(CreatePrinting::class)
            ->fillForm([
                'spk_id'              => $fx['spk']->id,
                'mesin_id'            => $fx['mesinPrint']->id,
                'operator_id'         => $fx['opPrint']->id,
                'tanggal_entri'       => '2026-12-29',
                'shift'               => 'Shift 1',
                'status_laporan'      => 'parsial',
                'keterangan_spk'      => 'REGULER',
                'proses_list'         => ['Color Printing'],
                'satuan_hasil'        => 'pcs',
                'is_tanpa_hasil_baik' => false,
                'hasil_baik'          => 0,
                'hasil_rusak'         => 0,
                'semi_waste'          => 0,
            ])
            ->call('create')
            ->assertHasFormErrors(['hasil_baik']);

        // 2. Toggle setting aktif tetapi waste = 0 -> HARUS ditolak
        Livewire::test(CreatePrinting::class)
            ->fillForm([
                'spk_id'              => $fx['spk']->id,
                'mesin_id'            => $fx['mesinPrint']->id,
                'operator_id'         => $fx['opPrint']->id,
                'tanggal_entri'       => '2026-12-29',
                'shift'               => 'Shift 1',
                'status_laporan'      => 'parsial',
                'keterangan_spk'      => 'Trial setting warna awal',
                'proses_list'         => ['Color Printing'],
                'satuan_hasil'        => 'pcs',
                'is_tanpa_hasil_baik' => true,
                'hasil_baik'          => 0,
                'hasil_rusak'         => 0,
                'semi_waste'          => 0,
            ])
            ->call('create')
            ->assertHasFormErrors(['hasil_baik']);

        // 3. Toggle setting aktif dengan hasil_rusak > 0 -> LOLOS
        Livewire::test(CreatePrinting::class)
            ->fillForm([
                'spk_id'              => $fx['spk']->id,
                'mesin_id'            => $fx['mesinPrint']->id,
                'operator_id'         => $fx['opPrint']->id,
                'tanggal_entri'       => '2026-12-29',
                'shift'               => 'Shift 1',
                'status_laporan'      => 'parsial',
                'keterangan_spk'      => 'Setting warna awal 25 pcs',
                'proses_list'         => ['Color Printing'],
                'satuan_hasil'        => 'pcs',
                'is_tanpa_hasil_baik' => true,
                'hasil_baik'          => 0,
                'hasil_rusak'         => 25,
                'semi_waste'          => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        // 4. Input hasil baik parsial 450 pcs -> LOLOS dengan laporan_ke = 2
        Livewire::test(CreatePrinting::class)
            ->fillForm([
                'spk_id'              => $fx['spk']->id,
                'mesin_id'            => $fx['mesinPrint']->id,
                'operator_id'         => $fx['opPrint']->id,
                'tanggal_entri'       => '2026-12-29',
                'shift'               => 'Shift 2',
                'status_laporan'      => 'parsial',
                'keterangan_spk'      => 'REGULER',
                'proses_list'         => ['Color Printing'],
                'satuan_hasil'        => 'pcs',
                'is_tanpa_hasil_baik' => false,
                'hasil_baik'          => 450,
                'hasil_rusak'         => 5,
                'semi_waste'          => 0,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('printings', [
            'spk_id'         => $fx['spk']->id,
            'shift'          => 'Shift 2',
            'hasil_baik'     => 450,
            'status_laporan' => 'parsial',
            'laporan_ke'     => 2,
        ]);
    }

    public function test_daily_production_report_service_page_pdf_and_rbac_isolation(): void
    {
        $fx = $this->createProductionFixtures(orderQty: 1000, fulfillment: 'PRODUCTION', qtyToProduce: 1000);
        $spk = $fx['spk'];
        $today = '2026-12-29';

        Printing::create([
            'spk_id'         => $spk->id,
            'mesin_id'       => $fx['mesinPrint']->id,
            'operator_id'    => $fx['opPrint']->id,
            'tanggal_entri'  => $today,
            'shift'          => 'Shift 1',
            'proses_list'    => ['Color Printing'],
            'status_laporan' => 'parsial',
            'satuan_hasil'   => 'pcs',
            'hasil_baik'     => 400,
            'hasil_rusak'    => 10,
            'semi_waste'     => 0,
            'keterangan_spk' => 'REGULER',
        ]);

        DieMaking::create([
            'spk_id'         => $spk->id,
            'mesin_id'       => $fx['mesinDie']->id,
            'operator_id'    => $fx['opDie']->id,
            'tanggal_entri'  => $today,
            'shift'          => 'Shift 1',
            'proses_list'    => ['Pond / Die-Cutting'],
            'status_laporan' => 'parsial',
            'satuan_hasil'   => 'pcs',
            'hasil_baik'     => 350,
            'hasil_rusak'    => 5,
            'semi_waste'     => 0,
            'keterangan_spk' => 'Reguler',
        ]);

        MasterFinishing::create([
            'spk_id'                => $spk->id,
            'mesin_finishing_id'    => $fx['mesinFin']->id,
            'operator_finishing_id' => $fx['opFin']->id,
            'tanggal_entri'         => $today,
            'shift'                 => 'Shift 2',
            'proses_list'           => ['Lem / Folder Gluer'],
            'status_laporan'        => 'parsial',
            'satuan_hasil'          => 'pcs',
            'hasil_baik'            => 300,
            'hasil_rusak'           => 3,
            'semi_waste'            => 0,
            'keterangan_spk'        => 'reguler',
        ]);

        $report = app(DailyProductionReportService::class)->getDailyReportData(
            startDate: $today,
            endDate: $today,
            spkId: $spk->id
        );

        $this->assertSame(3, $report['summary']['total_entries']);
        $this->assertSame(3, $report['summary']['parsial_count']);
        $this->assertSame(400, $report['summary']['by_station']['printing']['hasil_baik']);
        $this->assertSame(350, $report['summary']['by_station']['diemaking']['hasil_baik']);
        $this->assertSame(300, $report['summary']['by_station']['finishing']['hasil_baik']);
        $this->assertCount(1, $report['spk_progress']);
        $this->assertNotEmpty($report['machine_stats']);
        $this->assertNotEmpty($report['operator_stats']);

        // Karyawan biasa (ESS-only) TIDAK boleh akses Laporan Produksi Harian maupun PDF-nya
        $karyawanOnly = $this->createUserWithRole('karyawan');
        $this->actingAs($karyawanOnly);
        $this->assertFalse(LaporanProduksiHarianPage::canAccess());
        $this->get(route('production.report.daily.preview', ['start_date' => $today, 'end_date' => $today]))
            ->assertForbidden();

        // Super Admin dapat mengakses semua halaman & PDF valid
        $admin = $this->createUserWithRole('super_admin');
        $this->actingAs($admin);
        $this->assertTrue(LaporanProduksiHarianPage::canAccess());

        Livewire::test(LaporanProduksiHarianPage::class)
            ->set('startDate', $today)
            ->set('endDate', $today)
            ->set('spkId', (string) $spk->id)
            ->assertOk()
            ->assertSee($spk->no_spk)
            ->call('setTab', 'spk')
            ->assertSee($spk->no_spk)
            ->call('setTab', 'performa')
            ->assertOk();

        Livewire::test(ListReportProduksis::class)->assertOk();
        Livewire::test(ListPrintings::class)->assertOk();
        Livewire::test(ListDieMakings::class)->assertOk();
        Livewire::test(ListMasterFinishings::class)->assertOk();

        $preview = $this->get(route('production.report.daily.preview', [
            'start_date' => $today,
            'end_date'   => $today,
            'spk_id'     => $spk->id,
        ]));
        $preview->assertOk();
        $preview->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $preview->getContent());

        $download = $this->get(route('production.report.daily.download', [
            'start_date' => $today,
            'end_date'   => $today,
            'spk_id'     => $spk->id,
        ]));
        $download->assertOk();
        $this->assertStringStartsWith('%PDF-', $download->getContent());
    }
}
