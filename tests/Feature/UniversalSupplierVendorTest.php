<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\MasterSupplierResource;
use App\Filament\Admin\Resources\MasterSupplierResource\Pages\ListMasterSuppliers;
use App\Filament\Admin\Resources\TransKasBankResource\Pages\CreateTransKasBank;
use App\Models\CoaMovement;
use App\Models\MasterCOA;
use App\Models\MasterSupplier;
use App\Models\PoBilling;
use App\Models\TransKasBank;
use App\Models\User;
use App\Services\Finance\PoBillingService;
use App\Services\Finance\TreasuryService;
use App\Support\AppCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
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
        Livewire::test(ListMasterSuppliers::class)->assertOk();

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
        $this->assertSame('Vendor Jasa', $billing->source_label);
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
}
