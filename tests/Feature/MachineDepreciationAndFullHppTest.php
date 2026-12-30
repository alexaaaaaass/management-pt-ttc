<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\MasterItemResource\Pages\ListMasterItems;
use App\Filament\Admin\Resources\MasterPrintingResource\Pages\ListMasterPrintings;
use App\Filament\Admin\Resources\MesinDieMakingResource\Pages\ListMesinDieMakings;
use App\Filament\Admin\Resources\MesinFinisResource\Pages\ListMesinFinis;
use App\Filament\Admin\Resources\OrderConfirmationResource\Pages\CreateOrderConfirmation;
use App\Filament\Admin\Resources\OrderConfirmationResource\Pages\ListOrderConfirmations;
use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\FinishGoodItem;
use App\Models\FinishGoodItemMaterial;
use App\Models\MasterDepartemen;
use App\Models\MasterItem;
use App\Models\MasterPrinting;
use App\Models\MasterSatuan;
use App\Models\MasterSupplier;
use App\Models\MesinDieMaking;
use App\Models\MesinFinis;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\TypeItem;
use App\Models\User;
use App\Services\Costing\FlexoHppCalculatorService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MachineDepreciationAndFullHppTest extends TestCase
{
    use DatabaseTransactions;

    private function createSuperAdmin(): User
    {
        $admin = User::create([
            'name' => 'Admin HPP Costing Test',
            'email' => 'admin.hpp.' . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $admin;
    }

    public function test_machine_straight_line_depreciation_and_override_across_all_three_machine_models(): void
    {
        $printing = MasterPrinting::create([
            'nama_mesin' => 'Flexo Zonten Test',
            'jenis_mesin' => 'Flexo',
            'kapasitas' => 100,
            'proses' => 'Printing',
            'status' => true,
            'nilai_perolehan' => 1200000000,
            'nilai_residu' => 120000000,
            'umur_ekonomis_bulan' => 120,
            'jam_kerja_per_bulan' => 176,
            'biaya_listrik_per_jam' => 35000,
            'biaya_maintenance_per_jam' => 15000,
            'biaya_operator_per_jam' => 40000,
            'kecepatan_standar' => 100,
            'waktu_setup_default' => 60,
        ]);

        // (1.200.000.000 - 120.000.000) / 120 = 9.000.000/bulan; / 176 jam = 51.136,36/jam
        $this->assertEqualsWithDelta(9000000.0, $printing->penyusutan_per_bulan, 0.01);
        $this->assertEqualsWithDelta(51136.36, $printing->penyusutan_per_jam, 0.01);
        $this->assertEqualsWithDelta(90000.0, $printing->tarif_operasional_per_jam, 0.01);
        $this->assertEqualsWithDelta(141136.36, $printing->total_tarif_per_jam, 0.01);

        // Uji override manual penyusutan/jam
        $printing->update(['tarif_penyusutan_per_jam_override' => 60000]);
        $printing->refresh();
        $this->assertEqualsWithDelta(60000.0, $printing->penyusutan_per_jam, 0.01);
        $this->assertEqualsWithDelta(150000.0, $printing->total_tarif_per_jam, 0.01);

        // Uji MesinDieMaking & MesinFinis
        $die = MesinDieMaking::create([
            'nama_mesin' => 'Auto Die-Cut Test',
            'jenis_mesin' => 'Auto',
            'kapasitas' => 15000,
            'proses' => 'Pond',
            'status' => 'aktif',
            'nilai_perolehan' => 600000000,
            'nilai_residu' => 0,
            'umur_ekonomis_bulan' => 120,
            'jam_kerja_per_bulan' => 200,
            'biaya_listrik_per_jam' => 20000,
            'biaya_maintenance_per_jam' => 10000,
            'biaya_operator_per_jam' => 30000,
        ]);
        // 600jt / 120 = 5jt/bln; / 200 jam = 25.000/jam
        $this->assertEqualsWithDelta(25000.0, $die->penyusutan_per_jam, 0.01);
        $this->assertEqualsWithDelta(60000.0, $die->tarif_operasional_per_jam, 0.01);
        $this->assertEqualsWithDelta(85000.0, $die->total_tarif_per_jam, 0.01);

        $fin = MesinFinis::create([
            'nama_mesin' => 'Folder Gluer Test',
            'jenis_mesin' => 'otomatis',
            'kapasitas' => 20000,
            'proses' => 'Lem',
            'status' => '1',
            'nilai_perolehan' => 360000000,
            'nilai_residu' => 0,
            'umur_ekonomis_bulan' => 60,
            'jam_kerja_per_bulan' => 200,
            'biaya_listrik_per_jam' => 15000,
            'biaya_maintenance_per_jam' => 5000,
            'biaya_operator_per_jam' => 25000,
        ]);
        // 360jt / 60 = 6jt/bln; / 200 jam = 30.000/jam
        $this->assertEqualsWithDelta(30000.0, $fin->penyusutan_per_jam, 0.01);
        $this->assertEqualsWithDelta(45000.0, $fin->tarif_operasional_per_jam, 0.01);
        $this->assertEqualsWithDelta(75000.0, $fin->total_tarif_per_jam, 0.01);
    }

    public function test_master_item_resolved_hpp_price_prefers_standard_and_falls_back_to_latest_po(): void
    {
        $suffix = substr(uniqid(), -5);
        $satuan = MasterSatuan::first() ?? MasterSatuan::create(['kode_satuan' => 'S-' . $suffix, 'nama_satuan' => 'Kg']);
        $cat = CategoryItem::first() ?? CategoryItem::create(['kode_category' => 'C-' . $suffix, 'nama_category' => 'BAHAN']);
        $type = TypeItem::first() ?? TypeItem::create(['kode_type_item' => 'T-' . $suffix, 'nama_type_item' => 'Tinta', 'category_item_id' => $cat->id]);
        $supplier = MasterSupplier::first() ?? MasterSupplier::create([
            'kode_supplier' => 'SUP-' . $suffix,
            'nama_supplier' => 'Supplier Test ' . $suffix,
        ]);

        $item = MasterItem::create([
            'kode_master_item' => 'ITEM-PO-' . $suffix,
            'nama_master_item' => 'Tinta Fallback PO ' . $suffix,
            'satuan_id' => $satuan->id,
            'category_item_id' => $cat->id,
            'type_item_id' => $type->id,
            'harga_standar' => null,
        ]);

        $this->assertEquals(0.0, $item->resolved_hpp_price);
        $this->assertSame('kosong', $item->hpp_price_source);

        $dept = MasterDepartemen::first() ?? MasterDepartemen::create(['nama_departemen' => 'Produksi Test']);
        $pr = PurchaseRequest::create([
            'nomor_pr' => 'PR/TEST/HPP/' . $suffix,
            'departemen_id' => $dept->id,
            'tanggal_pr' => now()->toDateString(),
            'status' => 'otorisasi',
        ]);

        $po = PurchaseOrder::create([
            'no_po' => 'PO/TEST/HPP/' . $suffix,
            'purchase_request_id' => $pr->id,
            'supplier_id' => $supplier->id,
            'po_date' => now()->toDateString(),
        ]);

        PurchaseOrderItem::create([
            'purchase_order_id' => $po->id,
            'item_id' => $item->id,
            'qty_pr' => 10,
            'qty_po' => 10,
            'qty_received' => 0,
            'price' => 85000,
            'total' => 850000,
        ]);

        $fresh = $item->fresh();
        $this->assertEqualsWithDelta(85000.0, $fresh->resolved_hpp_price, 0.01);
        $this->assertSame('po_terakhir', $fresh->hpp_price_source);

        $fresh->update(['harga_standar' => 92000]);
        $fresh2 = $fresh->fresh();
        $this->assertEqualsWithDelta(92000.0, $fresh2->resolved_hpp_price, 0.01);
        $this->assertSame('standar', $fresh2->hpp_price_source);
    }

    public function test_full_hpp_calculation_includes_bom_machine_ops_depreciation_extra_stations_and_overhead_without_double_counting_paper(): void
    {
        $suffix = substr(uniqid(), -5);
        $customer = Customer::first() ?? Customer::create(['kode_customer' => 'C-HPP-' . $suffix, 'nama_customer' => 'Cust HPP']);
        $satuan = MasterSatuan::first() ?? MasterSatuan::create(['kode_satuan' => 'S-HPP-' . $suffix, 'nama_satuan' => 'Kg']);
        $cat = CategoryItem::first() ?? CategoryItem::create(['kode_category' => 'C-HPP-' . $suffix, 'nama_category' => 'BAHAN']);
        $type = TypeItem::first() ?? TypeItem::create(['kode_type_item' => 'T-HPP-' . $suffix, 'nama_type_item' => 'Etiket', 'category_item_id' => $cat->id]);

        $kertasItem = MasterItem::create([
            'kode_master_item' => 'KRT-' . $suffix,
            'nama_master_item' => 'Kertas Ivory 230 GSM Roll',
            'satuan_id' => $satuan->id,
            'category_item_id' => $cat->id,
            'type_item_id' => $type->id,
            'harga_standar' => 15000,
        ]);
        $tintaItem = MasterItem::create([
            'kode_master_item' => 'TNT-' . $suffix,
            'nama_master_item' => 'Tinta Flexo Biru',
            'satuan_id' => $satuan->id,
            'category_item_id' => $cat->id,
            'type_item_id' => $type->id,
            'harga_standar' => 100000,
        ]);

        $fg = FinishGoodItem::create([
            'customer_id' => $customer->id,
            'type_item_id' => $type->id,
            'satuan_id' => $satuan->id,
            'kode_material_produk' => 'FG-HPP-' . $suffix,
            'nama_barang' => 'Etiket Full HPP ' . $suffix,
        ]);

        // Kertas utama ditandai is_kertas_utama=true agar tidak dihitung ganda dengan Layout Flexo
        FinishGoodItemMaterial::create([
            'finish_good_item_id' => $fg->id,
            'master_item_id' => $kertasItem->id,
            'qty' => 0.01,
            'waste' => 10,
            'is_kertas_utama' => true,
        ]);
        // Tinta: 0.00004 kg/pcs * 100.000 pcs = 4 kg + 10% waste = 4.4 kg * Rp 100.000 = Rp 440.000
        FinishGoodItemMaterial::create([
            'finish_good_item_id' => $fg->id,
            'master_item_id' => $tintaItem->id,
            'qty' => 0.00004,
            'waste' => 10,
            'is_kertas_utama' => false,
        ]);

        $printing = MasterPrinting::create([
            'nama_mesin' => 'Flexo Test Full ' . $suffix,
            'jenis_mesin' => 'Flexo',
            'kapasitas' => 100,
            'proses' => 'Printing',
            'status' => true,
            'nilai_perolehan' => 1200000000,
            'nilai_residu' => 0,
            'umur_ekonomis_bulan' => 120,
            'jam_kerja_per_bulan' => 200, // 10jt / 200 = 50.000/jam penyusutan
            'biaya_listrik_per_jam' => 30000,
            'biaya_maintenance_per_jam' => 20000,
            'biaya_operator_per_jam' => 40000, // 90.000/jam operasional
            'kecepatan_standar' => 100,
            'waktu_setup_default' => 60,
        ]);

        $bomPayload = FlexoHppCalculatorService::buildBomMaterialsPayload($fg);
        $this->assertCount(2, $bomPayload);

        $calculator = app(FlexoHppCalculatorService::class);
        $result = $calculator->calculate([
            'panjang_etiket_jadi' => 17.8,
            'lebar_etiket_jadi' => 11.9,
            'gramatur_kertas' => 230,
            'harga_bahan_per_kg' => 12000,
            'bom_materials' => $bomPayload,
            'master_printing_id' => $printing->id,
            'extra_machines' => [
                [
                    'station' => 'die_making',
                    'nama_mesin' => 'Auto Pond',
                    'durasi_jam' => 4,
                    'tarif_operasional_per_jam' => 40000, // 160.000
                    'tarif_penyusutan_per_jam' => 25000,  // 100.000
                ],
            ],
            'overhead_mode' => 'persen',
            'overhead_persen' => 10,
            'margin_persen' => 20,
        ], 100000);

        // 1. BOM pendukung hanya menghitung Tinta (Rp 440.000), Kertas Utama TIDAK dobel hitung
        $this->assertEqualsWithDelta(440000.0, $result['biaya_bom_pendukung'], 0.01);

        // 2. Biaya mesin dan penyusutan mencakup Printing + Die Making
        $expectedJamPrinting = $result['total_waktu_mesin'] / 60.0;
        $this->assertEqualsWithDelta($expectedJamPrinting * 90000, $result['biaya_mesin_printing'], 1.0);
        $this->assertEqualsWithDelta($expectedJamPrinting * 50000, $result['biaya_penyusutan_printing'], 1.0);
        $this->assertEqualsWithDelta(160000.0, $result['biaya_mesin_lanjutan'], 0.01);
        $this->assertEqualsWithDelta(100000.0, $result['biaya_penyusutan_lanjutan'], 0.01);
        $this->assertEqualsWithDelta($result['biaya_mesin_printing'] + 160000.0, $result['biaya_mesin'], 1.0);
        $this->assertEqualsWithDelta($result['biaya_penyusutan_printing'] + 100000.0, $result['biaya_penyusutan'], 1.0);

        // 3. Overhead 10% atas subtotal biaya langsung
        $this->assertEqualsWithDelta($result['subtotal_biaya_langsung'] * 0.10, $result['biaya_overhead'], 1.0);
        $this->assertEqualsWithDelta($result['subtotal_biaya_langsung'] + $result['biaya_overhead'], $result['total_biaya_order'], 1.0);

        // 4. HPP per etiket dan harga jual indikatif (+20%)
        $expectedHpp = $result['total_biaya_order'] / 100000.0;
        $this->assertEqualsWithDelta($expectedHpp, $result['hpp_per_etiket'], 0.02);
        $this->assertEqualsWithDelta($expectedHpp * 1.20, $result['harga_jual_indikatif'], 0.02);

        // 5. Breakdown terstruktur memiliki 8 komponen dengan total persen 100%
        $this->assertCount(8, $result['hpp_breakdown']);
        $totalPct = array_sum(array_column($result['hpp_breakdown'], 'persen'));
        $this->assertEqualsWithDelta(100.0, $totalPct, 0.2);
    }

    public function test_legacy_hpp_payload_remains_backwards_compatible_and_api_accepts_full_payload(): void
    {
        $calculator = app(FlexoHppCalculatorService::class);
        $legacy = $calculator->calculate([
            'panjang_etiket_jadi' => 17.8,
            'lebar_etiket_jadi' => 11.9,
            'gramatur_kertas' => 230,
            'harga_bahan_per_kg' => 10000,
            'tarif_mesin_per_jam' => 50000,
            'biaya_overhead' => 100000,
            'margin_persen' => 15,
        ], 50000);

        $this->assertEquals(0.0, $legacy['biaya_bom_pendukung']);
        $this->assertEquals(0.0, $legacy['biaya_penyusutan']);
        $this->assertEquals(100000.0, $legacy['biaya_overhead']);
        $this->assertGreaterThan(0, $legacy['hpp_per_etiket']);

        // Uji endpoint API dengan payload full costing
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $res = $this->postJson('/api/v1/costing/flexo-hpp/calculate', [
            'target_order' => 50000,
            'panjang_etiket_jadi' => 17.8,
            'lebar_etiket_jadi' => 11.9,
            'tarif_mesin_per_jam' => 80000,
            'tarif_penyusutan_per_jam' => 45000,
            'bom_materials' => [
                [
                    'nama_material' => 'Lem Hotmelt',
                    'qty_per_etiket' => 0.0001,
                    'waste' => 5,
                    'harga_satuan' => 60000,
                    'is_kertas_utama' => false,
                    'include_in_hpp' => true,
                ],
            ],
            'extra_machines' => [
                [
                    'station' => 'finishing',
                    'nama_mesin' => 'Gluing',
                    'durasi_jam' => 2.5,
                    'tarif_operasional_per_jam' => 30000,
                    'tarif_penyusutan_per_jam' => 20000,
                ],
            ],
            'overhead_mode' => 'persen',
            'overhead_persen' => 8,
            'margin_persen' => 20,
        ]);

        $res->assertOk()
            ->assertJsonPath('data.biaya_bom_pendukung', 315000)
            ->assertJsonPath('data.biaya_mesin_lanjutan', 75000)
            ->assertJsonPath('data.biaya_penyusutan_lanjutan', 50000);

        $this->assertGreaterThan(50000, (float) $res->json('data.biaya_penyusutan'));
    }

    public function test_machine_item_and_oc_filament_pages_render_cleanly(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        Livewire::test(ListMasterPrintings::class)->assertOk();
        Livewire::test(ListMesinDieMakings::class)->assertOk();
        Livewire::test(ListMesinFinis::class)->assertOk();
        Livewire::test(ListMasterItems::class)->assertOk();
        Livewire::test(ListOrderConfirmations::class)->assertOk();
    }

    public function test_hpp_calculator_modal_renders_readout_partials_and_applies_price_cleanly(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $livewire = Livewire::test(CreateOrderConfirmation::class)
            ->assertOk();

        $items = $livewire->get('data.items');
        if (empty($items)) {
            $livewire->callFormComponentAction('items', 'add');
            $items = $livewire->get('data.items');
        }

        $firstKey = array_key_first($items);
        $this->assertNotNull($firstKey);

        $livewire
            ->set("data.items.{$firstKey}.item_name", 'Etiket Uji Modal HPP')
            ->set("data.items.{$firstKey}.qty", '10,000')
            ->mountFormComponentAction("items.{$firstKey}.open_hpp_calculatorAction", 'open_hpp_calculator')
            ->assertSeeHtml('hpp-live-bar')
            ->assertSeeHtml('hpp-readout')
            ->assertSeeHtml('hpp-table')
            ->assertSee('HPP Pokok / Etiket')
            ->assertSee('Hasil Analisis Layout Cylinder')
            ->assertSee('Kebutuhan & Biaya Kertas (Otomatis)')
            ->assertSee('Ringkasan Waktu, Operasional & Penyusutan Mesin')
            ->setFormComponentActionData([
                'panjang_etiket_jadi' => 17.8,
                'lebar_etiket_jadi' => 11.9,
                'jumlah_etiket_sepanjang_repeat' => 2,
                'jumlah_etiket_sepanjang_lebar' => 2,
                'gramatur_kertas' => 230,
                'harga_bahan_per_kg' => '10,000',
                'margin_persen' => 20,
                'harga_mode' => 'indikatif',
                'apply_harga_to_item' => true,
            ])
            ->callMountedFormComponentAction()
            ->assertHasNoFormComponentActionErrors();

        $appliedHpp = (float) ($livewire->get("data.items.{$firstKey}.hpp_per_pcs") ?? 0);
        $this->assertGreaterThan(0, $appliedHpp);
    }
}
