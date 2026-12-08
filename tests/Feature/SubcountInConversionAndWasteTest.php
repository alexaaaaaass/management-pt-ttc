<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\SubcountInResource\Pages\CreateSubcountIn;
use App\Models\CategoryItem;
use App\Models\MasterItem;
use App\Models\MasterSatuan;
use App\Models\MasterSupplier;
use App\Models\MaterialStock;
use App\Models\TypeItem;
use App\Models\User;
use App\Services\Subcontract\SubcontractService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SubcountInConversionAndWasteTest extends TestCase
{
    use DatabaseTransactions;

    protected MasterSatuan $satuanLembar;
    protected MasterSatuan $satuanPcs;
    protected CategoryItem $category;
    protected TypeItem $typeItem;
    protected MasterSupplier $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->satuanLembar = MasterSatuan::firstOrCreate(
            ['kode_satuan' => 'LBR'],
            ['nama_satuan' => 'Lembar']
        );
        $this->satuanPcs = MasterSatuan::firstOrCreate(
            ['kode_satuan' => 'PCS'],
            ['nama_satuan' => 'Pcs']
        );
        $this->category = CategoryItem::first() ?? CategoryItem::create([
            'kode_category' => 'CAT-SUB',
            'nama_category' => 'Kertas & Karton',
        ]);
        $this->typeItem = TypeItem::where('category_item_id', $this->category->id)->first()
            ?? TypeItem::create([
                'category_item_id' => $this->category->id,
                'kode_type_item'   => 'TYP-SUB',
                'nama_type_item'   => 'Ivory',
            ]);
        $this->vendor = MasterSupplier::first() ?? MasterSupplier::create([
            'kode_supplier'  => 'SUP-SUB-TST',
            'nama_supplier'  => 'CV Maklon Test',
            'jenis_supplier' => 'Subcount / Maklon',
        ]);
    }

    protected function makeMaterial(string $name, MasterSatuan $satuan, float $initialStock = 0): MasterItem
    {
        $item = MasterItem::create([
            'kode_master_item' => 'TST-' . strtoupper(uniqid()),
            'nama_master_item' => $name,
            'satuan_id'        => $satuan->id,
            'category_item_id' => $this->category->id,
            'type_item_id'     => $this->typeItem->id,
            'min_stock'        => 0,
            'min_order'        => 0,
            'qty'              => 0,
        ]);

        if ($initialStock > 0) {
            MaterialStock::create([
                'item_id'    => $item->id,
                'on_hand'    => $initialStock,
                'allocation' => 0,
            ]);
        }

        return $item;
    }

    public function test_laminasi_with_waste_closes_subcount_out_and_releases_full_allocation(): void
    {
        $service = app(SubcontractService::class);
        $ivoryAsal = $this->makeMaterial('Kertas Ivory 310gr Polos', $this->satuanLembar, 15000);
        $ivoryLaminasi = $this->makeMaterial('Kertas Ivory 310gr Laminasi Doff', $this->satuanLembar, 0);

        $out = $service->createSubcountOut([
            'tanggal_subcount'       => now()->toDateString(),
            'tanggal_target_selesai' => now()->addDays(3)->toDateString(),
            'supplier_id'            => $this->vendor->id,
            'jenis_proses'           => 'LAMINASI',
            'admin_produksi'         => 'Admin Test',
            'items'                  => [[
                'sumber_item' => 'material',
                'item_id'     => $ivoryAsal->id,
                'qty'         => 10000,
                'satuan_id'   => $this->satuanLembar->id,
                'harga_jasa'  => 500,
            ]],
        ]);

        $this->assertEquals(10000, (float) MaterialStock::where('item_id', $ivoryAsal->id)->value('allocation'));

        // Vendor mengembalikan 9.850 lembar bagus + 150 lembar rusak (total bahan asal terpakai = 10.000)
        $in = $service->createSubcountIn([
            'subcount_out_id'        => $out->id,
            'supplier_id'            => $this->vendor->id,
            'tanggal_subcount'       => now()->toDateString(),
            'surat_jalan_pengiriman' => 'SJ-LAM-' . uniqid(),
            'admin_produksi'         => 'Admin Test',
            'items'                  => [[
                'subcount_out_id'  => $out->id,
                'item_asal_id'     => $ivoryAsal->id,
                'item_hasil_id'    => $ivoryLaminasi->id,
                'tipe_hasil'       => 'material',
                'qty_dikirim'      => 10000,
                'qty_asal_dipakai' => 10000,
                'satuan_asal_id'   => $this->satuanLembar->id,
                'qty_diterima'     => 9850,
                'qty_waste'        => 150,
                'satuan_hasil_id'  => $this->satuanLembar->id,
            ]],
        ]);

        $out->refresh();
        $this->assertSame('SELESAI', $out->status_penerimaan);
        $this->assertEquals(0.0, $out->outstanding_qty);
        // Alokasi bahan asal harus bersih 0 (tidak bocor 150 lembar!)
        $this->assertEquals(0.0, (float) MaterialStock::where('item_id', $ivoryAsal->id)->value('allocation'));
        // Stok hasil laminasi hanya bertambah 9.850 lembar bagus (waste 150 tidak masuk stok)
        $this->assertEquals(9850.0, (float) MaterialStock::where('item_id', $ivoryLaminasi->id)->value('on_hand'));

        // Delete Subcount In -> rollback simetris (hasil -9850, alokasi asal kembali +10000)
        $service->deleteSubcountIn($in);
        $out->refresh();
        $this->assertEquals(10000.0, $out->outstanding_qty);
        $this->assertEquals(10000.0, (float) MaterialStock::where('item_id', $ivoryAsal->id)->value('allocation'));
        $this->assertEquals(0.0, (float) MaterialStock::where('item_id', $ivoryLaminasi->id)->value('on_hand'));
    }

    public function test_unit_conversion_lembar_to_pcs_succeeds_and_over_consumption_is_blocked(): void
    {
        $service = app(SubcontractService::class);
        $ivoryPlano = $this->makeMaterial('Kertas Ivory Plano', $this->satuanLembar, 12000);
        $boxPcs = $this->makeMaterial('Box Etiket Hasil Pon', $this->satuanPcs, 0);

        $out = $service->createSubcountOut([
            'tanggal_subcount'       => now()->toDateString(),
            'tanggal_target_selesai' => now()->addDays(4)->toDateString(),
            'supplier_id'            => $this->vendor->id,
            'jenis_proses'           => 'PON_DIECUT',
            'admin_produksi'         => 'Admin Test',
            'items'                  => [[
                'sumber_item' => 'material',
                'item_id'     => $ivoryPlano->id,
                'qty'         => 10000,
                'satuan_id'   => $this->satuanLembar->id,
                'harga_jasa'  => 250,
            ]],
        ]);

        // Over-consumption bahan asal (10.500 > 10.000 lembar) tetap harus ditolak
        $blocked = false;
        try {
            $service->createSubcountIn([
                'subcount_out_id'        => $out->id,
                'tanggal_subcount'       => now()->toDateString(),
                'surat_jalan_pengiriman' => 'SJ-OVER-' . uniqid(),
                'admin_produksi'         => 'Admin Test',
                'items'                  => [[
                    'subcount_out_id'  => $out->id,
                    'item_asal_id'     => $ivoryPlano->id,
                    'item_hasil_id'    => $boxPcs->id,
                    'tipe_hasil'       => 'material',
                    'qty_dikirim'      => 10000,
                    'qty_asal_dipakai' => 10500,
                    'qty_diterima'     => 40000,
                ]],
            ]);
        } catch (ValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Konsumsi bahan asal melebihi kiriman harus ditolak.');

        // Kirim 10.000 Lembar -> Kembali 39.600 Pcs + 400 Pcs waste (beda satuan, qty hasil > qty kirim!)
        $in = $service->createSubcountIn([
            'subcount_out_id'        => $out->id,
            'tanggal_subcount'       => now()->toDateString(),
            'surat_jalan_pengiriman' => 'SJ-PCS-' . uniqid(),
            'admin_produksi'         => 'Admin Test',
            'items'                  => [[
                'subcount_out_id'  => $out->id,
                'item_asal_id'     => $ivoryPlano->id,
                'item_hasil_id'    => $boxPcs->id,
                'tipe_hasil'       => 'material',
                'qty_dikirim'      => 10000,
                'qty_asal_dipakai' => 10000,
                'satuan_asal_id'   => $this->satuanLembar->id,
                'qty_diterima'     => 39600,
                'qty_waste'        => 400,
                'satuan_hasil_id'  => $this->satuanPcs->id,
            ]],
        ]);

        $out->refresh();
        $this->assertSame('SELESAI', $out->status_penerimaan);
        $this->assertEquals(0.0, $out->outstanding_qty);
        $this->assertEquals(0.0, (float) MaterialStock::where('item_id', $ivoryPlano->id)->value('allocation'));
        $this->assertEquals(39600.0, (float) MaterialStock::where('item_id', $boxPcs->id)->value('on_hand'));

        // Pastikan PDF bukti penerimaan render bersih dengan info dual-qty & satuan
        $in->load(['subcountOut.supplier', 'supplier', 'items.itemAsal.satuan', 'items.itemHasil.satuan', 'items.satuanAsal', 'items.satuanHasil']);
        $pdfHtml = view('pdf.subcount-in', ['subcountIn' => $in])->render();
        $this->assertStringContainsString('39.600 ' . $this->satuanPcs->nama_satuan, $pdfHtml);
        $this->assertStringContainsString('10.000 ' . $this->satuanLembar->nama_satuan, $pdfHtml);
        $this->assertStringContainsString('Waste: 400 ' . $this->satuanPcs->nama_satuan, $pdfHtml);
    }

    public function test_livewire_subcount_in_supports_inline_master_item_creation_and_unit_conversion(): void
    {
        $service = app(SubcontractService::class);
        $ivoryAsal = $this->makeMaterial('Kertas Ivory Inline Test', $this->satuanLembar, 10000);

        $out = $service->createSubcountOut([
            'tanggal_subcount'       => now()->toDateString(),
            'tanggal_target_selesai' => now()->addDays(2)->toDateString(),
            'supplier_id'            => $this->vendor->id,
            'jenis_proses'           => 'PON_DIECUT',
            'admin_produksi'         => 'Admin Test',
            'items'                  => [[
                'sumber_item' => 'material',
                'item_id'     => $ivoryAsal->id,
                'qty'         => 5000,
                'satuan_id'   => $this->satuanLembar->id,
                'harga_jasa'  => 300,
            ]],
        ]);

        $newCode = 'SUB-INLINE-' . rand(1000, 9999);
        $component = Livewire::test(CreateSubcountIn::class)
            ->fillForm([
                'subcount_out_id'        => $out->id,
                'tanggal_subcount'       => now()->toDateString(),
                'surat_jalan_pengiriman' => 'SJ-LW-' . uniqid(),
                'admin_produksi'         => 'Admin Livewire',
            ]);

        $itemsState = $component->get('data.items');
        $this->assertCount(1, $itemsState);
        $rowKey = array_key_first($itemsState);

        // Buat Master Item baru langsung lewat tombol '+' di field Material Hasil
        $component
            ->callFormComponentAction("items.{$rowKey}.item_hasil_id", 'createOption', data: [
                'kode_master_item' => $newCode,
                'nama_master_item' => 'Etiket Pon Baru (Pcs)',
                'satuan_id'        => $this->satuanPcs->id,
                'category_item_id' => $this->category->id,
                'type_item_id'     => $this->typeItem->id,
            ])
            ->assertHasNoFormComponentActionErrors();

        $createdItem = MasterItem::where('kode_master_item', $newCode)->first();
        $this->assertNotNull($createdItem, 'Material Hasil baru harus tersimpan di master_items.');
        $this->assertEquals($createdItem->id, $component->get("data.items.{$rowKey}.item_hasil_id"));
        $this->assertEquals($this->satuanPcs->id, $component->get("data.items.{$rowKey}.satuan_hasil_id"));

        // Isi hasil konversi 5.000 Lembar -> 20.000 Pcs & simpan Subcount In
        $component
            ->set("data.items.{$rowKey}.qty_asal_dipakai", 5000)
            ->set("data.items.{$rowKey}.qty_diterima", 20000)
            ->set("data.items.{$rowKey}.qty_waste", 120)
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertEquals(20000.0, (float) MaterialStock::where('item_id', $createdItem->id)->value('on_hand'));
        $this->assertEquals(0.0, (float) MaterialStock::where('item_id', $ivoryAsal->id)->value('allocation'));
        $this->assertSame('SELESAI', $out->fresh()->status_penerimaan);

        $savedItem = $out->subcountInItems()->latest('id')->first();
        $this->assertNotNull($savedItem);
        $this->assertEquals($createdItem->id, $savedItem->item_hasil_id);
        $this->assertEquals($this->satuanLembar->id, $savedItem->satuan_asal_id);
        $this->assertEquals($this->satuanPcs->id, $savedItem->satuan_hasil_id);
        $this->assertEquals(5000.0, (float) $savedItem->qty_asal_dipakai);
        $this->assertEquals(20000.0, (float) $savedItem->qty_diterima);
        $this->assertEquals(120.0, (float) $savedItem->qty_waste);
    }
}
