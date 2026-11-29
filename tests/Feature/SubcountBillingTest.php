<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\PoBillingResource\Pages\CreatePoBilling;
use App\Filament\Admin\Resources\PoBillingResource\Pages\EditPoBilling;
use App\Filament\Admin\Resources\PoBillingResource\Pages\ListPoBillings;
use App\Filament\Admin\Resources\PoBillingResource\Pages\ViewPoBilling;
use App\Filament\Admin\Resources\PoBillingResource\RelationManagers\PaymentsRelationManager;
use App\Filament\Admin\Resources\SubcountInResource\Pages\CreateSubcountIn;
use App\Filament\Admin\Resources\SubcountInResource\Pages\ListSubcountIns;
use App\Filament\Admin\Resources\SubcountOutResource\Pages\CreateSubcountOut;
use App\Models\CoaMovement;
use App\Models\FinishGoodItem;
use App\Models\FinishGoodStock;
use App\Models\MasterCOA;
use App\Models\MasterSatuan;
use App\Models\MasterSpk;
use App\Models\MasterSupplier;
use App\Models\MetodeBayar;
use App\Models\PoBilling;
use App\Models\SubcountIn;
use App\Models\SubcountOut;
use App\Models\User;
use App\Services\Finance\FinancialReportService;
use App\Services\Finance\PoBillingService;
use App\Services\Finance\PoBillPayService;
use App\Services\Finance\TreasuryService;
use App\Services\Subcontract\SubcontractService;
use App\Support\MoneyHelper;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class SubcountBillingTest extends TestCase
{
    use DatabaseTransactions;

    protected function createSubcountFixture(float $qty = 50000.0, float $hargaJasa = 200.0): array
    {
        $supplier = MasterSupplier::firstOrFail();
        $fg = FinishGoodItem::firstOrFail();
        $spk = MasterSpk::first();
        $satuan = MasterSatuan::first();

        $stockBefore = (float) (FinishGoodStock::where('finish_good_item_id', $fg->id)->value('on_hand') ?? 0);

        $subService = app(SubcontractService::class);

        $subcountOut = $subService->createSubcountOut([
            'tanggal_subcount'       => now()->toDateString(),
            'tanggal_target_selesai' => now()->addDays(5)->toDateString(),
            'supplier_id'            => $supplier->id,
            'jenis_proses'           => 'FULL_MAKLON',
            'admin_produksi'         => 'Admin Test',
            'surat_jalan_subcount'   => 'AUTO',
            'items'                  => [
                [
                    'sumber_item' => 'spk',
                    'spk_id'      => $spk?->id,
                    'item_id'     => null,
                    'qty'         => $qty,
                    'harga_jasa'  => $hargaJasa,
                    'satuan_id'   => $satuan?->id,
                    'nama_produk' => $fg->nama_barang,
                    'catatan'     => 'Maklon full test',
                ],
            ],
        ]);

        $subcountIn = $subService->createSubcountIn([
            'no_subcount'            => 'AUTO',
            'subcount_out_id'        => $subcountOut->id,
            'supplier_id'            => $supplier->id,
            'tanggal_subcount'       => now()->toDateString(),
            'surat_jalan_pengiriman' => 'SJ-VND-' . strtoupper(uniqid()),
            'admin_produksi'         => 'Admin Test',
            'items'                  => [
                [
                    'subcount_out_id'     => $subcountOut->id,
                    'spk_id'              => $spk?->id,
                    'item_asal_id'        => null,
                    'tipe_hasil'          => 'finish_good',
                    'finish_good_item_id' => $fg->id,
                    'qty_dikirim'         => $qty,
                    'qty_diterima'        => $qty,
                    'keterangan'          => 'Diterima lengkap',
                ],
            ],
        ]);

        return [
            'supplier'     => $supplier,
            'fg'           => $fg,
            'spk'          => $spk,
            'subcountOut'  => $subcountOut,
            'subcountIn'   => $subcountIn,
            'stockBefore'  => $stockBefore,
        ];
    }

    public function test_subcount_out_to_in_to_billing_with_ppn_and_pph23_posts_balanced_double_entry_journal(): void
    {
        $fx = $this->createSubcountFixture(qty: 50000, hargaJasa: 200);
        $fg = $fx['fg'];
        $subcountIn = $fx['subcountIn'];

        // Stok FG bertambah tepat 1x saat Subcount In
        $stockAfterSubIn = (float) FinishGoodStock::where('finish_good_item_id', $fg->id)->value('on_hand');
        $this->assertEquals(round($fx['stockBefore'] + 50000, 2), round($stockAfterSubIn, 2));

        // Buat Tagihan Vendor dari Subcount In dengan PPN 11% dan PPh 23 2%
        $billingService = app(PoBillingService::class);
        $draftItems = $billingService->buildSubcountDraftItems($subcountIn);

        $this->assertCount(1, $draftItems);
        $this->assertEquals(200.0, (float) $draftItems[0]['harga']);
        $this->assertEquals(50000.0, (float) $draftItems[0]['qty']);

        $billing = $billingService->createBilling([
            'source_type'         => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id'      => $subcountIn->id,
            'invoice_vendor'      => 'INV-MAKLON-2026-001',
            'periode'             => now()->year,
            'tanggal_transaksi'   => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
            'ppn_rate'            => 11,
            'pph23_rate'          => 2,
            'ongkir'              => 0,
            'dp'                  => 0,
            'items'               => $draftItems,
        ]);

        // 1. Verifikasi nominal header tagihan
        $this->assertTrue($billing->isSubcount());
        $this->assertNull($billing->penerimaan_barang_id);
        $this->assertNull($billing->purchase_order_id);
        $this->assertEquals($subcountIn->id, $billing->subcount_in_id);
        $this->assertEquals($fx['subcountOut']->id, $billing->subcount_out_id);
        $this->assertEquals($fx['supplier']->id, $billing->supplier_id);
        $this->assertEquals(10000000.00, round((float) $billing->total_barang, 2));
        $this->assertEquals(1100000.00, round((float) $billing->ppn, 2));
        $this->assertEquals(200000.00, round((float) $billing->pph23, 2));
        $this->assertEquals(10900000.00, round((float) $billing->grand_total, 2));

        // 2. Verifikasi relasi item ke SubcountInItem, SPK, FinishGood
        $line = $billing->items->first();
        $this->assertNotNull($line);
        $this->assertEquals($subcountIn->items->first()->id, $line->subcount_in_item_id);
        $this->assertEquals($fx['spk']?->id, $line->spk_id);
        $this->assertEquals($fg->id, $line->finish_good_item_id);

        // 3. Zero Stock Double-Counting: stok FG tidak berubah setelah pembuatan tagihan
        $stockAfterBilling = (float) FinishGoodStock::where('finish_good_item_id', $fg->id)->value('on_hand');
        $this->assertEquals(round($stockAfterSubIn, 2), round($stockAfterBilling, 2));

        // 4. Verifikasi Double-Entry GL Journal (CoaMovement)
        $movements = CoaMovement::where('reference_type', 'PO_BILLING')
            ->where('reference_id', $billing->id)
            ->with('coa')
            ->get();

        $this->assertCount(4, $movements);

        $totalDebit = round((float) $movements->sum('debit'), 2);
        $totalKredit = round((float) $movements->sum('kredit'), 2);
        $this->assertEquals(11100000.00, $totalDebit);
        $this->assertEquals($totalDebit, $totalKredit, 'Jurnal akrual Subcount Billing harus seimbang (Debit == Kredit)');

        $ts = app(TreasuryService::class);
        $biayaCoa = $ts->resolveBiayaSubcountCoa();
        $ppnCoa = $ts->resolvePpnMasukanCoa();
        $hutangCoa = $ts->resolveHutangUsahaCoa();
        $pph23Coa = $ts->resolveHutangPph23Coa();

        $this->assertEquals('502.302', trim((string) $biayaCoa->kode_akun));
        $this->assertEquals('201.101', trim((string) $hutangCoa->kode_akun));
        $this->assertEquals('201.303', trim((string) $pph23Coa->kode_akun));

        $this->assertEquals(10000000.00, round((float) $movements->where('coa_id', $biayaCoa->id)->sum('debit'), 2));
        $this->assertEquals(1100000.00, round((float) $movements->where('coa_id', $ppnCoa->id)->sum('debit'), 2));
        $this->assertEquals(10900000.00, round((float) $movements->where('coa_id', $hutangCoa->id)->sum('kredit'), 2));
        $this->assertEquals(200000.00, round((float) $movements->where('coa_id', $pph23Coa->id)->sum('kredit'), 2));
    }

    public function test_subcount_billing_non_pkp_without_ppn_with_pph23_and_dp_stays_balanced(): void
    {
        $fx = $this->createSubcountFixture(qty: 50000, hargaJasa: 200);
        $billingService = app(PoBillingService::class);

        $billing = $billingService->createBilling([
            'source_type'         => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id'      => $fx['subcountIn']->id,
            'periode'             => now()->year,
            'tanggal_transaksi'   => now()->toDateString(),
            'ppn_rate'            => 0,
            'pph23_rate'          => 2,
            'ongkir'              => 0,
            'dp'                  => 1000000,
        ]);

        // DPP 10jt, PPN 0, PPh23 200rb, DP 1jt => Netto Hutang 8.8jt
        $this->assertEquals(10000000.00, round((float) $billing->total_barang, 2));
        $this->assertEquals(0.00, round((float) $billing->ppn, 2));
        $this->assertEquals(200000.00, round((float) $billing->pph23, 2));
        $this->assertEquals(8800000.00, round((float) $billing->grand_total, 2));

        $movements = CoaMovement::where('reference_type', 'PO_BILLING')
            ->where('reference_id', $billing->id)
            ->get();

        $this->assertEquals(9000000.00, round((float) $movements->sum('debit'), 2));
        $this->assertEquals(9000000.00, round((float) $movements->sum('kredit'), 2));
    }

    public function test_duplicate_subcount_billing_is_blocked(): void
    {
        $fx = $this->createSubcountFixture(qty: 1000, hargaJasa: 500);
        $billingService = app(PoBillingService::class);

        $billingService->createBilling([
            'source_type'       => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id'    => $fx['subcountIn']->id,
            'periode'           => now()->year,
            'tanggal_transaksi' => now()->toDateString(),
            'ppn_rate'          => 0,
            'pph23_rate'        => 2,
        ]);

        $this->expectException(ValidationException::class);

        $billingService->createBilling([
            'source_type'       => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id'    => $fx['subcountIn']->id,
            'periode'           => now()->year,
            'tanggal_transaksi' => now()->toDateString(),
            'ppn_rate'          => 0,
            'pph23_rate'        => 2,
        ]);
    }

    public function test_subcount_in_delete_guard_and_unpaid_billing_delete_reverses_journal(): void
    {
        $fx = $this->createSubcountFixture(qty: 2000, hargaJasa: 300);
        $subcountIn = $fx['subcountIn'];

        $subService = app(SubcontractService::class);
        $billingService = app(PoBillingService::class);

        $billing = $billingService->createBilling([
            'source_type'       => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id'    => $subcountIn->id,
            'periode'           => now()->year,
            'tanggal_transaksi' => now()->toDateString(),
            'ppn_rate'          => 0,
            'pph23_rate'        => 2,
        ]);

        // Subcount In tidak boleh dihapus selama masih ada tagihan
        $this->assertFalse($subService->canDeleteSubcountIn($subcountIn));
        try {
            $subService->deleteSubcountIn($subcountIn);
            $this->fail('SubcountIn dengan tagihan seharusnya tidak bisa dihapus.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('Tagihan Vendor', $e->getMessage());
        }

        // Hapus tagihan yang belum dibayar -> jurnal PO_BILLING ikut dibersihkan
        $this->assertTrue($billingService->canDelete($billing));
        $billingService->deleteBilling($billing);

        $this->assertEquals(0, CoaMovement::where('reference_type', 'PO_BILLING')->where('reference_id', $billing->id)->count());
        $this->assertTrue($subService->canDeleteSubcountIn($subcountIn->fresh()));
    }

    public function test_subcount_billing_partial_and_full_payment_and_hutang_report_visibility(): void
    {
        $fx = $this->createSubcountFixture(qty: 50000, hargaJasa: 200);
        $billingService = app(PoBillingService::class);
        $payService = app(PoBillPayService::class);

        $billing = $billingService->createBilling([
            'source_type'         => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id'      => $fx['subcountIn']->id,
            'periode'             => now()->year,
            'tanggal_transaksi'   => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
            'ppn_rate'            => 11,
            'pph23_rate'          => 2,
        ]);

        // Muncul di Laporan Kartu Hutang AP dengan label Subcount
        $reportBefore = app(FinancialReportService::class)->getDebtReceivableReport(now()->toDateString());
        $foundOpen = collect($reportBefore['open_po_billings'])->firstWhere('id', $billing->id);
        $this->assertNotNull($foundOpen);
        $this->assertEquals(PoBilling::SOURCE_SUBCOUNT_IN, $foundOpen['source_type']);
        $this->assertStringContainsString($fx['subcountIn']->no_subcount, $foundOpen['ref_label']);
        $this->assertEquals(10900000.00, $foundOpen['sisa_tagihan']);

        $metode = MetodeBayar::firstOrFail();
        $kasCoa = MasterCOA::where('kode_akun', 'like', '101.00%')->orderBy('kode_akun')->firstOrFail();
        $hutangCoa = app(TreasuryService::class)->resolveHutangUsahaCoa();

        // Pembayaran termin 1 (Partial: Rp 4.900.000)
        $pay1 = $payService->recordPayment([
            'po_billing_id'      => $billing->id,
            'tanggal_pembayaran' => now()->toDateString(),
            'gudang'             => 'TTC',
            'periode'            => now()->year,
            'items'              => [
                [
                    'metode_bayar_id'    => $metode->id,
                    'nominal_pembayaran' => 4900000,
                    'coa_debit_id'       => $hutangCoa->id,
                    'coa_kredit_id'      => $kasCoa->id,
                    'mata_uang'          => 'IDR',
                    'memo'               => 'Termin 1 Subcount',
                ],
            ],
        ]);

        $billing->refresh();
        $this->assertEquals('Partial', $billing->status);
        $this->assertEquals(6000000.00, round($billing->sisa_tagihan, 2));
        $this->assertFalse($billingService->canDelete($billing));

        $pay1Movs = CoaMovement::where('reference_type', 'PO_BILL_PAY')->where('reference_id', $pay1->id)->get();
        $this->assertEquals(4900000.00, round((float) $pay1Movs->where('coa_id', $hutangCoa->id)->sum('debit'), 2));
        $this->assertEquals(4900000.00, round((float) $pay1Movs->where('coa_id', $kasCoa->id)->sum('kredit'), 2));

        // Pelunasan sisa (Rp 6.000.000)
        $payService->recordPayment([
            'po_billing_id'      => $billing->id,
            'tanggal_pembayaran' => now()->toDateString(),
            'gudang'             => 'TTC',
            'periode'            => now()->year,
            'items'              => [
                [
                    'metode_bayar_id'    => $metode->id,
                    'nominal_pembayaran' => 6000000,
                    'coa_debit_id'       => $hutangCoa->id,
                    'coa_kredit_id'      => $kasCoa->id,
                    'mata_uang'          => 'IDR',
                    'memo'               => 'Pelunasan Subcount',
                ],
            ],
        ]);

        $billing->refresh();
        $this->assertEquals('Paid', $billing->status);
        $this->assertEquals(0.00, round($billing->sisa_tagihan, 2));

        // Sudah tidak muncul lagi di daftar tagihan terbuka
        $reportAfter = app(FinancialReportService::class)->getDebtReceivableReport(now()->toDateString());
        $this->assertNull(collect($reportAfter['open_po_billings'])->firstWhere('id', $billing->id));
    }

    public function test_update_subcount_billing_recalculates_totals_and_resyncs_journal(): void
    {
        $fx = $this->createSubcountFixture(qty: 50000, hargaJasa: 200);
        $billingService = app(PoBillingService::class);

        $billing = $billingService->createBilling([
            'source_type'       => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id'    => $fx['subcountIn']->id,
            'periode'           => now()->year,
            'tanggal_transaksi' => now()->toDateString(),
            'ppn_rate'          => 11,
            'pph23_rate'        => 2,
        ]);

        $updatedItems = $billing->items->map(fn ($it) => [
            'item_id'             => $it->item_id,
            'subcount_in_item_id' => $it->subcount_in_item_id,
            'spk_id'              => $it->spk_id,
            'finish_good_item_id' => $it->finish_good_item_id,
            'item_name'           => $it->item_name,
            'qty'                 => $it->qty,
            'harga'               => 250,
            'diskon'              => 0,
        ])->all();

        $billing = $billingService->updateBilling($billing, [
            'ppn_rate'   => 0,
            'pph23_rate' => 2,
            'items'      => $updatedItems,
        ]);

        // DPP 12.5jt, PPN 0, PPh23 250rb => Netto 12.25jt
        $this->assertEquals(12500000.00, round((float) $billing->total_barang, 2));
        $this->assertEquals(0.00, round((float) $billing->ppn, 2));
        $this->assertEquals(250000.00, round((float) $billing->pph23, 2));
        $this->assertEquals(12250000.00, round((float) $billing->grand_total, 2));

        $movements = CoaMovement::where('reference_type', 'PO_BILLING')->where('reference_id', $billing->id)->get();
        $this->assertEquals(12500000.00, round((float) $movements->sum('debit'), 2));
        $this->assertEquals(12500000.00, round((float) $movements->sum('kredit'), 2));
    }

    public function test_livewire_filament_wizard_hydrates_subcount_in_and_recalculates_taxes(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('email', 'admin@ttc.com')->firstOrFail());

        $fx = $this->createSubcountFixture(qty: 50000, hargaJasa: 200);
        $subcountIn = $fx['subcountIn'];

        // 1. Test CreateSubcountOut renders harga_jasa field
        $outTest = Livewire::test(CreateSubcountOut::class);
        $this->assertStringContainsString('Est. Ongkos Jasa / Satuan', $outTest->html());

        // 2. Test ListSubcountIns renders Buat Tagihan Vendor action before billed
        $inListTest = Livewire::test(ListSubcountIns::class);
        $this->assertStringContainsString('Belum Ditagih', $inListTest->html());

        // 3. Test CreatePoBilling Wizard switching source_type to SUBCOUNT_IN & hydrating items + live PPN/PPh23
        $billCreate = Livewire::test(CreatePoBilling::class)
            ->set('data.source_type', PoBilling::SOURCE_SUBCOUNT_IN)
            ->set('data.subcount_in_id', $subcountIn->id);

        $this->assertEquals($fx['supplier']->nama_supplier, $billCreate->get('data.supplier_name_display'));
        $this->assertEquals(10000000.00, round((float) MoneyHelper::clean($billCreate->get('data.total_barang')), 2));
        $this->assertEquals(200000.00, round((float) MoneyHelper::clean($billCreate->get('data.pph23')), 2));
        $this->assertEquals(9800000.00, round((float) MoneyHelper::clean($billCreate->get('data.grand_total')), 2));

        // Ubah Tarif PPN ke 11% -> live recalculate jadi 10.900.000,00
        $billCreate->set('data.ppn_rate', '11');
        $this->assertEquals(1100000.00, round((float) MoneyHelper::clean($billCreate->get('data.ppn')), 2));
        $this->assertEquals(10900000.00, round((float) MoneyHelper::clean($billCreate->get('data.grand_total')), 2));

        // Submit langsung melalui aksi Create pada Livewire Wizard
        $billCreate->set('data.invoice_vendor', 'INV-VND-LW-001')
            ->call('create')
            ->assertHasNoFormErrors();

        $billing = PoBilling::where('subcount_in_id', $subcountIn->id)->first();
        $this->assertNotNull($billing, 'Tagihan Subcount seharusnya berhasil tersimpan melalui form Livewire CreatePoBilling');
        $this->assertEquals(10900000.00, round((float) $billing->grand_total, 2));
        $this->assertEquals(200000.00, round((float) $billing->pph23, 2));

        $editTest = Livewire::test(EditPoBilling::class, ['record' => $billing->getRouteKey()]);
        $this->assertEquals(PoBilling::SOURCE_SUBCOUNT_IN, $editTest->get('data.source_type'));
        $this->assertEquals('11', $editTest->get('data.ppn_rate'));
        $this->assertEquals('2', $editTest->get('data.pph23_rate'));

        $listTest = Livewire::test(ListPoBillings::class);
        $this->assertStringContainsString($billing->kode_tagihan, $listTest->html());
        $this->assertStringContainsString('Subcount', $listTest->html());
        $this->assertStringContainsString('Lihat &amp; Riwayat Bayar', $listTest->html());

        $viewTest = Livewire::test(ViewPoBilling::class, ['record' => $billing->getRouteKey()]);
        $this->assertStringContainsString($billing->kode_tagihan, $viewTest->html());
        $this->assertStringContainsString('Ringkasan Keuangan &amp; Sisa Hutang', $viewTest->html());
        $this->assertStringContainsString('PaymentsRelationManager', $viewTest->html());

        $rmTest = Livewire::test(PaymentsRelationManager::class, [
            'ownerRecord' => $billing,
            'pageClass'   => ViewPoBilling::class,
        ]);
        $this->assertStringContainsString('Riwayat Pembayaran Tagihan (Payment Order)', $rmTest->html());

        // Test query param prefill (tombol 'Buat Tagihan Vendor' dari tabel Subcount In)
        $fx2 = $this->createSubcountFixture(qty: 10000, hargaJasa: 150);
        $prefillTest = Livewire::withQueryParams([
            'source_type'    => PoBilling::SOURCE_SUBCOUNT_IN,
            'subcount_in_id' => $fx2['subcountIn']->id,
        ])->test(CreatePoBilling::class);
        $this->assertEquals(PoBilling::SOURCE_SUBCOUNT_IN, $prefillTest->get('data.source_type'));
        $this->assertEquals($fx2['subcountIn']->id, $prefillTest->get('data.subcount_in_id'));
        $this->assertEquals(1500000.00, round((float) MoneyHelper::clean($prefillTest->get('data.total_barang')), 2));
        $this->assertEquals(30000.00, round((float) MoneyHelper::clean($prefillTest->get('data.pph23')), 2));
        $this->assertEquals(1470000.00, round((float) MoneyHelper::clean($prefillTest->get('data.grand_total')), 2));

        // Test backward compatibility: existing PO_LPB billing (if present) still renders & syncs cleanly
        $existingPoBill = PoBilling::where('source_type', PoBilling::SOURCE_PO_LPB)->first();
        if ($existingPoBill) {
            $poEdit = Livewire::test(EditPoBilling::class, ['record' => $existingPoBill->getRouteKey()]);
            $this->assertEquals(PoBilling::SOURCE_PO_LPB, $poEdit->get('data.source_type'));
        }
    }

    public function test_create_subcount_in_livewire_does_not_spawn_extra_blank_repeater_row(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::where('email', 'admin@ttc.com')->firstOrFail());

        $supplier = MasterSupplier::firstOrFail();
        $fg = FinishGoodItem::firstOrFail();
        $spk = MasterSpk::first();
        $satuan = MasterSatuan::first();

        $subcountOut = app(SubcontractService::class)->createSubcountOut([
            'tanggal_subcount'     => now()->toDateString(),
            'supplier_id'          => $supplier->id,
            'jenis_proses'         => 'FULL_MAKLON',
            'admin_produksi'       => 'Admin Test',
            'surat_jalan_subcount' => 'AUTO',
            'items'                => [
                [
                    'sumber_item' => 'spk',
                    'spk_id'      => $spk?->id,
                    'item_id'     => null,
                    'qty'         => 50000,
                    'harga_jasa'  => 200,
                    'satuan_id'   => $satuan?->id,
                    'nama_produk' => $fg->nama_barang,
                ],
            ],
        ]);

        $sjVendor = 'SJ-LW-' . strtoupper(uniqid());

        $lw = Livewire::test(CreateSubcountIn::class);
        $this->assertCount(0, (array) $lw->get('data.items'));

        $lw->set('data.subcount_out_id', $subcountOut->id);
        $items = (array) $lw->get('data.items');
        $this->assertCount(1, $items, 'Memilih Subcount Out harus menghasilkan tepat 1 baris item UUID-keyed');

        $firstKey = array_key_first($items);
        $this->assertIsString($firstKey);

        // Pastikan finish_good_item_id terisi bila SPK belum punya itemable_id
        if (empty($items[$firstKey]['finish_good_item_id'])) {
            $lw->set("data.items.{$firstKey}.finish_good_item_id", $fg->id);
        }

        $lw->set('data.surat_jalan_pengiriman', $sjVendor)
            ->call('create')
            ->assertHasNoFormErrors();

        $created = SubcountIn::where('surat_jalan_pengiriman', $sjVendor)->with('items')->first();
        $this->assertNotNull($created);
        $this->assertCount(1, $created->items);
        $this->assertEquals(50000.0, round((float) $created->items->first()->qty_diterima, 2));
    }
}
