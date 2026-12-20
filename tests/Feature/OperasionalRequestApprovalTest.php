<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\OperasionalPayResource;
use App\Filament\Admin\Resources\OperasionalPayResource\Pages\CreateOperasionalPay;
use App\Filament\Admin\Resources\OperasionalPayResource\Pages\ListOperasionalPays;
use App\Filament\Admin\Resources\OperasionalPayResource\Pages\ViewOperasionalPay;
use App\Filament\Admin\Resources\PengajuanOperasionalResource;
use App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages\CreatePengajuanOperasional;
use App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages\ListPengajuanOperasionals;
use App\Filament\Admin\Resources\PengajuanOperasionalResource\Pages\ViewPengajuanOperasional;
use App\Models\CoaMovement;
use App\Models\Karyawan;
use App\Models\MasterCOA;
use App\Models\MasterDepartemen;
use App\Models\OperasionalPay;
use App\Models\User;
use App\Services\Finance\TreasuryService;
use App\Support\AppCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OperasionalRequestApprovalTest extends TestCase
{
    use DatabaseTransactions;

    protected MasterCOA $kasKecil;
    protected MasterCOA $bebanRumahTangga;
    protected MasterDepartemen $deptPrinting;
    protected MasterDepartemen $deptWarehouse;
    protected User $printingUser;
    protected Karyawan $printingKaryawan;
    protected User $warehouseUser;
    protected Karyawan $warehouseKaryawan;
    protected User $financeUser;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $this->kasKecil = MasterCOA::where('kode_akun', '101.001')->firstOrFail();
        $this->bebanRumahTangga = MasterCOA::where('kode_akun', '602.214')->first()
            ?? MasterCOA::where('kode_akun', 'like', '602.%')->firstOrFail();

        $this->deptPrinting = MasterDepartemen::firstOrCreate(
            ['kode' => 'TST-PRNT'],
            ['nama_departemen' => 'Printing Test', 'status' => 1]
        );
        $this->deptWarehouse = MasterDepartemen::firstOrCreate(
            ['kode' => 'TST-WH'],
            ['nama_departemen' => 'Warehouse Test', 'status' => 1]
        );

        $portalPerm = Permission::firstOrCreate(['name' => 'page_PortalKaryawanPage', 'guard_name' => 'web']);
        $printingRole = Role::firstOrCreate(['name' => 'printing', 'guard_name' => 'web']);
        $printingRole->givePermissionTo($portalPerm);
        $warehouseRole = Role::firstOrCreate(['name' => 'warehouse', 'guard_name' => 'web']);
        $warehouseRole->givePermissionTo($portalPerm);
        $financeRole = Role::firstOrCreate(['name' => 'finance', 'guard_name' => 'web']);
        foreach (['view_any_operasional::pay', 'view_operasional::pay', 'create_operasional::pay', 'update_operasional::pay', 'delete_operasional::pay'] as $p) {
            $financeRole->givePermissionTo(Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']));
        }

        $this->printingUser = User::factory()->create(['name' => 'Operator Printing Test']);
        $this->printingUser->assignRole($printingRole);
        $this->printingKaryawan = Karyawan::create([
            'user_id'       => $this->printingUser->id,
            'nama'          => 'Operator Printing Test',
            'nip'           => 'TST-PRNT-' . rand(1000, 9999),
            'departemen_id' => $this->deptPrinting->id,
            'jabatan'       => 'Operator Printing',
            'status_pegawai'=> 'Aktif',
        ]);

        $this->warehouseUser = User::factory()->create(['name' => 'Staff Gudang Test']);
        $this->warehouseUser->assignRole($warehouseRole);
        $this->warehouseKaryawan = Karyawan::create([
            'user_id'       => $this->warehouseUser->id,
            'nama'          => 'Staff Gudang Test',
            'nip'           => 'TST-WH-' . rand(1000, 9999),
            'departemen_id' => $this->deptWarehouse->id,
            'jabatan'       => 'Staff Warehouse',
            'status_pegawai'=> 'Aktif',
        ]);

        $this->financeUser = User::factory()->create(['name' => 'Finance Approver Test']);
        $this->financeUser->assignRole($financeRole);
    }

    public function test_division_multi_item_request_has_zero_journal_until_finance_approves_with_coa(): void
    {
        $treasury = app(TreasuryService::class);

        // 1. Divisi Printing mengajukan pembelian lampu + kabel (tanpa COA)
        $this->actingAs($this->printingUser);
        $badgeBefore = AppCache::badgeOperasionalPending();

        $req = $treasury->submitOperasionalRequest([
            'tanggal_transaksi' => '2026-12-19',
            'departemen_id'     => $this->deptPrinting->id,
            'karyawan_id'       => $this->printingKaryawan->id,
            'jenis'             => 'Rumah Tangga & Perlengkapan Kantor',
            'penerima_nama'     => 'Toko Listrik Jaya',
            'keterangan'        => 'Penggantian lampu ruang cetak yang mati',
            'items'             => [
                [
                    'nama_item'    => 'Lampu LED Philips 18W',
                    'qty'          => 4,
                    'satuan'       => 'pcs',
                    'harga_satuan' => 35000,
                    'catatan'      => 'Area mesin cetak 1',
                ],
                [
                    'nama_item'    => 'Kabel Roll 10 Meter',
                    'qty'          => 1,
                    'satuan'       => 'pcs',
                    'harga_satuan' => 85000,
                ],
            ],
        ]);

        $this->assertSame(OperasionalPay::APPROVAL_PENDING, $req->approval_status);
        $this->assertNull($req->account_kas_id);
        $this->assertNull($req->account_beban_id);
        $this->assertEquals(225000.0, (float) $req->nominal);
        $this->assertCount(2, $req->items);
        $this->assertSame($badgeBefore + 1, AppCache::badgeOperasionalPending());

        // Belum ada jurnal di coa_movements selama PENDING
        $this->assertSame(0, CoaMovement::where('reference_type', 'OPERASIONAL_PAY')->where('reference_id', $req->id)->count());

        // Pemohon bisa edit saat masih PENDING
        $this->assertTrue(PengajuanOperasionalResource::canView($req));
        $this->assertTrue(PengajuanOperasionalResource::canEdit($req));

        // 2. Isolasi RBAC: divisi lain (Warehouse) tidak melihat pengajuan Printing
        $this->actingAs($this->warehouseUser);
        $this->assertFalse(PengajuanOperasionalResource::canView($req));
        $this->assertFalse(PengajuanOperasionalResource::canEdit($req));
        $this->assertFalse(PengajuanOperasionalResource::getEloquentQuery()->whereKey($req->id)->exists());

        // 3. Finance mencoba ACC tanpa memilih COA -> wajib ditolak validasi
        $this->actingAs($this->financeUser);
        try {
            $treasury->approveOperasional($req, [
                'account_kas_id'   => null,
                'account_beban_id' => $this->bebanRumahTangga->id,
                'nominal'          => 225000,
            ]);
            $this->fail('ACC tanpa COA Kas/Bank harus gagal validasi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('account_kas_id', $e->errors());
        }

        // 4. Finance ACC dengan COA Kas Kecil & COA Beban Rumah Tangga (realisasi diskon jadi Rp 215.000)
        $approved = $treasury->approveOperasional($req, [
            'tanggal_transaksi' => '2026-12-19',
            'account_kas_id'    => $this->kasKecil->id,
            'account_beban_id'  => $this->bebanRumahTangga->id,
            'nominal'           => 215000,
            'approval_notes'    => 'Disetujui, dapat diskon toko Rp 10.000',
        ]);

        $this->assertSame(OperasionalPay::APPROVAL_APPROVED, $approved->approval_status);
        $this->assertSame($this->financeUser->id, $approved->approved_by);
        $this->assertNotNull($approved->approved_at);
        $this->assertEquals(215000.0, (float) $approved->nominal);

        // Jurnal Double-Entry otomatis tercatat 2 baris seimbang di coa_movements
        $movs = CoaMovement::where('reference_type', 'OPERASIONAL_PAY')
            ->where('reference_id', $approved->id)
            ->get();
        $this->assertCount(2, $movs);

        $kreditKas = $movs->firstWhere('coa_id', $this->kasKecil->id);
        $debitBeban = $movs->firstWhere('coa_id', $this->bebanRumahTangga->id);
        $this->assertNotNull($kreditKas);
        $this->assertNotNull($debitBeban);
        $this->assertEquals(215000.0, (float) $kreditKas->kredit);
        $this->assertEquals(215000.0, (float) $debitBeban->debit);
        $this->assertStringContainsString('Printing Test', (string) $kreditKas->remarks);
        $this->assertStringContainsString('Toko Listrik Jaya', (string) $kreditKas->remarks);

        // Setelah ACC, pemohon divisi tidak boleh mengedit / menghapus lagi
        $this->actingAs($this->printingUser);
        $this->assertTrue(PengajuanOperasionalResource::canView($approved));
        $this->assertFalse(PengajuanOperasionalResource::canEdit($approved));
        $this->assertFalse(PengajuanOperasionalResource::canDelete($approved));

        // 5. Render Voucher PDF memuat tabel rincian item & nama approver Finance
        $voucherHtml = view('pdf.voucher-finance', [
            'logoBase64'    => null,
            'judul'         => 'BUKTI PENGELUARAN OPERASIONAL',
            'subjudul'      => 'VOUCHER BIAYA OPERASIONAL PABRIK & KANTOR',
            'no_bukti'      => $approved->kode_transaksi,
            'tanggal'       => '19/12/2026',
            'periode'       => $approved->periode,
            'gudang'        => 'TTC',
            'pihak_terkait' => 'Divisi: Printing Test · Toko Listrik Jaya',
            'label_pihak'   => 'Divisi / Penerima',
            'keterangan'    => $approved->keterangan,
            'nominal'       => (float) $approved->nominal,
            'terbilang'     => 'Dua Ratus Lima Belas Ribu Rupiah',
            'lines'         => [
                ['kode_akun' => '602.214', 'nama_akun' => $this->bebanRumahTangga->nama_akun, 'keterangan' => 'Beban', 'debit' => 215000, 'kredit' => 0],
                ['kode_akun' => '101.001', 'nama_akun' => $this->kasKecil->nama_akun, 'keterangan' => 'Kas', 'debit' => 0, 'kredit' => 215000],
            ],
            'items'         => $approved->items->map(fn ($it) => [
                'nama_item'    => $it->nama_item,
                'qty'          => (float) $it->qty,
                'satuan'       => $it->satuan,
                'harga_satuan' => (float) $it->harga_satuan,
                'subtotal'     => (float) $it->subtotal,
                'catatan'      => $it->catatan,
            ])->all(),
            'pic_nama'      => $this->printingKaryawan->nama,
            'approver_nama' => $this->financeUser->name,
        ])->render();

        $this->assertStringContainsString('Lampu LED Philips 18W', $voucherHtml);
        $this->assertStringContainsString('Kabel Roll 10 Meter', $voucherHtml);
        $this->assertStringContainsString('Finance Approver Test', $voucherHtml);
    }

    public function test_finance_rejection_records_reason_and_posts_zero_journal_movements(): void
    {
        $treasury = app(TreasuryService::class);
        $this->actingAs($this->printingUser);

        $req = $treasury->submitOperasionalRequest([
            'tanggal_transaksi' => '2026-12-19',
            'departemen_id'     => $this->deptPrinting->id,
            'karyawan_id'       => $this->printingKaryawan->id,
            'jenis'             => 'ATK & Materai Kantor',
            'keterangan'        => 'Beli kertas HVS 5 rim',
            'items'             => [
                ['nama_item' => 'Kertas HVS A4 80gr', 'qty' => 5, 'satuan' => 'rim', 'harga_satuan' => 55000],
            ],
        ]);

        $this->actingAs($this->financeUser);
        $rejected = $treasury->rejectOperasional($req, 'Stok HVS masih tersedia di lemari HRD');

        $this->assertSame(OperasionalPay::APPROVAL_REJECTED, $rejected->approval_status);
        $this->assertSame('INACTIVE', $rejected->status);
        $this->assertSame('Stok HVS masih tersedia di lemari HRD', $rejected->rejected_reason);
        $this->assertSame($this->financeUser->id, $rejected->rejected_by);
        $this->assertSame(0, CoaMovement::where('reference_type', 'OPERASIONAL_PAY')->where('reference_id', $rejected->id)->count());

        $this->actingAs($this->printingUser);
        $this->assertFalse(PengajuanOperasionalResource::canEdit($rejected));
    }

    public function test_direct_finance_operasional_handles_long_periode_and_decimal_nominal(): void
    {
        $treasury = app(TreasuryService::class);
        $this->actingAs($this->financeUser);

        $op = $treasury->recordOperasional([
            'tanggal_transaksi' => '2026-12-19',
            'periode'           => 'December 2026',
            'gudang'            => 'TTC',
            'jenis'             => 'Rumah Tangga & Perlengkapan Kantor',
            'penerima_nama'     => 'Indomaret Raya',
            'karyawan_id'       => $this->printingKaryawan->id,
            'account_kas_id'    => $this->kasKecil->id,
            'account_beban_id'  => $this->bebanRumahTangga->id,
            'nominal'           => 154325.50,
            'keterangan'        => 'Beli galon dan tisu kantor',
        ]);

        $this->assertSame(OperasionalPay::APPROVAL_APPROVED, $op->approval_status);
        $this->assertSame('December 2026', $op->periode);
        $this->assertEquals(154325.50, (float) $op->fresh()->nominal);
        $this->assertSame(2, CoaMovement::where('reference_type', 'OPERASIONAL_PAY')->where('reference_id', $op->id)->count());
    }

    public function test_filament_pages_render_cleanly_for_division_and_finance_roles(): void
    {
        $this->actingAs($this->printingUser);
        Livewire::test(ListPengajuanOperasionals::class)->assertSuccessful();
        Livewire::test(CreatePengajuanOperasional::class)->assertSuccessful();

        $req = app(TreasuryService::class)->submitOperasionalRequest([
            'tanggal_transaksi' => '2026-12-19',
            'departemen_id'     => $this->deptPrinting->id,
            'karyawan_id'       => $this->printingKaryawan->id,
            'jenis'             => 'Inventaris & Peralatan Kantor',
            'keterangan'        => 'Beli rak dokumen divisi printing',
            'items'             => [
                ['nama_item' => 'Rak Besi 5 Susun', 'qty' => 1, 'satuan' => 'unit', 'harga_satuan' => 450000],
            ],
        ]);

        Livewire::test(ViewPengajuanOperasional::class, ['record' => $req->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('Rak Besi 5 Susun')
            ->assertSee('Tidak ada lampiran');

        $this->actingAs($this->financeUser);
        Livewire::test(ListOperasionalPays::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$req])
            ->assertTableActionVisible('acc_pengajuan', $req)
            ->assertTableActionVisible('tolak_pengajuan', $req);

        Livewire::test(ViewOperasionalPay::class, ['record' => $req->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('Rak Besi 5 Susun')
            ->assertActionVisible('acc_pengajuan')
            ->assertActionVisible('tolak_pengajuan');

        // Simulasikan Finance klik tombol ACC langsung dari Livewire table action
        Livewire::test(ListOperasionalPays::class)
            ->callTableAction('acc_pengajuan', $req, data: [
                'tanggal_transaksi' => '2026-12-19',
                'nominal'           => 450000,
                'account_kas_id'    => $this->kasKecil->id,
                'account_beban_id'  => $this->bebanRumahTangga->id,
                'approval_notes'    => 'ACC via UI Finance',
            ])
            ->assertHasNoTableActionErrors();

        $req->refresh();
        $this->assertSame(OperasionalPay::APPROVAL_APPROVED, $req->approval_status);
        $this->assertSame(2, CoaMovement::where('reference_type', 'OPERASIONAL_PAY')->where('reference_id', $req->id)->count());

        Livewire::test(CreateOperasionalPay::class)->assertSuccessful();
    }
}
