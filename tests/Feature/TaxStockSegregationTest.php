<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\FinishGoodStockResource\Pages\ListFinishGoodStocks;
use App\Filament\Admin\Resources\MaterialStockResource\Pages\ListMaterialStocks;
use App\Filament\Admin\Resources\PracetakMaterialStockResource\Pages\ListPracetakMaterialStocks;
use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\ExternalReturn;
use App\Models\ExternalReturnItem;
use App\Models\FinishGoodItem;
use App\Models\FinishGoodMovement;
use App\Models\FinishGoodStock;
use App\Models\IMRPrinting;
use App\Models\ImrPrintingItem;
use App\Models\InternalReturn;
use App\Models\InternalReturnItem;
use App\Models\MasterDepartemen;
use App\Models\MasterItem;
use App\Models\MasterMaterialPlate;
use App\Models\MasterSatuan;
use App\Models\MasterSpk;
use App\Models\MasterSupplier;
use App\Models\OrderConfirmation;
use App\Models\OrderConfirmationItem;
use App\Models\PenerimaanBarang;
use App\Models\PenerimaanBarangItem;
use App\Models\PoBilling;
use App\Models\PracetakMaterialMovement;
use App\Models\PracetakMaterialStock;
use App\Models\PracetakMaterialUsage;
use App\Models\PracetakPenerimaan;
use App\Models\PracetakPenerimaanItem;
use App\Models\PracetakProcess;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\PurchaseRequestItem;
use App\Models\SalesOrder;
use App\Models\TypeItem;
use App\Models\User;
use App\Services\Dispatch\SuratJalanService;
use App\Services\ExternalReturn\ExternalReturnService;
use App\Services\Finance\InvoiceService;
use App\Services\Finance\PoBillingService;
use App\Services\IMR\IMRPrintingService;
use App\Services\InternalReturn\InternalReturnService;
use App\Services\Inventory\FinishGoodStockService;
use App\Services\Inventory\StockService;
use App\Services\Marketing\MarketingWorkflowService;
use App\Services\Pracetak\PracetakStockService;
use App\Services\Production\ProductionService;
use App\Services\PurchaseOrder\PenerimaanBarangService;
use App\Services\PurchaseOrder\PurchaseOrderService;
use App\Services\Subcontract\SubcontractService;
use App\Support\TaxType;
use DomainException;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TaxStockSegregationTest extends TestCase
{
    use DatabaseTransactions;

    protected User $admin;
    protected MasterSatuan $satuan;
    protected CategoryItem $category;
    protected TypeItem $typeItem;
    protected MasterDepartemen $departemen;
    protected MasterSupplier $supplier;
    protected MasterItem $rawMaterial;
    protected MasterItem $subcountResultMaterial;
    protected Customer $customerPpn;
    protected Customer $customerNonPpn;
    protected FinishGoodItem $finishGood;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['name' => 'Tax Test Admin']);
        $superAdminRole = Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        $this->admin->assignRole($superAdminRole);
        $this->actingAs($this->admin);

        $this->satuan = MasterSatuan::first() ?: MasterSatuan::create([
            'kode_satuan' => 'PCS',
            'nama_satuan' => 'Pcs',
        ]);

        $this->category = CategoryItem::first() ?: CategoryItem::create([
            'nama_category' => 'Kertas Test',
        ]);

        $this->typeItem = TypeItem::where('category_item_id', $this->category->id)->first()
            ?: TypeItem::create([
                'category_item_id' => $this->category->id,
                'nama_type_item'   => 'Bahan Baku Test',
            ]);

        $this->departemen = MasterDepartemen::firstOrCreate(
            ['kode' => 'TST-TX'],
            ['nama_departemen' => 'Printing Tax Test', 'status' => 1]
        );

        $this->supplier = MasterSupplier::create([
            'kode_supplier'    => 'SUP-TX-' . rand(1000, 9999),
            'nama_supplier'    => 'PT Kertas Tax Test',
            'kategori_vendor'  => MasterSupplier::KATEGORI_HYBRID,
            'is_pkp'           => true,
            'status'           => 'aktif',
        ]);

        $this->rawMaterial = MasterItem::create([
            'kode_master_item' => 'MAT-TX-' . rand(1000, 9999),
            'nama_master_item' => 'Kertas Ivory 230gr Tax Test',
            'satuan_id'        => $this->satuan->id,
            'category_item_id' => $this->category->id,
            'type_item_id'     => $this->typeItem->id,
            'min_stock'        => 10,
            'min_order'        => 10,
            'qty'              => 0,
        ]);

        $this->subcountResultMaterial = MasterItem::create([
            'kode_master_item' => 'SUB-TX-' . rand(1000, 9999),
            'nama_master_item' => 'Kertas Ivory 230gr Laminasi Tax Test',
            'satuan_id'        => $this->satuan->id,
            'category_item_id' => $this->category->id,
            'type_item_id'     => $this->typeItem->id,
            'min_stock'        => 0,
            'min_order'        => 0,
            'qty'              => 0,
        ]);

        $this->customerPpn = Customer::create([
            'kode_customer'    => 'CST-PPN-' . rand(1000, 9999),
            'nama_customer'    => 'PT Customer PKP Test',
            'alamat_lengkap'   => 'Jl. Industri PPN No. 1',
            'kode_group'       => 'GRP-P',
            'nama_group'       => 'Group PPN',
            'nama_pic'         => 'Budi PPN',
            'default_tax_type' => TaxType::PPN,
        ]);

        $this->customerNonPpn = Customer::create([
            'kode_customer'    => 'CST-NON-' . rand(1000, 9999),
            'nama_customer'    => 'CV Customer Non-PPN Test',
            'alamat_lengkap'   => 'Jl. Industri Non-PPN No. 2',
            'kode_group'       => 'GRP-N',
            'nama_group'       => 'Group Non-PPN',
            'nama_pic'         => 'Andi Non-PPN',
            'default_tax_type' => TaxType::NON_PPN,
        ]);

        $this->finishGood = FinishGoodItem::create([
            'customer_id'          => $this->customerPpn->id,
            'type_item_id'         => $this->typeItem->id,
            'satuan_id'            => $this->satuan->id,
            'kode_material_produk' => 'FG-TX-' . rand(1000, 9999),
            'nama_barang'          => 'Kemasan Tax Segregation Test',
        ]);
    }

    public function test_purchasing_lpb_and_po_billing_segregate_ppn_and_non_ppn_pools(): void
    {
        $poService = app(PurchaseOrderService::class);
        $lpbService = app(PenerimaanBarangService::class);
        $stockService = app(StockService::class);
        $billingService = app(PoBillingService::class);

        // 1. PR NON_PPN -> PO NON_PPN (wajib paksa ppn = 0) -> LPB NON_PPN
        $prNonPpn = PurchaseRequest::create([
            'nomor_pr'       => 'PR-NON-' . rand(10000, 99999),
            'tanggal_pr'     => now(),
            'departemen_id'  => $this->departemen->id,
            'tax_type'       => TaxType::NON_PPN,
            'status'         => 'otorisasi',
        ]);
        $prItemNon = PurchaseRequestItem::create([
            'purchase_request_id' => $prNonPpn->id,
            'item_id'             => $this->rawMaterial->id,
            'qty'                 => 500,
        ]);

        $poNonPpn = $poService->createPurchaseOrder([
            'purchase_request_id' => $prNonPpn->id,
            'supplier_id'         => $this->supplier->id,
            'po_date'             => now()->toDateString(),
            'tax_type'            => TaxType::NON_PPN,
            'ppn'                 => 11, // Sengaja diisi 11 -> harus dipaksa 0!
        ], [
            [
                'purchase_request_item_id' => $prItemNon->id,
                'item_id'                  => $this->rawMaterial->id,
                'qty_po'                   => 500,
                'price'                    => 1000,
                'discount'                 => 0,
            ],
        ]);

        $this->assertSame(TaxType::NON_PPN, $poNonPpn->tax_type);
        $this->assertEquals(0.0, (float) $poNonPpn->ppn);

        $poItemNon = $poNonPpn->items()->firstOrFail();
        $lpbNonPpn = $lpbService->createPenerimaanBarang([
            'no_penerimaan'     => 'LPB-NON-' . rand(10000, 99999),
            'purchase_order_id' => $poNonPpn->id,
            'tanggal_terima'    => now()->toDateString(),
            'no_surat_jalan'    => 'SJ-SUP-NON-001',
        ], [
            [
                'purchase_order_item_id' => $poItemNon->id,
                'qty_terima'             => 500,
            ],
        ]);
        $this->assertSame(TaxType::NON_PPN, $lpbNonPpn->tax_type);

        // Verifikasi stok masuk HANYA ke NON_PPN
        $this->assertEquals(500.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));
        $this->assertEquals(0.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::PPN));

        // Tagihan PO Billing dari LPB Non-PPN -> ppn_rate & ppn wajib 0
        $billingNon = $billingService->createBilling([
            'source_type'          => PoBilling::SOURCE_PO_LPB,
            'penerimaan_barang_id' => $lpbNonPpn->id,
            'tanggal_transaksi'    => now()->toDateString(),
            'ppn_rate'             => 11, // Sengaja diisi 11 -> wajib dipaksa 0 untuk LPB Non-PPN
            'items'                => [
                [
                    'item_id'   => $this->rawMaterial->id,
                    'item_name' => $this->rawMaterial->nama_master_item,
                    'qty'       => 500,
                    'harga'     => 1000,
                    'diskon'    => 0,
                ],
            ],
        ]);
        $this->assertEquals(0.0, (float) $billingNon->ppn_rate);
        $this->assertEquals(0.0, (float) $billingNon->ppn);
        $this->assertEquals(500000.0, (float) $billingNon->grand_total);

        // 2. PR PPN -> PO PPN (11%) -> LPB PPN
        $prPpn = PurchaseRequest::create([
            'nomor_pr'       => 'PR-PPN-' . rand(10000, 99999),
            'tanggal_pr'     => now(),
            'departemen_id'  => $this->departemen->id,
            'tax_type'       => TaxType::PPN,
            'status'         => 'otorisasi',
        ]);
        $prItemPpn = PurchaseRequestItem::create([
            'purchase_request_id' => $prPpn->id,
            'item_id'             => $this->rawMaterial->id,
            'qty'                 => 300,
        ]);

        $poPpn = $poService->createPurchaseOrder([
            'purchase_request_id' => $prPpn->id,
            'supplier_id'         => $this->supplier->id,
            'po_date'             => now()->toDateString(),
            'tax_type'            => TaxType::PPN,
            'ppn'                 => 11,
        ], [
            [
                'purchase_request_item_id' => $prItemPpn->id,
                'item_id'                  => $this->rawMaterial->id,
                'qty_po'                   => 300,
                'price'                    => 1000,
                'discount'                 => 0,
            ],
        ]);
        $this->assertSame(TaxType::PPN, $poPpn->tax_type);
        $this->assertEquals(11.0, (float) $poPpn->ppn);

        $poItemPpn = $poPpn->items()->firstOrFail();
        $lpbPpn = $lpbService->createPenerimaanBarang([
            'no_penerimaan'     => 'LPB-PPN-' . rand(10000, 99999),
            'purchase_order_id' => $poPpn->id,
            'tanggal_terima'    => now()->toDateString(),
            'no_surat_jalan'    => 'SJ-SUP-PPN-001',
        ], [
            [
                'purchase_order_item_id' => $poItemPpn->id,
                'qty_terima'             => 300,
            ],
        ]);
        $this->assertSame(TaxType::PPN, $lpbPpn->tax_type);

        // Kedua keranjang benar-benar terpisah
        $this->assertEquals(300.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::PPN));
        $this->assertEquals(500.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));

        // 3. External Return dari LPB Non-PPN memotong HANYA keranjang NON_PPN
        $pbItemNon = $lpbNonPpn->items()->firstOrFail();
        $extRet = ExternalReturn::create([
            'no_return'            => 'EXT-NON-' . rand(10000, 99999),
            'penerimaan_barang_id' => $lpbNonPpn->id,
            'tanggal_return'       => now()->toDateString(),
            'status'               => 'draft',
            'catatan'              => 'Kertas cacat 50 lembar',
        ]);
        ExternalReturnItem::create([
            'external_return_id'        => $extRet->id,
            'penerimaan_barang_item_id' => $pbItemNon->id,
            'qty_return'                => 50,
            'alasan'                    => 'Sobek',
        ]);

        app(ExternalReturnService::class)->approve($extRet);
        $this->assertEquals(450.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));
        $this->assertEquals(300.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::PPN));
    }

    public function test_marketing_inheritance_hard_block_imr_and_internal_return(): void
    {
        $stockService = app(StockService::class);
        $imrService = app(IMRPrintingService::class);
        $marketingService = app(MarketingWorkflowService::class);

        // Isi stok HANYA di keranjang NON_PPN (500 pcs), PPN = 0
        $stockService->increaseStock($this->rawMaterial->id, 500, null, 'Seed Non-PPN', TaxType::NON_PPN);
        $this->assertEquals(0.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::PPN));
        $this->assertEquals(500.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));

        // 1. OC Non-PPN -> SO Non-PPN -> SPK Non-PPN (Pewarisan Opsi 4A)
        $ocNon = OrderConfirmation::create([
            'doc_no'      => 'OC-NON-' . rand(10000, 99999),
            'order_id'    => 'ORD-NON-' . rand(10000, 99999),
            'customer_id' => $this->customerNonPpn->id,
            'tax_type'    => TaxType::NON_PPN,
            'tanggal'     => now(),
            'lead_time'   => '14 Hari Kerja',
            'status'      => 'deal',
        ]);
        OrderConfirmationItem::create([
            'order_confirmation_id' => $ocNon->id,
            'finish_good_item_id'   => $this->finishGood->id,
            'item_name'             => $this->finishGood->nama_barang,
            'qty'                   => 1000,
            'harga'                 => 500,
            'total'                 => 500000,
            'satuan'                => 'Pcs',
        ]);

        $soNon = $marketingService->convertOrderConfirmationToSalesOrder($ocNon);
        $this->assertSame(TaxType::NON_PPN, $soNon->tax_type);

        $spkNon = MasterSpk::create([
            'sales_order_id' => $soNon->id,
            'no_spk'         => 'SPK-NON-' . rand(10000, 99999),
            'kode_ik'        => 'IK-NON-01',
            'status'         => 'ON PROCESS',
        ]);
        $this->assertSame(TaxType::NON_PPN, $spkNon->tax_type);

        // Buat juga SO PPN -> SPK PPN
        $soPpn = SalesOrder::create([
            'no_sales_order' => 'SO-PPN-' . rand(10000, 99999),
            'customer_id'    => $this->customerPpn->id,
            'tax_type'       => TaxType::PPN,
            'order_type'     => 'SPK',
            'itemable_id'    => $this->finishGood->id,
            'itemable_type'  => FinishGoodItem::class,
            'product_name'   => $this->finishGood->nama_barang,
            'qty'            => 1000,
            'harga_pcs'      => 500,
        ]);
        $spkPpn = MasterSpk::create([
            'sales_order_id' => $soPpn->id,
            'no_spk'         => 'SPK-PPN-' . rand(10000, 99999),
            'kode_ik'        => 'IK-PPN-01',
            'status'         => 'ON PROCESS',
        ]);
        $this->assertSame(TaxType::PPN, $spkPpn->tax_type);

        // 2. HARD-BLOCK: IMR untuk SPK PPN mencoba memakai material yang hanya tersedia di Non-PPN -> WAJIB GAGAL!
        $imrPpn = IMRPrinting::create([
            'no_imr'          => 'IMR-PPN-' . rand(10000, 99999),
            'spk_id'          => $spkPpn->id,
            'departemen_id'   => $this->departemen->id,
            'tanggal_request' => now()->toDateString(),
            'status'          => 'Pending',
        ]);
        $this->assertSame(TaxType::PPN, $imrPpn->tax_type);

        ImrPrintingItem::create([
            'imr_id'          => $imrPpn->id,
            'item_id'         => $this->rawMaterial->id,
            'satuan'          => 'Pcs',
            'total_pesanan'   => 100,
            'qty_request'     => 100,
            'qty_approved'    => 0,
            'qty_issued'      => 0,
            'qty_returned'    => 0,
        ]);

        $blocked = false;
        try {
            $imrService->approve($imrPpn, ['items' => [['qty_approved' => 100]]]);
        } catch (\Throwable $e) {
            $blocked = true;
            $this->assertStringContainsString('PPN', $e->getMessage());
            $this->assertStringContainsString('NPN', $e->getMessage());
        }
        $this->assertTrue($blocked, 'IMR SPK PPN harus terblokir keras saat stok PPN kosong meski stok Non-PPN tersedia.');
        $this->assertEquals(500.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));

        // 3. IMR untuk SPK NON_PPN -> SUKSES Approve & Issue dari keranjang NON_PPN
        $imrNon = IMRPrinting::create([
            'no_imr'          => 'IMR-NON-' . rand(10000, 99999),
            'spk_id'          => $spkNon->id,
            'departemen_id'   => $this->departemen->id,
            'tanggal_request' => now()->toDateString(),
            'status'          => 'Pending',
        ]);
        $this->assertSame(TaxType::NON_PPN, $imrNon->tax_type);

        $imrNonItem = ImrPrintingItem::create([
            'imr_id'          => $imrNon->id,
            'item_id'         => $this->rawMaterial->id,
            'satuan'          => 'Pcs',
            'total_pesanan'   => 100,
            'qty_request'     => 100,
            'qty_approved'    => 0,
            'qty_issued'      => 0,
            'qty_returned'    => 0,
        ]);

        $imrService->approve($imrNon, ['items' => [['qty_approved' => 100]]]);
        $this->assertEquals(400.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));

        $imrService->issue($imrNon->fresh('items'), ['items' => [['qty_issue' => 100]]]);
        $summaryNon = $stockService->getStockSummary($this->rawMaterial->id);
        $this->assertEquals(400.0, $summaryNon['non_ppn_on_hand']);
        $this->assertEquals(400.0, $summaryNon['non_ppn_available']);
        $this->assertEquals(0.0, $summaryNon['ppn_on_hand']);

        // 4. Internal Return dari IMR Non-PPN -> kembali HANYA ke keranjang NON_PPN
        $intRet = InternalReturn::create([
            'no_return'      => 'INT-NON-' . rand(10000, 99999),
            'imr_id'         => $imrNon->id,
            'tanggal_return' => now()->toDateString(),
            'status'         => 'draft',
            'alasan'         => 'Sisa kertas 25 lembar',
        ]);
        InternalReturnItem::create([
            'internal_return_id'   => $intRet->id,
            'imr_printing_item_id' => $imrNonItem->id,
            'item_id'              => $this->rawMaterial->id,
            'qty_return'           => 25,
            'catatan'              => 'Kondisi baik',
        ]);

        app(InternalReturnService::class)->approve($intRet);
        $this->assertEquals(425.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));
        $this->assertEquals(0.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::PPN));
    }

    public function test_subcount_out_and_in_preserve_tax_type(): void
    {
        $stockService = app(StockService::class);
        $subService = app(SubcontractService::class);

        $stockService->increaseStock($this->rawMaterial->id, 200, null, 'Seed Non-PPN Subcount', TaxType::NON_PPN);

        $subOut = $subService->createSubcountOut([
            'supplier_id'      => $this->supplier->id,
            'tax_type'         => TaxType::NON_PPN,
            'jenis_proses'     => 'LAMINASI',
            'tanggal_subcount' => now()->toDateString(),
            'admin_produksi'   => 'PIC Test',
            'items'            => [
                [
                    'sumber_item' => 'material',
                    'item_id'     => $this->rawMaterial->id,
                    'nama_produk' => $this->rawMaterial->nama_master_item,
                    'satuan_id'   => $this->satuan->id,
                    'qty'         => 100,
                ],
            ],
        ]);

        $this->assertSame(TaxType::NON_PPN, $subOut->tax_type);
        $stockAfterOut = \App\Models\MaterialStock::where('item_id', $this->rawMaterial->id)
            ->where('tax_type', TaxType::NON_PPN)
            ->firstOrFail();
        $this->assertEquals(100.0, (float) $stockAfterOut->on_hand);
        $this->assertEquals(100.0, (float) $stockAfterOut->allocation);

        $subIn = $subService->createSubcountIn([
            'subcount_out_id'        => $subOut->id,
            'supplier_id'            => $this->supplier->id,
            'tanggal_subcount'       => now()->toDateString(),
            'surat_jalan_pengiriman' => 'SJ-VND-SUB-' . rand(1000, 9999),
            'admin_produksi'         => 'PIC Test',
            'items'                  => [
                [
                    'subcount_out_id'  => $subOut->id,
                    'item_asal_id'     => $this->rawMaterial->id,
                    'item_hasil_id'    => $this->subcountResultMaterial->id,
                    'tipe_hasil'       => 'material',
                    'satuan_asal_id'   => $this->satuan->id,
                    'satuan_hasil_id'  => $this->satuan->id,
                    'qty_dikirim'      => 100,
                    'qty_asal_dipakai' => 100,
                    'qty_diterima'     => 95,
                    'qty_waste'        => 5,
                ],
            ],
        ]);

        $this->assertSame(TaxType::NON_PPN, $subIn->tax_type);
        $this->assertEquals(100.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));
        $this->assertEquals(95.0, $stockService->getAvailableStock($this->subcountResultMaterial->id, TaxType::NON_PPN));
        $this->assertEquals(0.0, $stockService->getAvailableStock($this->subcountResultMaterial->id, TaxType::PPN));
    }

    public function test_packaging_finish_good_surat_jalan_and_invoice_segregate_tax_pools(): void
    {
        $prodService = app(ProductionService::class);
        $fgStockService = app(FinishGoodStockService::class);
        $sjService = app(SuratJalanService::class);
        $invoiceService = app(InvoiceService::class);

        // Buat 2 SO untuk produk yang sama: 1 NON_PPN, 1 PPN
        $soNon = SalesOrder::create([
            'no_sales_order' => 'SO-FG-NON-' . rand(10000, 99999),
            'customer_id'    => $this->customerNonPpn->id,
            'tax_type'       => TaxType::NON_PPN,
            'order_type'     => 'SPK',
            'itemable_id'    => $this->finishGood->id,
            'itemable_type'  => FinishGoodItem::class,
            'product_name'   => $this->finishGood->nama_barang,
            'qty'            => 1000,
            'harga_pcs'      => 1000,
        ]);
        $spkNon = MasterSpk::create([
            'sales_order_id' => $soNon->id,
            'no_spk'         => 'SPK-FG-NON-' . rand(10000, 99999),
            'kode_ik'        => 'IK-FG-N',
            'status'         => 'ON PROCESS',
        ]);

        $soPpn = SalesOrder::create([
            'no_sales_order' => 'SO-FG-PPN-' . rand(10000, 99999),
            'customer_id'    => $this->customerPpn->id,
            'tax_type'       => TaxType::PPN,
            'order_type'     => 'SPK',
            'itemable_id'    => $this->finishGood->id,
            'itemable_type'  => FinishGoodItem::class,
            'product_name'   => $this->finishGood->nama_barang,
            'qty'            => 500,
            'harga_pcs'      => 1000,
        ]);
        $spkPpn = MasterSpk::create([
            'sales_order_id' => $soPpn->id,
            'no_spk'         => 'SPK-FG-PPN-' . rand(10000, 99999),
            'kode_ik'        => 'IK-FG-P',
            'status'         => 'ON PROCESS',
        ]);

        // 1. Packaging SPK NON_PPN 1000 pcs -> hanya masuk FinishGoodStock(NON_PPN)
        $prodService->recordPackaging([
            'spk_id'              => $spkNon->id,
            'tanggal_packaging'   => now()->toDateString(),
            'jenis_transfer'      => 'reguler',
            'satuan_kemasan'      => 'Dus',
            'jumlah_satuan_penuh' => 10,
            'qty_per_satuan_penuh'=> 100,
            'jumlah_satuan_sisa'  => 0,
            'qty_per_satuan_sisa' => 0,
        ]);

        $this->assertEquals(1000.0, $fgStockService->getAvailableStock($this->finishGood->id, TaxType::NON_PPN));
        $this->assertEquals(0.0, $fgStockService->getAvailableStock($this->finishGood->id, TaxType::PPN));

        // 2. HARD-BLOCK: Surat Jalan untuk SO PPN harus GAGAL karena FinishGoodStock(PPN) = 0!
        $sjPpnBlocked = false;
        try {
            $sjService->createSuratJalan([
                'sales_order_id'      => $soPpn->id,
                'tanggal_surat_jalan' => now()->toDateString(),
                'qty_pengiriman'      => 100,
                'transportasi'        => 'Box',
                'no_polisi'           => 'L 1234 AA',
                'driver'              => 'Sopir Test',
                'pengirim'            => 'Admin Test',
                'alamat_tujuan'       => 'Surabaya',
            ]);
        } catch (ValidationException $e) {
            $sjPpnBlocked = true;
        }
        $this->assertTrue($sjPpnBlocked, 'Surat Jalan SO PPN harus diblokir jika stok barang jadi hanya ada di Non-PPN.');

        // 3. Surat Jalan untuk SO NON_PPN (600 pcs) -> SUKSES & Invoice otomatis PPN 0%
        $sjNon = $sjService->createSuratJalan([
            'sales_order_id'      => $soNon->id,
            'tanggal_surat_jalan' => now()->toDateString(),
            'qty_pengiriman'      => 600,
            'transportasi'        => 'Box',
            'no_polisi'           => 'L 5678 BB',
            'driver'              => 'Sopir Non',
            'pengirim'            => 'Admin Test',
            'alamat_tujuan'       => 'Sidoarjo',
        ]);
        $this->assertSame(TaxType::NON_PPN, $sjNon->tax_type);
        $this->assertEquals(400.0, $fgStockService->getAvailableStock($this->finishGood->id, TaxType::NON_PPN));

        $autofillNon = $invoiceService->resolveAutofillFromSuratJalan($sjNon);
        $this->assertEquals(0.0, $autofillNon['ppn']);

        $invNon = $invoiceService->createInvoice([
            'surat_jalan_id'      => $sjNon->id,
            'tanggal_invoice'     => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
        ]);
        $this->assertEquals(0.0, (float) $invNon->ppn);
        $this->assertEquals(600000.0, (float) $invNon->grand_total);

        // 4. Packaging SPK PPN (500 pcs) -> Surat Jalan PPN -> Invoice otomatis PPN 11%
        $prodService->recordPackaging([
            'spk_id'              => $spkPpn->id,
            'tanggal_packaging'   => now()->toDateString(),
            'jenis_transfer'      => 'reguler',
            'satuan_kemasan'      => 'Dus',
            'jumlah_satuan_penuh' => 5,
            'qty_per_satuan_penuh'=> 100,
            'jumlah_satuan_sisa'  => 0,
            'qty_per_satuan_sisa' => 0,
        ]);

        $sjPpn = $sjService->createSuratJalan([
            'sales_order_id'      => $soPpn->id,
            'tanggal_surat_jalan' => now()->toDateString(),
            'qty_pengiriman'      => 500,
            'transportasi'        => 'Box',
            'no_polisi'           => 'L 9999 CC',
            'driver'              => 'Sopir PPN',
            'pengirim'            => 'Admin Test',
            'alamat_tujuan'       => 'Jakarta',
        ]);
        $this->assertSame(TaxType::PPN, $sjPpn->tax_type);
        $this->assertEquals(0.0, $fgStockService->getAvailableStock($this->finishGood->id, TaxType::PPN));
        $this->assertEquals(400.0, $fgStockService->getAvailableStock($this->finishGood->id, TaxType::NON_PPN));

        $invPpn = $invoiceService->createInvoice([
            'surat_jalan_id'      => $sjPpn->id,
            'tanggal_invoice'     => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
        ]);
        $this->assertEquals(11.0, (float) $invPpn->ppn);
        $this->assertEquals(555000.0, (float) $invPpn->grand_total); // 500,000 + 11% PPN
    }

    public function test_pracetak_plate_stock_segregation_and_hard_block(): void
    {
        $pracetakService = app(PracetakStockService::class);

        $plate = MasterMaterialPlate::create([
            'kode_material'    => 'PLT-TX-' . rand(1000, 9999),
            'nama_material'    => 'Plate Flexo 1.14mm Tax Test',
            'brand'            => 'Dupont',
            'ketebalan_mm'     => 1.14,
            'panjang_sheet_mm' => 1000,
            'lebar_sheet_mm'   => 1000,
            'satuan_id'        => $this->satuan->id,
            'harga_beli'       => 500000,
            'supplier_id'      => $this->supplier->id,
            'status'           => 'aktif',
        ]);

        // Terima 10 sheet Plate jalur NON_PPN
        $penerimaan = PracetakPenerimaan::create([
            'nomor_penerimaan' => 'PP-NON-' . rand(10000, 99999),
            'tanggal_terima'   => now()->toDateString(),
            'tax_type'         => TaxType::NON_PPN,
            'supplier_id'      => $this->supplier->id,
            'status'           => 'draft',
        ]);
        PracetakPenerimaanItem::create([
            'pracetak_penerimaan_id'   => $penerimaan->id,
            'master_material_plate_id' => $plate->id,
            'qty_sheet'                => 10,
            'harga_satuan'             => 500000,
            'subtotal'                 => 5000000,
        ]);

        $pracetakService->postPenerimaan($penerimaan, $this->admin->id);

        $stockNon = PracetakMaterialStock::where('master_material_plate_id', $plate->id)->where('tax_type', TaxType::NON_PPN)->first();
        $stockPpn = PracetakMaterialStock::where('master_material_plate_id', $plate->id)->where('tax_type', TaxType::PPN)->first();
        $this->assertEquals(10.0, (float) $stockNon?->stok_sheet_utuh);
        $this->assertEquals(0.0, (float) ($stockPpn?->stok_sheet_utuh ?? 0));

        // Buat SPK PPN & SPK NON_PPN
        $soPpn = SalesOrder::create([
            'no_sales_order' => 'SO-PLT-P-' . rand(10000, 99999),
            'customer_id'    => $this->customerPpn->id,
            'tax_type'       => TaxType::PPN,
            'order_type'     => 'SPK',
            'itemable_id'    => $this->finishGood->id,
            'itemable_type'  => FinishGoodItem::class,
            'qty'            => 1000,
            'harga_pcs'      => 1000,
        ]);
        $spkPpn = MasterSpk::create([
            'sales_order_id' => $soPpn->id,
            'no_spk'         => 'SPK-PLT-P-' . rand(10000, 99999),
            'kode_ik'        => 'IK-PL-P',
            'status'         => 'ON PROCESS',
        ]);

        $soNon = SalesOrder::create([
            'no_sales_order' => 'SO-PLT-N-' . rand(10000, 99999),
            'customer_id'    => $this->customerNonPpn->id,
            'tax_type'       => TaxType::NON_PPN,
            'order_type'     => 'SPK',
            'itemable_id'    => $this->finishGood->id,
            'itemable_type'  => FinishGoodItem::class,
            'qty'            => 1000,
            'harga_pcs'      => 1000,
        ]);
        $spkNon = MasterSpk::create([
            'sales_order_id' => $soNon->id,
            'no_spk'         => 'SPK-PLT-N-' . rand(10000, 99999),
            'kode_ik'        => 'IK-PL-N',
            'status'         => 'ON PROCESS',
        ]);

        // HARD-BLOCK: Pracetak SPK PPN memakai plate saat stok PPN = 0 -> WAJIB GAGAL
        $procPpn = PracetakProcess::create([
            'spk_id'    => $spkPpn->id,
            'qty'       => 2,
            'nama_plat' => 'Plat PPN Blocked',
            'status'    => 'plat_making',
        ]);
        $usagePpn = PracetakMaterialUsage::create([
            'pracetak_process_id'      => $procPpn->id,
            'master_material_plate_id' => $plate->id,
            'jenis_pemakaian'          => 'produksi',
            'jumlah_plate'             => 2,
            'qty_sheet_terpakai'       => 2,
            'harga_satuan_snapshot'    => 500000,
            'total_biaya'              => 1000000,
            'status'                   => 'draft',
        ]);

        $plateBlocked = false;
        try {
            $pracetakService->postMaterialUsage($usagePpn, $this->admin->id);
        } catch (DomainException $e) {
            $plateBlocked = true;
            $this->assertStringContainsString('PPN', $e->getMessage());
        }
        $this->assertTrue($plateBlocked, 'Pemakaian plate SPK PPN harus diblokir saat stok plate PPN kosong.');

        // Pracetak SPK NON_PPN memakai 2 sheet -> SUKSES
        $procNon = PracetakProcess::create([
            'spk_id'    => $spkNon->id,
            'qty'       => 2,
            'nama_plat' => 'Plat Non-PPN OK',
            'status'    => 'plat_making',
        ]);
        $usageNon = PracetakMaterialUsage::create([
            'pracetak_process_id'      => $procNon->id,
            'master_material_plate_id' => $plate->id,
            'jenis_pemakaian'          => 'produksi',
            'jumlah_plate'             => 2,
            'qty_sheet_terpakai'       => 2,
            'harga_satuan_snapshot'    => 500000,
            'total_biaya'              => 1000000,
            'status'                   => 'draft',
        ]);

        $pracetakService->postMaterialUsage($usageNon, $this->admin->id);
        $stockNon->refresh();
        $this->assertEquals(8.0, (float) $stockNon->stok_sheet_utuh);
    }

    public function test_one_way_reclassification_and_opening_balance_split_across_all_three_pools(): void
    {
        $stockService = app(StockService::class);
        $fgService = app(FinishGoodStockService::class);
        $pracetakService = app(PracetakStockService::class);

        // ============================================================
        // A. MaterialStock: Reklasifikasi 1 Arah + Pecah Saldo Awal
        // ============================================================
        $stockService->increaseStock($this->rawMaterial->id, 1000, null, 'Saldo Awal PPN', TaxType::PPN);

        // Opsi 3A: Pecah Saldo Awal 300 ke Non-PPN (total fisik tetap 1000)
        $split = $stockService->splitOpeningBalance($this->rawMaterial->id, 300, 'Split migrasi awal 70/30');
        $this->assertEquals(700.0, (float) $split['source']->on_hand);
        $this->assertEquals(300.0, (float) $split['target']->on_hand);

        // Kebijakan B: Reklasifikasi darurat PPN -> NON_PPN 100 pcs
        $reclass = $stockService->reclassifyStock(
            $this->rawMaterial->id,
            TaxType::PPN,
            TaxType::NON_PPN,
            100,
            'Darurat SPK Non-PPN disetujui Direktur'
        );
        $this->assertEquals(600.0, (float) $reclass['source']->on_hand);
        $this->assertEquals(400.0, (float) $reclass['target']->on_hand);

        // WAJIB TOLAK: NON_PPN -> PPN dilarang mutlak
        $this->expectExceptionOnce(InvalidArgumentException::class, function () use ($stockService) {
            $stockService->reclassifyStock($this->rawMaterial->id, TaxType::NON_PPN, TaxType::PPN, 50, 'Coba ilegal');
        });

        // WAJIB TOLAK: Alasan kosong
        $this->expectExceptionOnce(InvalidArgumentException::class, function () use ($stockService) {
            $stockService->reclassifyStock($this->rawMaterial->id, TaxType::PPN, TaxType::NON_PPN, 50, '   ');
        });

        // ============================================================
        // B. FinishGoodStock: 1 Arah PPN -> NON_PPN (NON_PPN -> PPN dilarang)
        // ============================================================
        $fgService->increaseStock($this->finishGood->id, 500, null, 'MANUAL_ADJUSTMENT', null, 'Seed FG PPN', TaxType::PPN);
        $fgRes = $fgService->reclassifyStock($this->finishGood->id, TaxType::PPN, TaxType::NON_PPN, 150, 'Alokasi buffer ke Non-PPN');
        $this->assertEquals(350.0, (float) $fgRes['source']->on_hand);
        $this->assertEquals(150.0, (float) $fgRes['target']->on_hand);

        $this->expectExceptionOnce(InvalidArgumentException::class, function () use ($fgService) {
            $fgService->reclassifyStock($this->finishGood->id, TaxType::NON_PPN, TaxType::PPN, 50, 'Coba ilegal FG');
        });

        // ============================================================
        // C. PracetakMaterialStock: 1 Arah PPN -> NON_PPN (NON_PPN -> PPN dilarang)
        // ============================================================
        $plate = MasterMaterialPlate::create([
            'kode_material'    => 'PLT-RC-' . rand(1000, 9999),
            'nama_material'    => 'Plate Reclass Test',
            'brand'            => 'Asahi',
            'ketebalan_mm'     => 1.14,
            'panjang_sheet_mm' => 1000,
            'lebar_sheet_mm'   => 1000,
            'satuan_id'        => $this->satuan->id,
            'harga_beli'       => 400000,
            'supplier_id'      => $this->supplier->id,
            'status'           => 'aktif',
        ]);

        $penerimaan = PracetakPenerimaan::create([
            'nomor_penerimaan' => 'PP-RC-' . rand(10000, 99999),
            'tanggal_terima'   => now()->toDateString(),
            'tax_type'         => TaxType::PPN,
            'supplier_id'      => $this->supplier->id,
            'status'           => 'draft',
        ]);
        PracetakPenerimaanItem::create([
            'pracetak_penerimaan_id'   => $penerimaan->id,
            'master_material_plate_id' => $plate->id,
            'qty_sheet'                => 10,
            'harga_satuan'             => 400000,
            'subtotal'                 => 4000000,
        ]);
        $pracetakService->postPenerimaan($penerimaan, $this->admin->id);

        $pltRes = $pracetakService->reclassifyStock($plate->id, TaxType::PPN, TaxType::NON_PPN, 3, 'Pinjam plate PPN untuk SPK Non-PPN');
        $this->assertEquals(7.0, (float) $pltRes['source']->stok_sheet_utuh);
        $this->assertEquals(3.0, (float) $pltRes['target']->stok_sheet_utuh);
        $this->assertEquals(2800000.0, (float) $pltRes['source']->total_nilai_stok);
        $this->assertEquals(1200000.0, (float) $pltRes['target']->total_nilai_stok);

        $this->expectExceptionOnce(DomainException::class, function () use ($pracetakService, $plate) {
            $pracetakService->reclassifyStock($plate->id, TaxType::NON_PPN, TaxType::PPN, 1, 'Coba ilegal plate');
        });
    }

    public function test_warehouse_filament_pages_render_and_enforce_reclassify_role_guards(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $stockService = app(StockService::class);
        $stockPpn = $stockService->increaseStock($this->rawMaterial->id, 250, null, 'UI Seed PPN', TaxType::PPN);
        $stockNon = $stockService->increaseStock($this->rawMaterial->id, 100, null, 'UI Seed Non-PPN', TaxType::NON_PPN);

        // Super Admin dapat melihat & menjalankan Reklasifikasi 1 Arah pada baris PPN, tapi TIDAK pada baris Non-PPN
        $this->actingAs($this->admin);
        Livewire::test(ListMaterialStocks::class)
            ->assertSuccessful()
            ->assertTableActionVisible('reclassify', $stockPpn)
            ->assertTableActionHidden('reclassify', $stockNon)
            ->assertTableActionVisible('split_opening', $stockPpn)
            ->assertTableActionHidden('split_opening', $stockNon)
            ->callTableAction('reclassify', $stockPpn, [
                'qty'    => 50,
                'reason' => 'Uji reklasifikasi dari UI Warehouse oleh Super Admin',
            ])
            ->assertHasNoTableActionErrors();

        $this->assertEquals(200.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::PPN));
        $this->assertEquals(150.0, $stockService->getAvailableStock($this->rawMaterial->id, TaxType::NON_PPN));

        // Warehouse role: TIDAK boleh lihat Reklasifikasi (khusus Direksi/Finance/Super Admin), tetapi BOLEH Pecah Saldo Awal (Opsi 3A)
        $whRole = Role::firstOrCreate(['name' => 'warehouse', 'guard_name' => 'web']);
        $whRole->givePermissionTo(Permission::firstOrCreate(['name' => 'view_any_material::stock', 'guard_name' => 'web']));
        $whUser = User::factory()->create(['name' => 'Warehouse Guard Test']);
        $whUser->assignRole($whRole);

        $this->actingAs($whUser);
        Livewire::test(ListMaterialStocks::class)
            ->assertSuccessful()
            ->assertTableActionHidden('reclassify', $stockPpn->fresh())
            ->assertTableActionVisible('split_opening', $stockPpn->fresh());

        // Render FinishGoodStock & PracetakMaterialStock pages cleanly under Super Admin
        $this->actingAs($this->admin);
        Livewire::test(ListFinishGoodStocks::class)->assertSuccessful();
        Livewire::test(ListPracetakMaterialStocks::class)->assertSuccessful();

        // Verifikasi istilah disamarkan menjadi 'NPN' di seluruh helper TaxType (tanpa mengubah kode DB 'NON_PPN')
        $this->assertSame('NPN', TaxType::label(TaxType::NON_PPN));
        $this->assertSame('PPN', TaxType::label(TaxType::PPN));
        $this->assertSame(TaxType::NON_PPN, TaxType::normalize('NPN'));
        $this->assertSame('NPN', TaxType::shortOptions()[TaxType::NON_PPN]);
        $this->assertStringContainsString('NPN', TaxType::options()[TaxType::NON_PPN]);
        $this->assertStringNotContainsString('Non-PPN', TaxType::options()[TaxType::NON_PPN]);
    }

    protected function expectExceptionOnce(string $exceptionClass, callable $callback): void
    {
        $thrown = false;
        try {
            $callback();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($exceptionClass, $e);
            $thrown = true;
        }
        $this->assertTrue($thrown, "Expected exception {$exceptionClass} was not thrown.");
    }
}
