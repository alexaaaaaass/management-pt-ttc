<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\MasterSupplierResource;
use App\Filament\Admin\Resources\MasterSupplierResource\Pages\ListMasterSuppliers;
use App\Filament\Admin\Resources\PoBillingResource\Pages\ViewPoBilling;
use App\Filament\Admin\Resources\PoBillPayResource\Pages\CreatePoBillPay;
use App\Filament\Admin\Resources\TransKasBankResource\Pages\CreateTransKasBank;
use App\Models\CoaMovement;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Models\PoBilling;
use App\Models\TransKasBank;
use App\Models\User;
use App\Services\Finance\FinancialReportService;
use App\Services\Finance\PoBillingService;
use App\Services\Finance\PoBillPayService;
use App\Services\Finance\TreasuryService;
use App\Support\AppCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UniversalSupplierVendorTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        AppCache::forgetMasterSuppliers();
    }

    protected function makeRoleUser(string $roleName, string $name): User
    {
        $role = Role::where('name', $roleName)->where('guard_name', 'web')->firstOrFail();
        $user = User::create([
            'name'     => $name,
            'email'    => strtolower($roleName) . '.vendor.' . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole($role);

        return $user;
    }

    public function test_master_supplier_rbac_and_adaptive_navigation_group(): void
    {
        $finance = $this->makeRoleUser('finance', 'Finance Vendor User');
        $purchasing = $this->makeRoleUser('purchasing', 'Purchasing Vendor User');
        $ppic = $this->makeRoleUser('ppic', 'PPIC Vendor User');
        $karyawan = $this->makeRoleUser('karyawan', 'ESS Only User');

        // Finance: can access + create, nav group adapts to 'Finance'
        $this->actingAs($finance);
        $this->assertSame('Finance', MasterSupplierResource::getNavigationGroup());
        $this->assertTrue(MasterSupplierResource::canViewAny());
        $this->assertTrue(MasterSupplierResource::canCreate());
        Livewire::test(ListMasterSuppliers::class)
            ->assertOk()
            ->set('activeTab', 'material')->assertOk()
            ->set('activeTab', 'jasa')->assertOk()
            ->set('activeTab', 'subcount')->assertOk()
            ->set('activeTab', 'hybrid')->assertOk()
            ->set('activeTab', 'all')->assertOk()
            ->filterTable('kategori_vendor', MasterSupplier::KATEGORI_JASA)->assertOk()
            ->filterTable('is_active', true)->assertOk()
            ->filterTable('is_pkp', true)->assertOk();

        // Purchasing: can access + create, nav group stays 'Purchase'
        $this->actingAs($purchasing);
        $this->assertSame('Purchase', MasterSupplierResource::getNavigationGroup());
        $this->assertTrue(MasterSupplierResource::canViewAny());
        $this->assertTrue(MasterSupplierResource::canCreate());

        // PPIC: read-only
        $this->actingAs($ppic);
        $this->assertTrue(MasterSupplierResource::canViewAny());
        $this->assertFalse(MasterSupplierResource::canCreate());

        // Karyawan ESS-only: denied
        $this->actingAs($karyawan);
        $this->assertFalse(MasterSupplierResource::canViewAny());
    }

    public function test_category_scoping_and_delete_guard(): void
    {
        $mat = MasterSupplier::create([
            'kode_supplier'   => 'SUP-TST-MAT-' . rand(100, 999),
            'nama_supplier'   => 'ZZ Material Test',
            'kategori_vendor' => MasterSupplier::KATEGORI_MATERIAL,
            'is_active'       => true,
        ]);
        $jasa = MasterSupplier::create([
            'kode_supplier'   => 'VND-TST-JSA-' . rand(100, 999),
            'nama_supplier'   => 'AA Jasa Servis Mesin Test',
            'kategori_vendor' => MasterSupplier::KATEGORI_JASA,
            'is_active'       => true,
        ]);
        $sub = MasterSupplier::create([
            'kode_supplier'   => 'SUP-TST-SUB-' . rand(100, 999),
            'nama_supplier'   => 'AA Subcount Laminasi Test',
            'kategori_vendor' => MasterSupplier::KATEGORI_SUBCOUNT,
            'is_active'       => true,
        ]);
        $inactive = MasterSupplier::create([
            'kode_supplier'   => 'VND-TST-OFF-' . rand(100, 999),
            'nama_supplier'   => 'Vendor Nonaktif Test',
            'kategori_vendor' => MasterSupplier::KATEGORI_JASA,
            'is_active'       => false,
        ]);

        AppCache::forgetMasterSuppliers();

        $finOpts = AppCache::financeVendorOptions();
        $purOpts = AppCache::purchasingSupplierOptions();
        $subOpts = AppCache::subcountVendorOptions();

        // Inactive excluded from active option lists
        $this->assertArrayNotHasKey($inactive->id, $finOpts);
        $this->assertArrayNotHasKey($inactive->id, $purOpts);
        $this->assertArrayNotHasKey($inactive->id, $subOpts);

        // Finance prioritizes JASA ahead of MATERIAL
        $finKeys = array_keys($finOpts);
        $this->assertLessThan(array_search($mat->id, $finKeys, true), array_search($jasa->id, $finKeys, true));

        // Purchasing prioritizes MATERIAL ahead of JASA
        $purKeys = array_keys($purOpts);
        $this->assertLessThan(array_search($jasa->id, $purKeys, true), array_search($mat->id, $purKeys, true));

        // Subcount prioritizes SUBCOUNT ahead of MATERIAL
        $subKeys = array_keys($subOpts);
        $this->assertLessThan(array_search($mat->id, $subKeys, true), array_search($sub->id, $subKeys, true));

        // Delete guard blocks deletion once vendor has a Bank transaction
        $this->assertTrue($jasa->canDelete());
        $bankCoa = MasterCOA::where('kode_akun', 'like', '101.1%')->first() ?? MasterCOA::first();
        $expCoa = MasterCOA::where('kode_akun', 'like', '602.%')->first() ?? MasterCOA::where('id', '!=', $bankCoa->id)->first();

        TransKasBank::create([
            'kode_transaksi'    => 'BNK-TST-' . uniqid(),
            'tipe_transaksi'    => 'BANK_KELUAR',
            'tanggal_transaksi' => now()->toDateString(),
            'account_bank_id'   => $bankCoa->id,
            'account_lawan_id'  => $expCoa->id,
            'supplier_id'       => $jasa->id,
            'nominal'           => 250000,
            'status'            => 'ACTIVE',
        ]);

        $this->assertFalse($jasa->fresh()->canDelete());
        $this->assertStringContainsString('Keuangan', (string) $jasa->fresh()->deletionBlocker());
    }

    public function test_finance_bank_keluar_auto_fills_vendor_bank_and_coa_and_supports_inline_create(): void
    {
        $finance = $this->makeRoleUser('finance', 'Rina Finance AutoFill');
        $this->actingAs($finance);

        $expCoa = MasterCOA::where('status', 'aktif')
            ->where('kode_akun', 'like', '602.%')
            ->first() ?? MasterCOA::where('status', 'aktif')->first();

        $vendor = MasterSupplier::create([
            'kode_supplier'        => 'VND-AF-' . rand(100, 999),
            'nama_supplier'        => 'CV Teknisi Offset Jaya',
            'kategori_vendor'      => MasterSupplier::KATEGORI_JASA,
            'jenis_supplier'       => 'Servis & Maintenance Mesin',
            'nama_bank'            => 'BCA',
            'atas_nama_rekening'   => 'CV Teknisi Offset Jaya',
            'no_rekening'          => '8899001122',
            'default_coa_beban_id' => $expCoa->id,
            'is_active'            => true,
        ]);
        AppCache::forgetMasterSuppliers();

        // 1. Choosing vendor in BANK_KELUAR auto-fills bank, atas_nama, no_rekening, & account_lawan_id
        $component = Livewire::test(CreateTransKasBank::class)
            ->fillForm([
                'tipe_transaksi' => 'BANK_KELUAR',
                'supplier_id'    => $vendor->id,
            ])
            ->assertFormSet([
                'bank'             => 'BCA',
                'atas_nama'        => 'CV Teknisi Offset Jaya',
                'no_rekening'      => '8899001122',
                'account_lawan_id' => $expCoa->id,
            ]);

        // 2. Inline '+' creation creates a new Vendor Jasa cleanly
        $inlineName = 'PT Ekspedisi Kilat ' . rand(1000, 9999);
        $component
            ->callFormComponentAction('supplier_id', 'createOption', data: [
                'nama_supplier'        => $inlineName,
                'kategori_vendor'      => MasterSupplier::KATEGORI_JASA,
                'jenis_supplier'       => 'Ekspedisi & Logistik',
                'nama_bank'            => 'Mandiri',
                'atas_nama_rekening'   => $inlineName,
                'no_rekening'          => '1440099887766',
                'default_coa_beban_id' => $expCoa->id,
            ])
            ->assertHasNoFormComponentActionErrors();

        $created = MasterSupplier::where('nama_supplier', $inlineName)->first();
        $this->assertNotNull($created);
        $this->assertSame(MasterSupplier::KATEGORI_JASA, $created->kategori_vendor);
        $this->assertStringStartsWith('VND-JSA-', $created->kode_supplier);
        $this->assertSame('Mandiri', $created->nama_bank);
    }

    public function test_vendor_jasa_non_po_billing_posts_balanced_journal_with_ppn_and_pph23(): void
    {
        $finance = $this->makeRoleUser('finance', 'Finance AP Jasa');
        $this->actingAs($finance);

        $expCoa = MasterCOA::where('status', 'aktif')
            ->where('kode_akun', 'like', '602.%')
            ->firstOrFail();

        $vendor = MasterSupplier::create([
            'kode_supplier'        => 'VND-AP-' . rand(100, 999),
            'nama_supplier'        => 'PT Servis Mesin Heidelberg Indonesia',
            'kategori_vendor'      => MasterSupplier::KATEGORI_JASA,
            'jenis_supplier'       => 'Servis & Maintenance Mesin',
            'is_pkp'               => true,
            'default_pph23_rate'   => 2.0,
            'termin_hari'          => 30,
            'default_coa_beban_id' => $expCoa->id,
            'is_active'            => true,
        ]);

        $billingService = app(PoBillingService::class);
        $treasury = app(TreasuryService::class);

        // DPP 10.000.000 + PPN 11% (1.100.000) - PPh 23 2% (200.000) = Netto Hutang 10.900.000
        $billing = $billingService->createBilling([
            'source_type'         => PoBilling::SOURCE_VENDOR_JASA,
            'supplier_id'         => $vendor->id,
            'coa_beban_id'        => $expCoa->id,
            'invoice_vendor'      => 'INV-SVC-' . rand(1000, 9999),
            'tanggal_transaksi'   => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
            'ppn_rate'            => 11,
            'pph23_rate'          => 2,
            'items'               => [[
                'item_name' => 'Overhaul & Kalibrasi Mesin Offset 4 Warna',
                'qty'       => 1,
                'harga'     => 10000000,
                'diskon'    => 0,
            ]],
        ]);

        $this->assertTrue($billing->isVendorJasa());
        $this->assertSame('Vendor Barang & Jasa', $billing->source_label);
        $this->assertEquals(10000000.0, (float) $billing->total_barang);
        $this->assertEquals(1100000.0, (float) $billing->ppn);
        $this->assertEquals(200000.0, (float) $billing->pph23);
        $this->assertEquals(10900000.0, (float) $billing->grand_total);

        $movements = CoaMovement::where('reference_type', 'PO_BILLING')
            ->where('reference_id', $billing->id)
            ->get();

        $totalDebit = round((float) $movements->sum('debit'), 2);
        $totalKredit = round((float) $movements->sum('kredit'), 2);
        $this->assertEquals(11100000.0, $totalDebit);
        $this->assertEquals($totalDebit, $totalKredit, 'Jurnal Tagihan Vendor Jasa harus balance 100%.');

        // Debit masuk ke COA Beban Jasa yang dipilih (bukan Persediaan Bahan Baku!)
        $this->assertEquals(10000000.0, round((float) $movements->where('coa_id', $expCoa->id)->sum('debit'), 2));

        $hutangCoa = $treasury->resolveHutangUsahaCoa();
        $pph23Coa = $treasury->resolveHutangPph23Coa();
        $this->assertEquals(10900000.0, round((float) $movements->where('coa_id', $hutangCoa->id)->sum('kredit'), 2));
        $this->assertEquals(200000.0, round((float) $movements->where('coa_id', $pph23Coa->id)->sum('kredit'), 2));

        // Hapus tagihan unpaid -> seluruh mutasi jurnal harus bersih
        $billingService->deleteBilling($billing);
        $this->assertEquals(0, CoaMovement::where('reference_type', 'PO_BILLING')->where('reference_id', $billing->id)->count());
    }

    public function test_vendor_jasa_integrates_across_ap_report_po_bill_pay_gl_remarks_and_vouchers(): void
    {
        $finance = $this->makeRoleUser('finance', 'Finance Integrasi');
        $this->actingAs($finance);

        $expCoa = MasterCOA::where('status', 'aktif')
            ->where('kode_akun', 'like', '602.%')
            ->firstOrFail();
        $bankCoa = MasterCOA::where('status', 'aktif')
            ->where('kode_akun', 'like', '101.1%')
            ->firstOrFail();

        $vendor = MasterSupplier::create([
            'kode_supplier'        => 'VND-INT-' . rand(100, 999),
            'nama_supplier'        => 'CV Kalibrasi Presisi Malang',
            'kategori_vendor'      => MasterSupplier::KATEGORI_JASA,
            'jenis_supplier'       => 'Kalibrasi & Servis',
            'nama_bank'            => 'BCA',
            'atas_nama_rekening'   => 'CV Kalibrasi Presisi Malang',
            'no_rekening'          => '7788990011',
            'default_coa_beban_id' => $expCoa->id,
            'is_active'            => true,
        ]);

        // 1. Tagihan Vendor Jasa muncul dengan source_type VENDOR_JASA & ref_label Jasa di Laporan Hutang Piutang
        $billing = app(PoBillingService::class)->createBilling([
            'source_type'         => PoBilling::SOURCE_VENDOR_JASA,
            'supplier_id'         => $vendor->id,
            'coa_beban_id'        => $expCoa->id,
            'invoice_vendor'      => 'INV-KAL-2026-01',
            'tanggal_transaksi'   => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(14)->toDateString(),
            'items'               => [[
                'item_name' => 'Jasa Kalibrasi Mesin',
                'qty'       => 1,
                'harga'     => 2500000,
                'diskon'    => 0,
            ]],
        ]);

        $report = app(FinancialReportService::class)->getDebtReceivableReport(now()->toDateString());
        $found = collect($report['open_po_billings'])->firstWhere('id', $billing->id);
        $this->assertNotNull($found);
        $this->assertSame(PoBilling::SOURCE_VENDOR_JASA, $found['source_type']);
        $this->assertSame('Jasa: INV-KAL-2026-01', $found['ref_label']);

        // 2. Payment Order (CreatePoBillPay) auto-fill rekening bank vendor, gudang TTC, default COA Debit Hutang Usaha, tanpa error validasi awal
        $hutangCoaId = app(TreasuryService::class)->resolveHutangUsahaCoa()?->id;
        Livewire::withQueryParams(['po_billing_id' => $billing->id])
            ->test(CreatePoBillPay::class)
            ->assertHasNoFormErrors()
            ->assertFormSet(function (array $state) use ($hutangCoaId): bool {
                $firstItem = collect($state['items'] ?? [])->first();

                return ($state['gudang'] ?? null) === 'TTC'
                    && (int) ($firstItem['coa_debit_id'] ?? 0) === (int) $hutangCoaId
                    && ($firstItem['nama_bank'] ?? null) === 'BCA'
                    && ($firstItem['no_rekening'] ?? null) === '7788990011'
                    && ($firstItem['atas_nama'] ?? null) === 'CV Kalibrasi Presisi Malang';
            });

        // 3. Pembayaran Tagihan Vendor Jasa menyertakan nama vendor di GL remarks + Voucher PDF sukses
        $payment = app(PoBillPayService::class)->recordPayment([
            'po_billing_id'      => $billing->id,
            'tanggal_pembayaran' => now()->toDateString(),
            'gudang'             => 'TTC',
            'periode'            => now()->format('Y'),
            'items'              => [[
                'nominal_pembayaran' => 2500000,
                'coa_debit_id'       => app(TreasuryService::class)->resolveHutangUsahaCoa()?->id,
                'coa_kredit_id'      => $bankCoa->id,
                'nama_bank'          => 'BCA',
                'no_rekening'        => '7788990011',
                'atas_nama'          => 'CV Kalibrasi Presisi Malang',
            ]],
        ]);

        $payRemark = CoaMovement::where('reference_type', 'PO_BILL_PAY')
            ->where('reference_id', $payment->id)
            ->value('remarks');
        $this->assertStringContainsString('Tagihan Vendor Jasa', (string) $payRemark);
        $this->assertStringContainsString('CV Kalibrasi Presisi Malang', (string) $payRemark);

        $this->get(route('finance.voucher.po-bill-pay.preview', $payment))->assertOk();

        // 4. Transaksi Bank Keluar dengan supplier_id menyertakan nama vendor di GL remarks + Voucher PDF sukses
        $bankTx = app(TreasuryService::class)->recordBank([
            'tipe_transaksi'    => 'BANK_KELUAR',
            'tanggal_transaksi' => now()->toDateString(),
            'account_bank_id'   => $bankCoa->id,
            'account_lawan_id'  => $expCoa->id,
            'supplier_id'       => $vendor->id,
            'nominal'           => 750000,
            'keterangan'        => 'Biaya kunjungan teknisi',
        ]);

        $bankRemark = CoaMovement::where('reference_type', 'TRANS_BANK')
            ->where('reference_id', $bankTx->id)
            ->where('movement_type', 'KREDIT')
            ->value('remarks');
        $this->assertStringContainsString('[CV Kalibrasi Presisi Malang]', (string) $bankRemark);

        $this->get(route('finance.voucher.bank.preview', $bankTx))->assertOk();
    }

    public function test_all_pdf_letterhead_templates_position_ttc_logo_on_top_left(): void
    {
        $pdfFiles = glob(resource_path('views/pdf/*.blade.php')) ?: [];
        $checked = 0;

        foreach ($pdfFiles as $file) {
            $content = file_get_contents($file);
            if ($content === false || ! str_contains($content, '<img')) {
                continue;
            }

            $bodyPos = stripos($content, '<body');
            $body = $bodyPos !== false ? substr($content, $bodyPos) : $content;
            // Abaikan blok @php ... @endphp agar pengecekan fokus pada urutan HTML kop surat
            $htmlOnly = preg_replace('/@php.*?@endphp/s', '', $body) ?? $body;

            $imgPos = stripos($htmlOnly, '<img');
            $companyPos = stripos($htmlOnly, 'Teknografi');

            $this->assertNotFalse($imgPos, basename($file) . ' harus memuat tag <img> logo.');
            $this->assertNotFalse($companyPos, basename($file) . ' harus memuat nama perusahaan PT Teknografi.');
            $this->assertLessThan(
                $companyPos,
                $imgPos,
                basename($file) . ': logo TTC harus berada di sisi kiri atas (sebelum teks PT Teknografi).'
            );
            $checked++;
        }

        $this->assertGreaterThanOrEqual(27, $checked);
    }

    public function test_po_billing_dp_posts_full_expense_and_credits_advance_or_bank_coa(): void
    {
        $finance = $this->makeRoleUser('finance', 'Finance DP Test');
        $this->actingAs($finance);

        $expCoa = MasterCOA::where('status', 'aktif')
            ->where('kode_akun', 'like', '502.%')
            ->firstOrFail();
        $advanceCoa = MasterCOA::where('kode_akun', '101.601')->firstOrFail();
        $bankCoa = MasterCOA::where('status', 'aktif')
            ->where('kode_akun', 'like', '101.1%')
            ->firstOrFail();

        $vendor = MasterSupplier::create([
            'kode_supplier'        => 'VND-DP-' . rand(100, 999),
            'nama_supplier'        => 'PT Laminasi Presisi Nusantara',
            'kategori_vendor'      => MasterSupplier::KATEGORI_JASA,
            'default_coa_beban_id' => $expCoa->id,
            'is_active'            => true,
        ]);

        $billingService = app(PoBillingService::class);
        $treasury = app(TreasuryService::class);

        // Skenario A: DP 500.000 di-offset ke 101.601 Uang Muka Pembelian
        // DPP 1.200.000 + PPN 11% (132.000) - PPh 23 4% (48.000) - DP 500.000 = Netto 784.000
        $billA = $billingService->createBilling([
            'source_type'         => PoBilling::SOURCE_VENDOR_JASA,
            'supplier_id'         => $vendor->id,
            'coa_beban_id'        => $expCoa->id,
            'coa_dp_id'           => $advanceCoa->id,
            'invoice_vendor'      => 'INV-DP-A-001',
            'tanggal_transaksi'   => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
            'ppn_rate'            => 11,
            'pph23_rate'          => 4,
            'dp'                  => 500000,
            'items'               => [[
                'item_name' => 'Jasa Laminating Kertas Karton',
                'qty'       => 3,
                'harga'     => 400000,
                'diskon'    => 0,
            ]],
        ]);

        $this->assertEquals(784000.0, (float) $billA->grand_total);

        $movA = CoaMovement::where('reference_type', 'PO_BILLING')->where('reference_id', $billA->id)->get();
        $this->assertEquals(1332000.0, round((float) $movA->sum('debit'), 2));
        $this->assertEquals(1332000.0, round((float) $movA->sum('kredit'), 2));
        // Beban tercatat PENUH 1.200.000 (tidak terpotong DP!)
        $this->assertEquals(1200000.0, round((float) $movA->where('coa_id', $expCoa->id)->sum('debit'), 2));
        $this->assertEquals(132000.0, round((float) $movA->where('coa_id', $treasury->resolvePpnMasukanCoa()->id)->sum('debit'), 2));
        $this->assertEquals(784000.0, round((float) $movA->where('coa_id', $treasury->resolveHutangUsahaCoa()->id)->sum('kredit'), 2));
        $this->assertEquals(48000.0, round((float) $movA->where('coa_id', $treasury->resolveHutangPph23Coa()->id)->sum('kredit'), 2));
        $this->assertEquals(500000.0, round((float) $movA->where('coa_id', $advanceCoa->id)->sum('kredit'), 2));
        $this->assertStringContainsString('Offset Uang Muka', (string) $movA->firstWhere('coa_id', $advanceCoa->id)?->remarks);
        // Skenario A (offset 101.601) TIDAK boleh membuat auto-mirror ke Bank/Kas Keluar
        $this->assertEquals(0, TransKasBank::where('mirror_source_type', 'PO_BILLING_DP')->where('mirror_source_id', $billA->id)->count());

        // Skenario B: DP 500.000 potong langsung dari Rekening Bank -> otomatis tampil mirror di Bank Keluar tanpa double-posting GL
        $billB = $billingService->createBilling([
            'source_type'         => PoBilling::SOURCE_VENDOR_JASA,
            'supplier_id'         => $vendor->id,
            'coa_beban_id'        => $expCoa->id,
            'coa_dp_id'           => $bankCoa->id,
            'invoice_vendor'      => 'INV-DP-B-001',
            'tanggal_transaksi'   => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
            'ppn_rate'            => 0,
            'pph23_rate'          => 0,
            'dp'                  => 500000,
            'items'               => [[
                'item_name' => 'Servis Mesin Cepat',
                'qty'       => 1,
                'harga'     => 1000000,
                'diskon'    => 0,
            ]],
        ]);

        $movB = CoaMovement::where('reference_type', 'PO_BILLING')->where('reference_id', $billB->id)->get();
        $this->assertEquals(1000000.0, round((float) $movB->where('coa_id', $expCoa->id)->sum('debit'), 2));
        $this->assertEquals(500000.0, round((float) $movB->where('coa_id', $treasury->resolveHutangUsahaCoa()->id)->sum('kredit'), 2));
        $this->assertEquals(500000.0, round((float) $movB->where('coa_id', $bankCoa->id)->sum('kredit'), 2));
        $this->assertStringContainsString('Pembayaran Uang Muka (DP)', (string) $movB->firstWhere('coa_id', $bankCoa->id)?->remarks);

        $bankMirror = TransKasBank::where('mirror_source_type', 'PO_BILLING_DP')
            ->where('mirror_source_id', $billB->id)
            ->first();
        $this->assertNotNull($bankMirror);
        $this->assertSame('BANK_KELUAR', $bankMirror->tipe_transaksi);
        $this->assertEquals(500000.0, (float) $bankMirror->nominal);
        $this->assertSame($vendor->id, $bankMirror->supplier_id);
        $this->assertSame($billB->kode_tagihan, $bankMirror->mirror_source_code);
        // Zero double-posting: baris mirror TIDAK membuat coa_movements TRANS_BANK
        $this->assertEquals(0, CoaMovement::where('reference_type', 'TRANS_BANK')->where('reference_id', $bankMirror->id)->count());

        // Hapus billB -> mirror ikut terhapus otomatis
        $billingService->deleteBilling($billB);
        $this->assertEquals(0, TransKasBank::where('mirror_source_type', 'PO_BILLING_DP')->where('mirror_source_id', $billB->id)->count());
    }

    public function test_ap_billing_and_payment_proof_attachments_with_rbac_and_view_page(): void
    {
        Storage::fake('public');

        $finance = $this->makeRoleUser('finance', 'Finance AP Proof');
        $karyawan = $this->makeRoleUser('karyawan', 'Karyawan Tanpa Akses');

        $this->actingAs($finance);

        $expCoa = MasterCOA::where('status', 'aktif')->where('kode_akun', 'like', '602.%')->firstOrFail();
        $bankCoa = MasterCOA::where('status', 'aktif')->where('kode_akun', 'like', '101.1%')->firstOrFail();

        $vendor = MasterSupplier::create([
            'kode_supplier'        => 'VND-PRF-' . rand(100, 999),
            'nama_supplier'        => 'CV Servis Cetak Nusantara',
            'kategori_vendor'      => MasterSupplier::KATEGORI_JASA,
            'default_coa_beban_id' => $expCoa->id,
            'is_active'            => true,
        ]);

        $billPdf = 'po-billing-docs/inv-vendor-' . rand(1000, 9999) . '.pdf';
        $dpImg = 'po-billing-dp/dp-transfer-' . rand(1000, 9999) . '.jpg';
        $payImg = 'po-bill-pay-proofs/bayar-supplier-' . rand(1000, 9999) . '.jpg';

        Storage::disk('public')->put($billPdf, "%PDF-1.4\ndummy-vendor-invoice");
        Storage::disk('public')->put($dpImg, "\xFF\xD8\xFF\xE0dummy-dp-jpg");
        Storage::disk('public')->put($payImg, "\xFF\xD8\xFF\xE0dummy-pay-jpg");

        $billing = app(PoBillingService::class)->createBilling([
            'source_type'         => PoBilling::SOURCE_VENDOR_JASA,
            'supplier_id'         => $vendor->id,
            'coa_beban_id'        => $expCoa->id,
            'coa_dp_id'           => $bankCoa->id,
            'invoice_vendor'      => 'INV-VND-PRF-01',
            'tanggal_transaksi'   => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(14)->toDateString(),
            'dp'                  => 300000,
            'bukti_tagihan'       => $billPdf,
            'bukti_dp'            => $dpImg,
            'items'               => [[
                'item_name' => 'Perbaikan Roller Cetak',
                'qty'       => 1,
                'harga'     => 1000000,
                'diskon'    => 0,
            ]],
        ]);

        $payment = app(PoBillPayService::class)->recordPayment([
            'po_billing_id'      => $billing->id,
            'tanggal_pembayaran' => now()->toDateString(),
            'gudang'             => 'TTC',
            'periode'            => now()->format('Y'),
            'bukti_pembayaran'   => $payImg,
            'items'              => [[
                'nominal_pembayaran' => 700000,
                'coa_debit_id'       => app(TreasuryService::class)->resolveHutangUsahaCoa()?->id,
                'coa_kredit_id'      => $bankCoa->id,
            ]],
        ]);

        $this->assertTrue($billing->hasTagihanProof());
        $this->assertTrue($billing->isTagihanProofPdf());
        $this->assertTrue($billing->hasDpProof());
        $this->assertFalse($billing->isDpProofPdf());
        $this->assertTrue($payment->hasProof());
        $this->assertFalse($payment->isProofPdf());

        // 1. Finance dapat akses seluruh route preview & download
        $this->actingAs($finance)->get(route('po-billing.proof.show', ['poBilling' => $billing, 'type' => 'tagihan']))->assertOk();
        $this->actingAs($finance)->get(route('po-billing.proof.show', ['poBilling' => $billing, 'type' => 'dp']))->assertOk();
        $this->actingAs($finance)->get(route('po-billing.proof.download', ['poBilling' => $billing, 'type' => 'tagihan']))->assertOk();
        $this->actingAs($finance)->get(route('po-bill-pay.proof.show', $payment))->assertOk();
        $this->actingAs($finance)->get(route('po-bill-pay.proof.download', $payment))->assertOk();

        // 2. Role karyawan biasa ditolak (403)
        $this->actingAs($karyawan)->get(route('po-billing.proof.show', ['poBilling' => $billing, 'type' => 'tagihan']))->assertForbidden();
        $this->actingAs($karyawan)->get(route('po-bill-pay.proof.show', $payment))->assertForbidden();

        // 3. ViewPoBilling menampilkan label lampiran PDF tagihan & foto DP
        $this->actingAs($finance);
        Livewire::test(ViewPoBilling::class, ['record' => $billing->getRouteKey()])
            ->assertSee('Buka PDF Lampiran')
            ->assertSee('Lihat Foto DP');
    }
}
