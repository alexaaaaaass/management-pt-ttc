<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\FinishGoodItem;
use App\Models\ImrFinish;
use App\Models\ImrPrinting;
use App\Models\Karyawan;
use App\Models\MasterDepartemen;
use App\Models\MasterFinishing;
use App\Models\MasterItem;
use App\Models\MasterSatuan;
use App\Models\MasterSpk;
use App\Models\MasterSupplier;
use App\Models\OrderConfirmation;
use App\Models\Packaging;
use App\Models\PracetakPlateArchive;
use App\Models\PracetakProcess;
use App\Models\SalesOrder;
use App\Models\SubcountIn;
use App\Models\SubcountOut;
use App\Models\TypeItem;
use App\Models\User;
use App\Support\TaxType;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductionApiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Role::where('name', 'ppic')->exists()) {
            $this->seed(RoleAndPermissionSeeder::class);
        } else {
            Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    protected function makeUserWithRole(string $roleName, string $statusPegawai = 'Aktif'): User
    {
        $suffix = uniqid();
        $user = User::create([
            'name'     => "User {$roleName} {$suffix}",
            'email'    => "{$roleName}.{$suffix}@ttcgroup.io",
            'password' => Hash::make('secret123'),
        ]);
        $user->syncRoles([$roleName]);

        $dept = MasterDepartemen::first() ?? MasterDepartemen::create([
            'kode'            => 'TST',
            'nama_departemen' => 'Testing',
        ]);

        Karyawan::create([
            'user_id'        => $user->id,
            'departemen_id'  => $dept->id,
            'nama'           => $user->name,
            'nip'            => 'NIP-' . strtoupper(substr($suffix, -6)),
            'jabatan'        => 'Staff',
            'status_pegawai' => $statusPegawai,
            'tipe_gaji'      => 'Bulanan',
            'gaji_pokok'     => 4000000,
        ]);

        return $user->fresh(['roles', 'karyawan']);
    }

    protected function makeProductionDependencies(): array
    {
        $suffix = uniqid();
        $dept = MasterDepartemen::first() ?? MasterDepartemen::create([
            'kode'            => 'PRD',
            'nama_departemen' => 'Produksi',
        ]);
        $satuan = MasterSatuan::first() ?? MasterSatuan::create([
            'kode_satuan' => 'PCS',
            'nama_satuan' => 'PCS',
        ]);
        $cat = \App\Models\CategoryItem::first() ?? \App\Models\CategoryItem::create([
            'kode_item_category' => 'CAT-' . $suffix,
            'nama_category'      => 'Kertas',
        ]);
        $type = TypeItem::first() ?? TypeItem::create([
            'kode_type_item'   => 'TYP-' . $suffix,
            'nama_type_item'   => 'Etiket',
            'category_item_id' => $cat->id,
        ]);
        $fg = FinishGoodItem::create([
            'customer_id'          => (Customer::first() ?? Customer::create([
                'kode_customer'  => 'CST-' . $suffix,
                'nama_customer'  => 'PT Customer Test',
                'alamat_lengkap' => 'Jl. Industri No. 1',
                'kode_group'     => 'GRP',
                'nama_group'     => 'Group Test',
                'nama_pic'       => 'Budi',
            ]))->id,
            'type_item_id'         => $type->id,
            'satuan_id'            => $satuan->id,
            'kode_material_produk' => 'FG-' . $suffix,
            'nama_barang'          => 'Produk Test ' . $suffix,
        ]);
        $so = SalesOrder::create([
            'no_sales_order' => 'SO-PROD-' . $suffix,
            'customer_id'    => $fg->customer_id,
            'tanggal_po'     => now()->toDateString(),
            'order_type'     => 'SPK',
            'tax_type'       => TaxType::PPN,
            'itemable_type'  => FinishGoodItem::class,
            'itemable_id'    => $fg->id,
            'product_name'   => $fg->nama_barang,
            'qty'            => 1000,
            'harga_pcs'      => 100,
        ]);

        // Mesin & operator wajib untuk laporan produksi (Printing / Die Making / Finishing)
        $mesinPrinting = \App\Models\MasterPrinting::first() ?? \App\Models\MasterPrinting::create([
            'nama_mesin' => 'Mesin Printing Test',
            'jenis_mesin' => 'Flexo',
        ]);
        $operatorPrinting = \App\Models\MasterOperator::first() ?? \App\Models\MasterOperator::create([
            'nama_operator' => 'Operator Printing Test',
        ]);
        $mesinDieMaking = \App\Models\MesinDieMaking::first() ?? \App\Models\MesinDieMaking::create([
            'nama_mesin' => 'Mesin Die Making Test',
            'jenis_mesin' => 'Die Cutter',
            'proses'      => 'Die Cutting',
        ]);
        $operatorDieMaking = \App\Models\OperatorDiemaking::first() ?? \App\Models\OperatorDiemaking::create([
            'nama_operator' => 'Operator Die Making Test',
        ]);
        $mesinFinishing = \App\Models\MesinFinis::first() ?? \App\Models\MesinFinis::create([
            'nama_mesin' => 'Mesin Finishing Test',
            'jenis_mesin' => 'Laminasi',
        ]);
        $operatorFinishing = \App\Models\OperatorFinishing::first() ?? \App\Models\OperatorFinishing::create([
            'nama_operator' => 'Operator Finishing Test',
        ]);

        return compact(
            'dept', 'satuan', 'cat', 'type', 'fg', 'so',
            'mesinPrinting', 'operatorPrinting',
            'mesinDieMaking', 'operatorDieMaking',
            'mesinFinishing', 'operatorFinishing',
        );
    }

    public function test_production_spk_crud_and_list(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        // Create SPK
        $res = $this->postJson('/api/v1/production/spk', [
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
            'production_plan' => 'Reguler',
        ])->assertCreated();

        $spkId = $res->json('data.id');
        $this->assertNotEmpty($res->json('data.no_spk'));

        // Show SPK
        $this->getJson("/api/v1/production/spk/{$spkId}")->assertOk();

        // List SPK with pagination
        $list = $this->getJson('/api/v1/production/spk')->assertOk();
        $this->assertArrayHasKey('data', $list->json());
        $this->assertArrayHasKey('meta', $list->json());
        $this->assertSame(15, $list->json('meta.per_page'));

        // Update SPK
        $this->putJson("/api/v1/production/spk/{$spkId}", [
            'status' => 'SELESAI',
        ])->assertOk();

        // Delete SPK (should work since no packagings/finishings yet)
        $this->deleteJson("/api/v1/production/spk/{$spkId}")->assertOk();
    }

    public function test_production_spk_delete_blocked_when_has_packaging(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-BLOCK-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        Packaging::create([
            'spk_id'              => $spk->id,
            'satuan_transfer'     => 'Box',
            'jenis_transfer'      => 'reguler',
            'tgl_transfer'        => now()->toDateString(),
            'jumlah_satuan_penuh' => 10,
            'qty_per_satuan_penuh' => 100,
        ]);

        $this->deleteJson("/api/v1/production/spk/{$spk->id}")->assertStatus(422);
        $this->assertDatabaseHas('master_spk', ['id' => $spk->id]);
    }

    public function test_production_pracetak_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-PRCT-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $res = $this->postJson('/api/v1/production/pracetak', [
            'spk_id'          => $spk->id,
            'nama_plat'       => 'Plate Test',
            'qty'             => 100,
            'status'          => 'design',
            'hasil_baik'      => 95,
            'hasil_rusak'     => 5,
        ])->assertCreated();

        $pracetakId = $res->json('data.id');

        $this->getJson("/api/v1/production/pracetak/{$pracetakId}")->assertOk();

        $this->putJson("/api/v1/production/pracetak/{$pracetakId}", [
            'status'    => 'selesai',
            'hasil_baik' => 100,
        ])->assertOk();

        $this->deleteJson("/api/v1/production/pracetak/{$pracetakId}")->assertOk();
    }

    public function test_production_imr_printing_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-IMR-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $res = $this->postJson('/api/v1/production/imr-printings', [
            'spk_id'             => $spk->id,
            'departemen_id'      => $deps['dept']->id,
            'stasiun'            => 'printing',
            'status'             => 'Approved',
            'request_plate'      => true,
            'plate_qty_requested'=> 2,
        ])->assertCreated();

        dump($res->getContent());

        $imrId = $res->json('data.id');

        $this->getJson("/api/v1/production/imr-printings/{$imrId}")->assertOk();

        $this->putJson("/api/v1/production/imr-printings/{$imrId}", [
            'status' => 'Partial Issued',
        ])->assertOk();

        $this->deleteJson("/api/v1/production/imr-printings/{$imrId}")->assertOk();
    }

    public function test_production_packaging_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-PKG-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $res = $this->postJson('/api/v1/production/packagings', [
            'spk_id'                   => $spk->id,
            'satuan_transfer'          => 'Box',
            'jenis_transfer'           => 'barang_hasil_baik',
            'tgl_transfer'             => now()->toDateString(),
            'jumlah_satuan_penuh'      => 10,
            'qty_per_satuan_penuh'     => 100,
        ])->assertCreated();

        $pkgId = $res->json('data.id');

        $this->getJson("/api/v1/production/packagings/{$pkgId}")->assertOk();

        $this->putJson("/api/v1/production/packagings/{$pkgId}", [
            'jenis_transfer' => 'blokir',
        ])->assertOk();

        $this->deleteJson("/api/v1/production/packagings/{$pkgId}")->assertOk();
    }

    public function test_production_subcount_out_in_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $supplier = MasterSupplier::create([
            'kode_supplier'   => 'SUP-SUB-' . uniqid(),
            'nama_supplier'   => 'PT Subcontractor Test',
            'kategori_vendor' => MasterSupplier::KATEGORI_MATERIAL,
        ]);

        $this->actingAs($superAdmin, 'sanctum');

        // Subcount Out
        $outRes = $this->postJson('/api/v1/production/subcount-outs', [
            'tanggal_subcount'     => now()->toDateString(),
            'supplier_id'          => $supplier->id,
            'tax_type'             => TaxType::PPN,
            'jenis_proses'         => 'PRINTING',
            'admin_produksi'       => 'Admin Test',
            'surat_jalan_subcount' => 'SJ-SUB-' . uniqid(),
        ])->assertCreated();

        $outId = $outRes->json('data.id');

        $this->getJson("/api/v1/production/subcount-outs/{$outId}")->assertOk();

        $this->putJson("/api/v1/production/subcount-outs/{$outId}", [
            'supervisor' => 'Sup Test',
        ])->assertOk();

        // Subcount In
        $inRes = $this->postJson('/api/v1/production/subcount-ins', [
            'subcount_out_id'      => $outId,
            'supplier_id'          => $supplier->id,
            'tax_type'             => TaxType::PPN,
            'tanggal_subcount'     => now()->toDateString(),
            'surat_jalan_pengiriman'=> 'SJ-IN-' . uniqid(),
        ])->assertCreated();

        $inId = $inRes->json('data.id');

        $this->getJson("/api/v1/production/subcount-ins/{$inId}")->assertOk();

        // Delete Subcount In first (has FK to Subcount Out)
        $this->deleteJson("/api/v1/production/subcount-ins/{$inId}")->assertOk();

        // Then delete Subcount Out
        $this->deleteJson("/api/v1/production/subcount-outs/{$outId}")->assertOk();
    }

    public function test_production_die_making_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-DIE-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $res = $this->postJson('/api/v1/production/die-makings', [
            'spk_id'             => $spk->id,
            'mesin_id'           => $deps['mesinDieMaking']->id,
            'operator_id'        => $deps['operatorDieMaking']->id,
            'proses_diemaking'   => 'Die Cutting',
            'tahap_diemaking'    => 'Laporan Akhir',
            'status_laporan'     => 'selesai',
            'satuan_hasil'       => 'lbr',
            'hasil_baik'         => 500,
            'hasil_rusak'        => 10,
        ])->assertCreated();

        $dieId = $res->json('data.id');

        $this->getJson("/api/v1/production/die-makings/{$dieId}")->assertOk();

        $this->putJson("/api/v1/production/die-makings/{$dieId}", [
            'hasil_baik' => 550,
        ])->assertOk();

        $this->deleteJson("/api/v1/production/die-makings/{$dieId}")->assertOk();
    }

    public function test_production_printing_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-PRT-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $res = $this->postJson('/api/v1/production/printings', [
            'spk_id'             => $spk->id,
            'mesin_id'           => $deps['mesinPrinting']->id,
            'operator_id'        => $deps['operatorPrinting']->id,
            'proses_printing'    => 'color-printing',
            'tahap_printing'     => 'proses_cetak',
            'status_laporan'     => 'selesai',
            'satuan_hasil'       => 'm',
            'hasil_baik'         => 1000,
            'hasil_rusak'        => 20,
        ])->assertCreated();

        $printId = $res->json('data.id');

        $this->getJson("/api/v1/production/printings/{$printId}")->assertOk();

        $this->putJson("/api/v1/production/printings/{$printId}", [
            'hasil_baik' => 1100,
        ])->assertOk();

        $this->deleteJson("/api/v1/production/printings/{$printId}")->assertOk();
    }

    public function test_production_imr_finish_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-IMRF-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $res = $this->postJson('/api/v1/production/imr-finishes', [
            'spk_id'            => $spk->id,
            'departemen_id'     => $deps['dept']->id,
            'status'            => 'Approved',
            'tanggal_request'   => now()->toDateString(),
        ])->assertCreated();

        $imrfId = $res->json('data.id');

        $this->getJson("/api/v1/production/imr-finishes/{$imrfId}")->assertOk();

        $this->putJson("/api/v1/production/imr-finishes/{$imrfId}", [
            'status' => 'Closed',
        ])->assertOk();

        $this->deleteJson("/api/v1/production/imr-finishes/{$imrfId}")->assertOk();
    }

    public function test_production_finishing_crud(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeProductionDependencies();

        $this->actingAs($superAdmin, 'sanctum');

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-FIN-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $res = $this->postJson('/api/v1/production/finishing', [
            'spk_id'                => $spk->id,
            'mesin_finishing_id'    => $deps['mesinFinishing']->id,
            'operator_finishing_id' => $deps['operatorFinishing']->id,
            'proses_finishing'      => 'lem',
            'tahap_finishing'       => 'reguler',
            'hasil_baik'            => 900,
            'hasil_rusak'           => 10,
        ])->assertCreated();

        $finId = $res->json('data.id');

        $this->getJson("/api/v1/production/finishing/{$finId}")->assertOk();

        $this->putJson("/api/v1/production/finishing/{$finId}", [
            'proses_finishing' => 'protol',
        ])->assertOk();

        $this->deleteJson("/api/v1/production/finishing/{$finId}")->assertOk();
    }

    public function test_production_unauthorized_role_blocked(): void
    {
        $karyawan = $this->makeUserWithRole('karyawan');
        $deps = $this->makeProductionDependencies();

        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-AUTH-' . uniqid(),
            'sales_order_id' => $deps['so']->id,
            'kode_ik'        => '01',
            'status'         => 'ON PROCESS',
        ]);

        $this->actingAs($karyawan, 'sanctum');

        // Karyawan without ppic role cannot access production endpoints
        $this->getJson('/api/v1/production/spk')->assertForbidden();
        $this->postJson('/api/v1/production/spk', [
            'sales_order_id' => $deps['so']->id,
        ])->assertForbidden();
        $this->getJson("/api/v1/production/spk/{$spk->id}")->assertForbidden();
    }
}
