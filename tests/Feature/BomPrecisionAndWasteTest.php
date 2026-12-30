<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\FinishGoodItemResource\Pages\CreateFinishGoodItem;
use App\Filament\Admin\Resources\FinishGoodItemResource\Pages\EditFinishGoodItem;
use App\Filament\Admin\Resources\FinishGoodItemResource\Pages\ListFinishGoodItems;
use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\FinishGoodItem;
use App\Models\FinishGoodItemMaterial;
use App\Models\MasterItem;
use App\Models\MasterSatuan;
use App\Models\MaterialStock;
use App\Models\TypeItem;
use App\Models\User;
use App\Services\Inventory\StockService;
use App\Services\Sales\SalesOrderService;
use App\Support\TaxType;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class BomPrecisionAndWasteTest extends TestCase
{
    use DatabaseTransactions;

    private function createSuperAdmin(): User
    {
        $admin = User::create([
            'name' => 'Admin BOM Test',
            'email' => 'admin.bom.' . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));

        return $admin;
    }

    /**
     * @return array{customer: Customer, type: TypeItem, satuan: MasterSatuan, item: MasterItem}
     */
    private function createMasterFixtures(): array
    {
        $suffix = substr(uniqid(), -5);

        $customer = Customer::first() ?? Customer::create([
            'kode_customer' => 'CUST-BOM-' . $suffix,
            'nama_customer' => 'Customer BOM Test ' . $suffix,
        ]);

        $satuan = MasterSatuan::first() ?? MasterSatuan::create([
            'kode_satuan' => 'KG-' . $suffix,
            'nama_satuan' => 'Kg',
        ]);

        $category = CategoryItem::first() ?? CategoryItem::create([
            'kode_category' => 'CAT-' . $suffix,
            'nama_category' => 'TINTA & KIMIA',
        ]);

        $type = TypeItem::first() ?? TypeItem::create([
            'kode_type_item' => 'TYP-' . $suffix,
            'nama_type_item' => 'Etiket Test',
            'category_item_id' => $category->id,
        ]);

        $item = MasterItem::create([
            'kode_master_item' => 'INK-TEST-' . $suffix,
            'nama_master_item' => 'Tinta Cyan Uji ' . $suffix,
            'satuan_id' => $satuan->id,
            'category_item_id' => $category->id,
            'type_item_id' => $type->id,
            'harga_standar' => 120000,
        ]);

        return compact('customer', 'type', 'satuan', 'item');
    }

    public function test_bom_preserves_six_decimal_precision_and_calculates_gross_requirement_with_waste(): void
    {
        $fx = $this->createMasterFixtures();
        $suffix = substr(uniqid(), -5);

        $fg = FinishGoodItem::create([
            'customer_id' => $fx['customer']->id,
            'type_item_id' => $fx['type']->id,
            'satuan_id' => $fx['satuan']->id,
            'kode_material_produk' => 'FG-PREC-' . $suffix,
            'nama_barang' => 'Etiket Presisi Test ' . $suffix,
        ]);

        $bom = FinishGoodItemMaterial::create([
            'finish_good_item_id' => $fg->id,
            'master_item_id' => $fx['item']->id,
            'qty' => 0.000045,
            'basis_qty' => 10000,
            'waste' => 10,
            'is_kertas_utama' => false,
        ]);

        $freshBom = $bom->fresh();
        $this->assertEqualsWithDelta(0.000045, (float) $freshBom->qty, 0.0000001);
        $this->assertEquals(10000, (int) $freshBom->basis_qty);
        $this->assertEqualsWithDelta(4.5, $freshBom->calculateNetRequirement(100000), 0.0001);
        $this->assertEqualsWithDelta(4.95, $freshBom->calculateGrossRequirement(100000), 0.0001);

        // SalesOrderService::getBomPreview harus menyertakan waste ke qty_produksi (bruto)
        $preview = app(SalesOrderService::class)->getBomPreview($fg->id, 100000);
        $this->assertCount(1, $preview);
        $this->assertEqualsWithDelta(0.000045, $preview[0]['qty_master'], 0.0000001);
        $this->assertEqualsWithDelta(4.5, $preview[0]['qty_netto'], 0.0001);
        $this->assertEqualsWithDelta(4.95, $preview[0]['qty_produksi'], 0.0001);
        $this->assertEquals(10.0, $preview[0]['waste']);
        $this->assertFalse($preview[0]['is_qty_missing']);

        // StockService::checkBomShortages harus memeriksa terhadap kebutuhan bruto (4.95), bukan netto (4.5)
        MaterialStock::updateOrCreate(
            ['item_id' => $fx['item']->id, 'tax_type' => TaxType::PPN],
            ['on_hand' => 4.8, 'allocation' => 0]
        );

        $shortages = app(StockService::class)->checkBomShortages($fg->id, 100000, TaxType::PPN);
        $this->assertCount(1, $shortages);
        $this->assertEqualsWithDelta(4.95, $shortages[0]['kebutuhan'], 0.0001);
        $this->assertEqualsWithDelta(0.15, $shortages[0]['kekurangan'], 0.0001);
    }

    public function test_api_rejects_zero_bom_qty_and_accepts_six_decimal_qty(): void
    {
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);
        $fx = $this->createMasterFixtures();
        $suffix = substr(uniqid(), -5);

        // 1. Qty = 0 harus ditolak oleh validasi API
        $failRes = $this->postJson('/api/v1/master/finish-good-items', [
            'customer_id' => $fx['customer']->id,
            'type_item_id' => $fx['type']->id,
            'satuan_id' => $fx['satuan']->id,
            'kode_material_produk' => 'FG-API-ZERO-' . $suffix,
            'nama_barang' => 'Produk API Zero Test',
            'materials' => [
                [
                    'master_item_id' => $fx['item']->id,
                    'qty' => 0,
                    'waste' => 5,
                ],
            ],
        ]);
        $failRes->assertStatus(422)->assertJsonValidationErrors(['materials.0.qty']);

        // 2. Qty 6 desimal (> 0) harus tersimpan akurat
        $okRes = $this->postJson('/api/v1/master/finish-good-items', [
            'customer_id' => $fx['customer']->id,
            'type_item_id' => $fx['type']->id,
            'satuan_id' => $fx['satuan']->id,
            'kode_material_produk' => 'FG-API-OK-' . $suffix,
            'nama_barang' => 'Produk API Presisi 6 Desimal',
            'materials' => [
                [
                    'master_item_id' => $fx['item']->id,
                    'qty' => 0.000045,
                    'basis_qty' => 10000,
                    'waste' => 5,
                    'is_kertas_utama' => false,
                ],
            ],
        ]);
        $okRes->assertStatus(201);

        $fgId = (int) $okRes->json('data.id');
        $savedBom = FinishGoodItemMaterial::where('finish_good_item_id', $fgId)->first();
        $this->assertNotNull($savedBom);
        $this->assertEqualsWithDelta(0.000045, (float) $savedBom->qty, 0.0000001);
        $this->assertEquals(10000, (int) $savedBom->basis_qty);
    }

    public function test_bom_status_detects_legacy_zero_qty_and_filament_pages_render(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $admin = $this->createSuperAdmin();
        $this->actingAs($admin);

        $fx = $this->createMasterFixtures();
        $suffix = substr(uniqid(), -5);

        $fg = FinishGoodItem::create([
            'customer_id' => $fx['customer']->id,
            'type_item_id' => $fx['type']->id,
            'satuan_id' => $fx['satuan']->id,
            'kode_material_produk' => 'FG-STAT-' . $suffix,
            'nama_barang' => 'Etiket Status BOM ' . $suffix,
        ]);

        $this->assertSame('empty', $fg->bom_status);
        $this->assertFalse($fg->hasCompleteBom());

        $bom = FinishGoodItemMaterial::create([
            'finish_good_item_id' => $fg->id,
            'master_item_id' => $fx['item']->id,
            'qty' => 0,
            'waste' => 0,
        ]);

        $fg->unsetRelation('materials');
        $this->assertSame('incomplete', $fg->bom_status);
        $this->assertFalse($fg->hasCompleteBom());

        $bom->update(['qty' => 0.0025]);
        $fg->unsetRelation('materials');
        $this->assertSame('complete', $fg->bom_status);
        $this->assertTrue($fg->hasCompleteBom());

        Livewire::test(ListFinishGoodItems::class)->assertOk();
        Livewire::test(CreateFinishGoodItem::class)->assertOk();
        Livewire::test(EditFinishGoodItem::class, ['record' => $fg->getRouteKey()])->assertOk();
    }

    public function test_bom_custom_unit_gram_converts_accurately_to_kg_for_stock_and_hpp(): void
    {
        $suffix = substr(uniqid(), -5);
        $kgUnit = MasterSatuan::where('kode_satuan', 'KG')->first()
            ?? MasterSatuan::create(['kode_satuan' => 'KG', 'nama_satuan' => 'Kilogram (Kg)']);
        $grUnit = MasterSatuan::where('kode_satuan', 'GR')->first()
            ?? MasterSatuan::create(['kode_satuan' => 'GR', 'nama_satuan' => 'Gram (g)']);

        $fx = $this->createMasterFixtures();

        $tintaKg = MasterItem::create([
            'kode_master_item' => 'INK-KG-' . $suffix,
            'nama_master_item' => 'Tinta Offset CMYK ' . $suffix,
            'satuan_id' => $kgUnit->id,
            'category_item_id' => $fx['item']->category_item_id,
            'type_item_id' => $fx['type']->id,
            'harga_standar' => 120000, // Rp 120.000 per Kg
        ]);

        $fg = FinishGoodItem::create([
            'customer_id' => $fx['customer']->id,
            'type_item_id' => $fx['type']->id,
            'satuan_id' => $fx['satuan']->id,
            'kode_material_produk' => 'FG-UNIT-' . $suffix,
            'nama_barang' => 'Etiket Satuan Gram ' . $suffix,
        ]);

        // Input di BOM: 0.05 Gram per 1 etiket, waste 10% -> untuk 10.000 pcs = 550 Gram = 0.55 Kg -> Rp 66.000
        $bom = FinishGoodItemMaterial::create([
            'finish_good_item_id' => $fg->id,
            'master_item_id' => $tintaKg->id,
            'qty' => 0.05,
            'basis_qty' => 1,
            'satuan_id' => $grUnit->id,
            'waste' => 10,
            'is_kertas_utama' => false,
        ]);

        $bom->load(['material.satuan', 'satuan']);
        $this->assertSame('Gram (g)', $bom->resolved_satuan_name);
        $this->assertEqualsWithDelta(0.001, $bom->getUnitConversionFactorToStock(), 0.000001);
        $this->assertEqualsWithDelta(550.0, $bom->calculateGrossRequirement(10000), 0.001);
        $this->assertEqualsWithDelta(0.55, $bom->calculateGrossRequirementInStockUnit(10000), 0.0001);
        $this->assertEqualsWithDelta(66000.0, $bom->calculateEstimatedCost(10000), 0.01);

        // Cek stok gudang dalam Kg (tersedia 0.4 Kg, butuh 0.55 Kg -> kurang 0.15 Kg)
        MaterialStock::updateOrCreate(
            ['item_id' => $tintaKg->id, 'tax_type' => TaxType::PPN],
            ['on_hand' => 0.4, 'allocation' => 0]
        );
        $shortages = app(StockService::class)->checkBomShortages($fg->id, 10000, TaxType::PPN);
        $this->assertCount(1, $shortages);
        $this->assertEqualsWithDelta(0.55, $shortages[0]['kebutuhan'], 0.0001);
        $this->assertEqualsWithDelta(0.15, $shortages[0]['kekurangan'], 0.0001);

        // Cek payload HPP: harga per Gram otomatis Rp 120 -> 550 Gram * Rp 120 = Rp 66.000
        $bomPayload = \App\Services\Costing\FlexoHppCalculatorService::buildBomMaterialsPayload($fg);
        $this->assertSame('Gram (g)', $bomPayload[0]['satuan']);
        $this->assertEqualsWithDelta(120.0, $bomPayload[0]['harga_satuan'], 0.01);

        $hpp = app(\App\Services\Costing\FlexoHppCalculatorService::class)->calculate([
            'panjang_etiket_jadi' => 17.8,
            'lebar_etiket_jadi' => 11.9,
            'bom_materials' => $bomPayload,
        ], 10000);
        $this->assertEqualsWithDelta(66000.0, $hpp['biaya_bom_pendukung'], 0.01);
    }

    public function test_finish_good_tax_type_and_smart_tax_aware_bom_options(): void
    {
        $suffix = substr(uniqid(), -5);
        $fx = $this->createMasterFixtures();

        // Buat 2 material: satu hanya berstok PPN, satu hanya berstok NPN (NON_PPN)
        $itemPpnOnly = MasterItem::create([
            'kode_master_item' => 'MAT-PPN-' . $suffix,
            'nama_master_item' => 'Material Khusus PPN ' . $suffix,
            'satuan_id'        => $fx['satuan']->id,
            'category_item_id' => $fx['item']->category_item_id,
            'type_item_id'     => $fx['type']->id,
        ]);
        MaterialStock::updateOrCreate(
            ['item_id' => $itemPpnOnly->id, 'tax_type' => TaxType::PPN],
            ['on_hand' => 500, 'allocation' => 0]
        );

        $itemNpnOnly = MasterItem::create([
            'kode_master_item' => 'MAT-NPN-' . $suffix,
            'nama_master_item' => 'Material Khusus NPN ' . $suffix,
            'satuan_id'        => $fx['satuan']->id,
            'category_item_id' => $fx['item']->category_item_id,
            'type_item_id'     => $fx['type']->id,
        ]);
        MaterialStock::updateOrCreate(
            ['item_id' => $itemNpnOnly->id, 'tax_type' => TaxType::NON_PPN],
            ['on_hand' => 300, 'allocation' => 0]
        );

        // 1. Finish Good NPN otomatis inisialisasi FinishGoodStock di kolam NON_PPN
        $fgNpn = FinishGoodItem::create([
            'customer_id'          => $fx['customer']->id,
            'type_item_id'         => $fx['type']->id,
            'tax_type'             => TaxType::NON_PPN,
            'satuan_id'            => $fx['satuan']->id,
            'kode_material_produk' => 'FG-NPN-' . $suffix,
            'nama_barang'          => 'Etiket Jalur NPN ' . $suffix,
        ]);

        $this->assertSame(TaxType::NON_PPN, $fgNpn->resolved_tax_type);
        $this->assertDatabaseHas('finish_good_stocks', [
            'finish_good_item_id' => $fgNpn->id,
            'tax_type'            => TaxType::NON_PPN,
        ]);

        // 2. Mode Smart (toggle OFF): item berstok NPN tampil dengan stok & berada sebelum item tak berstok NPN
        $smartNpn = \App\Filament\Admin\Resources\FinishGoodItemResource::bomMaterialOptions(TaxType::NON_PPN, false);
        $this->assertArrayHasKey($itemNpnOnly->id, $smartNpn);
        $this->assertArrayHasKey($itemPpnOnly->id, $smartNpn);
        $this->assertStringContainsString('Stok NPN: 300', $smartNpn[$itemNpnOnly->id]);
        $this->assertStringContainsString('Stok NPN Kosong', $smartNpn[$itemPpnOnly->id]);

        $keys = array_keys($smartNpn);
        $this->assertLessThan(
            array_search($itemPpnOnly->id, $keys, true),
            array_search($itemNpnOnly->id, $keys, true)
        );

        // 3. Mode Toggle Filter ON: HANYA item berstok NPN yang tampil (item PPN-only tersembunyi)
        $strictNpn = \App\Filament\Admin\Resources\FinishGoodItemResource::bomMaterialOptions(TaxType::NON_PPN, true);
        $this->assertArrayHasKey($itemNpnOnly->id, $strictNpn);
        $this->assertArrayNotHasKey($itemPpnOnly->id, $strictNpn);

        // 4. API FinishGoodItemController menerima & menyimpan tax_type = NON_PPN
        $admin = $this->createSuperAdmin();
        Sanctum::actingAs($admin);

        $res = $this->postJson('/api/v1/master/finish-good-items', [
            'customer_id'          => $fx['customer']->id,
            'type_item_id'         => $fx['type']->id,
            'tax_type'             => TaxType::NON_PPN,
            'satuan_id'            => $fx['satuan']->id,
            'kode_material_produk' => 'FG-API-NPN-' . $suffix,
            'nama_barang'          => 'Etiket API NPN ' . $suffix,
        ]);
        $res->assertStatus(201)->assertJsonPath('data.tax_type', TaxType::NON_PPN);
    }
}
