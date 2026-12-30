<?php

namespace Tests\Feature;

use App\Models\ApprovalForm;
use App\Models\ApprovalFormItem;
use App\Models\CategoryItem;
use App\Models\Customer;
use App\Models\FinishGoodItem;
use App\Models\FinishGoodStock;
use App\Models\ImrPrinting;
use App\Models\ImrPrintingItem;
use App\Models\Karyawan;
use App\Models\MasterDepartemen;
use App\Models\MasterItem;
use App\Models\MasterSatuan;
use App\Models\MasterSpk;
use App\Models\MasterSupplier;
use App\Models\MaterialStock;
use App\Models\OrderConfirmation;
use App\Models\OrderConfirmationItem;
use App\Models\PenerimaanBarang;
use App\Models\PoBilling;
use App\Models\PracetakPlateArchive;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Models\TypeItem;
use App\Models\User;
use App\Services\Inventory\FinishGoodStockService;
use App\Support\TaxType;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ApiSecurityAndIntegrityTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (! Role::where('name', 'warehouse')->exists()) {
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

    protected function makeMasterDependencies(): array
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
        $cat = CategoryItem::first() ?? CategoryItem::create([
            'kode_item_category' => 'CAT-' . $suffix,
            'nama_category'      => 'Kertas',
        ]);
        $type = TypeItem::first() ?? TypeItem::create([
            'kode_type_item'   => 'TYP-' . $suffix,
            'nama_type_item'   => 'Etiket',
            'category_item_id' => $cat->id,
        ]);
        $itemA = MasterItem::create([
            'kode_master_item' => 'MAT-A-' . $suffix,
            'nama_master_item' => 'Kertas Ivory ' . $suffix,
            'satuan_id'        => $satuan->id,
            'category_item_id' => $cat->id,
            'type_item_id'     => $type->id,
        ]);
        $itemB = MasterItem::create([
            'kode_master_item' => 'MAT-B-' . $suffix,
            'nama_master_item' => 'Tinta Cyan ' . $suffix,
            'satuan_id'        => $satuan->id,
            'category_item_id' => $cat->id,
            'type_item_id'     => $type->id,
        ]);
        $supplier = MasterSupplier::create([
            'kode_supplier'   => 'SUP-' . $suffix,
            'nama_supplier'   => 'PT Supplier Test ' . $suffix,
            'kategori_vendor' => MasterSupplier::KATEGORI_MATERIAL,
        ]);
        $customer = Customer::create([
            'kode_customer'  => 'CST-' . substr($suffix, -5),
            'nama_customer'  => 'PT Customer Test ' . $suffix,
            'alamat_lengkap' => 'Jl. Industri No. 1',
            'kode_group'     => 'GRP',
            'nama_group'     => 'Group Test',
            'nama_pic'       => 'Budi',
        ]);
        $fg = FinishGoodItem::create([
            'customer_id'          => $customer->id,
            'type_item_id'         => $type->id,
            'satuan_id'            => $satuan->id,
            'kode_material_produk' => 'FG-' . $suffix,
            'nama_barang'          => 'Kotak Rokok ' . $suffix,
        ]);

        return compact('dept', 'satuan', 'cat', 'type', 'itemA', 'itemB', 'supplier', 'customer', 'fg');
    }

    public function test_issue_1_authorization_blocks_unauthorized_roles_across_endpoints(): void
    {
        $warehouse = $this->makeUserWithRole('warehouse');
        $purchasing = $this->makeUserWithRole('purchasing');
        $karyawan = $this->makeUserWithRole('karyawan');
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeMasterDependencies();

        $pr = PurchaseRequest::create([
            'nomor_pr'      => 'PR-AUTH-' . uniqid(),
            'departemen_id' => $deps['dept']->id,
            'tanggal_pr'    => now()->toDateString(),
            'status'        => 'deotorisasi',
        ]);

        $fgStock = FinishGoodStock::updateOrCreate(
            ['finish_good_item_id' => $deps['fg']->id, 'tax_type' => TaxType::PPN],
            ['on_hand' => 100, 'reserved' => 0, 'blocked' => 10]
        );

        // Warehouse MUST NOT access system users/roles, PR authorize, marketing, or delete master data
        $this->actingAs($warehouse, 'sanctum');
        $this->deleteJson("/api/v1/system/users/{$purchasing->id}")->assertForbidden();
        $this->postJson('/api/v1/system/roles', ['name' => 'hacker_role'])->assertForbidden();
        $this->postJson("/api/v1/purchasing/purchase-requests/{$pr->id}/authorize")->assertForbidden();
        $this->postJson('/api/v1/marketing/approval-forms', [])->assertForbidden();
        $this->postJson('/api/v1/costing/flexo-hpp/calculate', ['target_order' => 1000, 'panjang_etiket_jadi' => 10, 'lebar_etiket_jadi' => 10])->assertForbidden();

        // Purchasing MUST NOT adjust finish good stock or issue materials
        $this->actingAs($purchasing, 'sanctum');
        $this->postJson("/api/v1/warehouse/finish-good-stocks/{$fgStock->id}/adjust", [
            'new_on_hand' => 999,
            'new_blocked' => 0,
            'remarks'     => 'Hack',
        ])->assertForbidden();

        // Karyawan-only MUST NOT access ERP dashboard summary
        $this->actingAs($karyawan, 'sanctum');
        $this->getJson('/api/v1/dashboard/summary')->assertForbidden();

        // Warehouse CAN view finish good stocks & adjust them
        $this->actingAs($warehouse, 'sanctum');
        $this->getJson('/api/v1/warehouse/finish-good-stocks')->assertOk();

        // Super Admin CAN access roles & users
        $this->actingAs($superAdmin, 'sanctum');
        $this->getJson('/api/v1/system/roles')->assertOk();
        $this->getJson('/api/v1/system/users')->assertOk();

        $role = Role::create(['name' => 'temp_role_' . uniqid(), 'guard_name' => 'web']);
        $this->deleteJson("/api/v1/system/roles/{$role->id}")->assertOk();
    }

    public function test_issue_2_token_expiration_login_throttle_and_inactive_user_blocking(): void
    {
        $this->assertNotNull(config('sanctum.expiration'));
        $this->assertGreaterThan(0, (int) config('sanctum.expiration'));

        $activeUser = $this->makeUserWithRole('warehouse', 'Aktif');
        $resignedUser = $this->makeUserWithRole('warehouse', 'Nonaktif');

        // 1. Resigned user cannot login
        $this->postJson('/api/v1/auth/login', [
            'email'    => $resignedUser->email,
            'password' => 'secret123',
        ])->assertForbidden();

        // 2. Active user logs in -> token has expires_at
        $loginRes = $this->postJson('/api/v1/auth/login', [
            'email'    => $activeUser->email,
            'password' => 'secret123',
        ])->assertOk();

        $token = $loginRes->json('token');
        $this->assertNotEmpty($token);
        $this->assertNotEmpty($loginRes->json('expires_at'));

        // Token works while active
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        // 3. When user becomes Nonaktif / Resign, existing token is rejected & deleted
        $activeUser->karyawan->update(['status_pegawai' => 'Nonaktif']);
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertForbidden();
        $this->assertSame(0, PersonalAccessToken::where('tokenable_id', $activeUser->id)->count());

        // 4. Logout with all_devices revokes all tokens
        $activeUser->karyawan->update(['status_pegawai' => 'Aktif']);
        $this->app['auth']->forgetGuards();
        $t1 = $activeUser->createToken('dev1', ['*'], now()->addHour())->plainTextToken;
        $t2 = $activeUser->createToken('dev2', ['*'], now()->addHour())->plainTextToken;
        $this->assertSame(2, $activeUser->tokens()->count());

        $this->withToken($t1)->postJson('/api/v1/auth/logout', ['all_devices' => true])->assertOk();
        $this->assertSame(0, $activeUser->tokens()->count());

        // 5. Expired token is rejected by Sanctum
        $this->app['auth']->forgetGuards();
        $expired = $activeUser->createToken('expired', ['*'], now()->subMinute());
        $this->withToken($expired->plainTextToken)->getJson('/api/v1/auth/me')->assertUnauthorized();

        // 6. Login throttle blocks after 5 attempts
        $throttleEmail = 'bruteforce.' . uniqid() . '@ttcgroup.io';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email'    => $throttleEmail,
                'password' => 'wrong-password',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/auth/login', [
            'email'    => $throttleEmail,
            'password' => 'wrong-password',
        ])->assertStatus(429);

        RateLimiter::clear(mb_strtolower($throttleEmail) . '|127.0.0.1');
    }

    public function test_issue_3_po_store_calculates_total_correctly_and_is_transactional(): void
    {
        $purchasing = $this->makeUserWithRole('purchasing');
        $deps = $this->makeMasterDependencies();

        $pr = PurchaseRequest::create([
            'nomor_pr'      => 'PR-PO-' . uniqid(),
            'departemen_id' => $deps['dept']->id,
            'tanggal_pr'    => now()->toDateString(),
            'status'        => 'otorisasi',
        ]);

        $this->actingAs($purchasing, 'sanctum');

        $res = $this->postJson('/api/v1/purchasing/purchase-orders', [
            'purchase_request_id' => $pr->id,
            'supplier_id'         => $deps['supplier']->id,
            'po_date'             => now()->toDateString(),
            'po_type'             => 'reguler',
            'items'               => [
                [
                    'item_id'  => $deps['itemA']->id,
                    'qty_pr'   => 100,
                    'qty_po'   => 100,
                    'price'    => 5000,
                    'discount' => 10,
                ],
            ],
        ])->assertCreated();

        $poId = $res->json('data.id');
        $poItem = PurchaseOrderItem::where('purchase_order_id', $poId)->firstOrFail();

        $this->assertEquals(100.0, (float) $poItem->qty_po);
        $this->assertEquals(100.0, (float) $poItem->qty_konversi);
        $this->assertEquals(450000.0, (float) $poItem->total);

        // If item validation fails, no orphan PO is created
        $countBefore = PurchaseOrder::count();
        $this->postJson('/api/v1/purchasing/purchase-orders', [
            'purchase_request_id' => $pr->id,
            'supplier_id'         => $deps['supplier']->id,
            'po_date'             => now()->toDateString(),
            'po_type'             => 'reguler',
            'items'               => [
                [
                    'item_id' => 99999999,
                    'qty_po'  => 10,
                    'price'   => 1000,
                ],
            ],
        ])->assertStatus(422);

        $this->assertSame($countBefore, PurchaseOrder::count());
    }

    public function test_issue_4_finish_good_adjust_updates_new_blocked_and_logs_movement(): void
    {
        $warehouse = $this->makeUserWithRole('warehouse');
        $deps = $this->makeMasterDependencies();

        $stock = FinishGoodStock::updateOrCreate(
            ['finish_good_item_id' => $deps['fg']->id, 'tax_type' => TaxType::PPN],
            ['on_hand' => 100, 'reserved' => 0, 'blocked' => 5]
        );

        $this->actingAs($warehouse, 'sanctum');
        $res = $this->postJson("/api/v1/warehouse/finish-good-stocks/{$stock->id}/adjust", [
            'new_on_hand' => 120,
            'new_blocked' => 25,
            'remarks'     => 'Stock opname Q4',
        ])->assertOk();

        $stock->refresh();
        $this->assertEquals(120.0, (float) $stock->on_hand);
        $this->assertEquals(25.0, (float) $stock->blocked);
        $this->assertEquals(25.0, (float) $res->json('data.blocked'));

        // Also test changing ONLY new_blocked while on_hand stays the same
        $this->postJson("/api/v1/warehouse/finish-good-stocks/{$stock->id}/adjust", [
            'new_on_hand' => 120,
            'new_blocked' => 12,
            'remarks'     => 'Release QC hold sebagian',
        ])->assertOk();

        $this->assertEquals(12.0, (float) $stock->fresh()->blocked);
    }

    public function test_issue_5_optional_numbering_fields_do_not_throw_500_when_omitted(): void
    {
        $purchasing = $this->makeUserWithRole('purchasing');
        $marketing = $this->makeUserWithRole('marketing');
        $deps = $this->makeMasterDependencies();

        // PR without nomor_pr
        $this->actingAs($purchasing, 'sanctum');
        $prRes = $this->postJson('/api/v1/purchasing/purchase-requests', [
            'departemen_id' => $deps['dept']->id,
            'tanggal_pr'    => now()->toDateString(),
            'items'         => [
                ['item_id' => $deps['itemA']->id, 'qty' => 50],
            ],
        ])->assertCreated();
        $this->assertNotEmpty($prRes->json('data.nomor_pr'));

        // Creating a second PR without nomor_pr also generates a unique number
        $prRes2 = $this->postJson('/api/v1/purchasing/purchase-requests', [
            'departemen_id' => $deps['dept']->id,
            'tanggal_pr'    => now()->toDateString(),
            'items'         => [
                ['item_id' => $deps['itemA']->id, 'qty' => 20],
            ],
        ])->assertCreated();
        $this->assertNotSame($prRes->json('data.nomor_pr'), $prRes2->json('data.nomor_pr'));

        // SO without no_sales_order
        $this->actingAs($marketing, 'sanctum');
        $soRes = $this->postJson('/api/v1/marketing/sales-orders', [
            'customer_id' => $deps['customer']->id,
            'itemable_id' => $deps['fg']->id,
            'tanggal_po'  => now()->toDateString(),
            'qty'         => 1000,
            'harga_pcs'   => 250,
        ])->assertCreated();
        $this->assertNotEmpty($soRes->json('data.no_sales_order'));
    }

    public function test_issue_6_penerimaan_barang_destroy_uses_service_and_returns_422_when_billed(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $deps = $this->makeMasterDependencies();

        $pr = PurchaseRequest::create([
            'nomor_pr'      => 'PR-PB-' . uniqid(),
            'departemen_id' => $deps['dept']->id,
            'tanggal_pr'    => now()->toDateString(),
            'status'        => 'otorisasi',
        ]);
        $po = PurchaseOrder::create([
            'no_po'               => 'PO-PB-' . uniqid(),
            'purchase_request_id' => $pr->id,
            'supplier_id'         => $deps['supplier']->id,
            'po_date'             => now()->toDateString(),
            'po_type'             => 'reguler',
            'status'              => 'Open',
        ]);
        $poItem = $po->items()->create([
            'item_id'      => $deps['itemA']->id,
            'qty_pr'       => 100,
            'qty_po'       => 100,
            'qty_received' => 0,
            'qty_konversi' => 100,
            'price'        => 1000,
            'discount'     => 0,
            'total'        => 100000,
        ]);

        $this->actingAs($superAdmin, 'sanctum');
        $pbRes = $this->postJson('/api/v1/warehouse/penerimaan-barangs', [
            'purchase_order_id' => $po->id,
            'tanggal_terima'    => now()->toDateString(),
            'items'             => [
                ['purchase_order_item_id' => $poItem->id, 'qty_terima' => 100],
            ],
        ])->assertCreated();

        $pbId = $pbRes->json('data.id');
        $this->assertSame('Completed', $po->fresh()->status);

        // Attach PoBilling -> destroy must return 422 (not 500) and NOT rollback stock
        $billing = PoBilling::create([
            'kode_tagihan'         => 'TAG-' . uniqid(),
            'source_type'          => PoBilling::SOURCE_PO_LPB,
            'penerimaan_barang_id' => $pbId,
            'purchase_order_id'    => $po->id,
            'supplier_id'          => $deps['supplier']->id,
            'periode'              => (int) now()->year,
            'tanggal_transaksi'    => now()->toDateString(),
            'total_barang'         => 100000,
            'grand_total'          => 100000,
        ]);

        $this->deleteJson("/api/v1/warehouse/penerimaan-barangs/{$pbId}")->assertStatus(422);
        $this->assertDatabaseHas('penerimaan_barangs', ['id' => $pbId]);

        // After billing is removed, destroy rolls back stock & PO status atomically
        $billing->delete();
        $this->deleteJson("/api/v1/warehouse/penerimaan-barangs/{$pbId}")->assertOk();
        $this->assertDatabaseMissing('penerimaan_barangs', ['id' => $pbId]);
        $this->assertSame('Open', $po->fresh()->status);
        $this->assertEquals(0.0, (float) $poItem->fresh()->qty_received);
    }

    public function test_issue_7_order_confirmation_update_creates_updates_and_deletes_items_and_recalculates_totals(): void
    {
        $marketing = $this->makeUserWithRole('marketing');
        $deps = $this->makeMasterDependencies();

        $oc = OrderConfirmation::create([
            'order_id'    => 'OR-OC-' . uniqid(),
            'doc_no'      => 'SC-OC-' . uniqid(),
            'customer_id' => $deps['customer']->id,
            'tanggal'     => now()->toDateString(),
            'status'      => 'draft',
            'diskon'      => 0,
        ]);

        $itemKeep = OrderConfirmationItem::create([
            'order_confirmation_id' => $oc->id,
            'item_name'             => 'Item Lama Keep',
            'qty'                   => 10,
            'harga'                 => 100,
            'total'                 => 1000,
        ]);
        $itemRemove = OrderConfirmationItem::create([
            'order_confirmation_id' => $oc->id,
            'item_name'             => 'Item Lama Hapus',
            'qty'                   => 5,
            'harga'                 => 200,
            'total'                 => 1000,
        ]);

        $this->actingAs($marketing, 'sanctum');
        $res = $this->putJson("/api/v1/marketing/order-confirmations/{$oc->id}", [
            'tanggal' => now()->toDateString(),
            'status'  => 'sent',
            'diskon'  => 500,
            'items'   => [
                [
                    'id'        => $itemKeep->id,
                    'item_name' => 'Item Updated',
                    'qty'       => 20,
                    'harga'     => 150,
                ],
                [
                    'item_name' => 'Item Baru Dari NextJS',
                    'qty'       => 10,
                    'harga'     => 300,
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseMissing('order_confirmation_items', ['id' => $itemRemove->id]);
        $this->assertSame(2, $oc->items()->count());
        $this->assertSame('Item Updated', $itemKeep->fresh()->item_name);

        // 20*150 (3000) + 10*300 (3000) = 6000; grand_total = 6000 - 500 = 5500
        $oc->refresh();
        $this->assertEquals(6000.0, (float) $oc->subtotal);
        $this->assertEquals(5500.0, (float) $oc->grand_total);
        $this->assertEquals(5500.0, (float) $res->json('data.grand_total'));
    }

    public function test_issue_8_approval_form_update_preserves_item_ids_avoids_duplicate_fg_and_blocks_converted(): void
    {
        $marketing = $this->makeUserWithRole('marketing');
        $deps = $this->makeMasterDependencies();

        $af = ApprovalForm::create([
            'order_id'    => 'OR-AF-' . uniqid(),
            'form_no'     => 'AF-' . uniqid(),
            'customer_id' => $deps['customer']->id,
            'tanggal'     => now()->toDateString(),
            'status'      => 'draft',
        ]);

        $afItem = ApprovalFormItem::create([
            'approval_form_id'    => $af->id,
            'finish_good_item_id' => null,
            'item_name'           => $deps['fg']->nama_barang,
            'qty'                 => 100,
        ]);

        $fgCountBefore = FinishGoodItem::count();

        // 1. Update AF without auto_create_fg -> preserves item ID and does NOT create duplicate FG
        $this->actingAs($marketing, 'sanctum');
        $this->putJson("/api/v1/marketing/approval-forms/{$af->id}", [
            'customer_id' => $deps['customer']->id,
            'tanggal'     => now()->toDateString(),
            'items'       => [
                [
                    'id'        => $afItem->id,
                    'item_name' => $deps['fg']->nama_barang,
                    'qty'       => 250,
                ],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('approval_form_items', [
            'id'  => $afItem->id,
            'qty' => 250,
        ]);
        $this->assertSame($fgCountBefore, FinishGoodItem::count());

        // 2. Even with auto_create_fg=true, existing FG with same customer + item_name is linked, not duplicated
        $this->putJson("/api/v1/marketing/approval-forms/{$af->id}", [
            'customer_id'    => $deps['customer']->id,
            'tanggal'        => now()->toDateString(),
            'auto_create_fg' => true,
            'items'          => [
                [
                    'id'        => $afItem->id,
                    'item_name' => $deps['fg']->nama_barang,
                    'qty'       => 300,
                ],
            ],
        ])->assertOk();

        $this->assertSame($fgCountBefore, FinishGoodItem::count());
        $this->assertSame($deps['fg']->id, $afItem->fresh()->finish_good_item_id);

        // 3. Convert to OC -> subsequent updates to AF are blocked with 422 and OC link stays intact
        $ocRes = $this->postJson("/api/v1/marketing/approval-forms/{$af->id}/convert-to-oc")->assertOk();
        $ocId = $ocRes->json('data.id');
        $ocItem = OrderConfirmationItem::where('order_confirmation_id', $ocId)->firstOrFail();
        $this->assertSame($afItem->id, $ocItem->approval_form_item_id);

        $this->putJson("/api/v1/marketing/approval-forms/{$af->id}", [
            'customer_id' => $deps['customer']->id,
            'tanggal'     => now()->toDateString(),
            'items'       => [
                [
                    'id'        => $afItem->id,
                    'item_name' => 'Coba Ubah',
                    'qty'       => 999,
                ],
            ],
        ])->assertStatus(422);

        $this->assertSame($afItem->id, $ocItem->fresh()->approval_form_item_id);
    }

    public function test_issue_9_issue_material_matches_by_id_supports_plate_and_rejects_missing_ids(): void
    {
        $warehouse = $this->makeUserWithRole('warehouse');
        $deps = $this->makeMasterDependencies();

        $so = SalesOrder::create([
            'no_sales_order' => 'SO-IMR-' . uniqid(),
            'customer_id'    => $deps['customer']->id,
            'tanggal_po'     => now()->toDateString(),
            'order_type'     => 'SPK',
            'tax_type'       => TaxType::PPN,
            'itemable_type'  => FinishGoodItem::class,
            'itemable_id'    => $deps['fg']->id,
            'product_name'   => $deps['fg']->nama_barang,
            'qty'            => 1000,
            'harga_pcs'      => 100,
        ]);
        $spk = MasterSpk::create([
            'no_spk'         => 'SPK-IMR-' . uniqid(),
            'sales_order_id' => $so->id,
            'tax_type'       => TaxType::PPN,
        ]);

        MaterialStock::updateOrCreate(
            ['item_id' => $deps['itemA']->id, 'tax_type' => TaxType::PPN],
            ['on_hand' => 100, 'allocation' => 50]
        );
        MaterialStock::updateOrCreate(
            ['item_id' => $deps['itemB']->id, 'tax_type' => TaxType::PPN],
            ['on_hand' => 80, 'allocation' => 30]
        );

        $archive = PracetakPlateArchive::create([
            'kode_arsip'          => 'PLT-' . uniqid(),
            'finish_good_item_id' => $deps['fg']->id,
            'customer_id'         => $deps['customer']->id,
            'nama_plat'           => 'Plate Test',
            'jumlah_warna'        => 2,
            'qty_total'           => 4,
            'qty_dipakai'         => 0,
            'lokasi_rak'          => 'RAK-A1',
            'status_kondisi'      => 'tersimpan',
        ]);

        $imr = ImrPrinting::create([
            'no_imr'              => 'IMR-TST-' . uniqid(),
            'spk_id'              => $spk->id,
            'tax_type'            => TaxType::PPN,
            'departemen_id'       => $deps['dept']->id,
            'tanggal_request'     => now()->toDateString(),
            'status'              => 'Approved',
            'request_plate'       => true,
            'plate_approved'      => true,
            'plate_qty_requested' => 2,
            'plate_archive_id'    => $archive->id,
        ]);

        $imrItemA = ImrPrintingItem::create([
            'imr_id'        => $imr->id,
            'item_id'       => $deps['itemA']->id,
            'total_pesanan' => 1000,
            'qty_request'   => 50,
            'qty_approved'  => 50,
            'qty_issued'    => 0,
            'satuan'        => 'PCS',
        ]);
        $imrItemB = ImrPrintingItem::create([
            'imr_id'        => $imr->id,
            'item_id'       => $deps['itemB']->id,
            'total_pesanan' => 1000,
            'qty_request'   => 30,
            'qty_approved'  => 30,
            'qty_issued'    => 0,
            'satuan'        => 'PCS',
        ]);

        $this->actingAs($warehouse, 'sanctum');

        // Sending without item ID must be rejected with 422 (never hit index 0 blindly)
        $this->postJson("/api/v1/warehouse/issue-materials/{$imr->id}/issue", [
            'items' => [
                ['qty_issue' => 10],
            ],
        ])->assertStatus(422);

        // Sending subset targeting ONLY the second item ($imrItemB) + plate handover
        $this->postJson("/api/v1/warehouse/issue-materials/{$imr->id}/issue", [
            'items' => [
                ['id' => $imrItemB->id, 'qty_issue' => 12],
            ],
            'issue_plate'       => true,
            'plate_received_by' => 'Operator Andi',
        ])->assertOk();

        // Item A was NOT touched; Item B was issued 12; plate was handed over
        $this->assertEquals(0.0, (float) $imrItemA->fresh()->qty_issued);
        $this->assertEquals(12.0, (float) $imrItemB->fresh()->qty_issued);
        $this->assertSame('Operator Andi', $imr->fresh()->plate_received_by);
        $this->assertNotNull($imr->fresh()->plate_issued_at);
        $this->assertSame('Partial Issued', $imr->fresh()->status);

        // Exceeding remaining approved qty returns 422 DomainException
        $this->postJson("/api/v1/warehouse/issue-materials/{$imr->id}/issue", [
            'items' => [
                ['id' => $imrItemB->id, 'qty_issue' => 999],
            ],
        ])->assertStatus(422);

        // Unexpected internal/DB error must NOT be swallowed into 422
        $mockService = $this->mock(\App\Services\Inventory\IssueMaterialService::class);
        $mockService->shouldReceive('issue')
            ->once()
            ->andThrow(new \RuntimeException('Simulated internal SQL failure'));

        $this->postJson("/api/v1/warehouse/issue-materials/{$imr->id}/issue", [
            'items' => [
                ['id' => $imrItemA->id, 'qty_issue' => 1],
            ],
        ])->assertStatus(500);
    }

    public function test_issue_10_dashboard_summary_cache_and_gating(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $karyawan = $this->makeUserWithRole('karyawan');

        // Karyawan-only (bukan role division) tidak boleh akses dashboard
        $this->actingAs($karyawan, 'sanctum');
        $this->getJson('/api/v1/dashboard/summary')->assertForbidden();

        // Super admin boleh akses dan response pakai envelope { data: ... }
        $this->actingAs($superAdmin, 'sanctum');
        $res1 = $this->getJson('/api/v1/dashboard/summary')->assertOk();
        $res1->assertJsonStructure([
            'data' => ['period', 'kpis', 'recent_spks'],
        ]);

        // Cache: request ulang dengan period yang sama harus kembali data yang sama
        $period = now()->format('Y-m');
        $res2 = $this->getJson("/api/v1/dashboard/summary?period={$period}")->assertOk();
        $res3 = $this->getJson("/api/v1/dashboard/summary?period={$period}")->assertOk();
        $this->assertSame($res2->json('data.period'), $res3->json('data.period'));
        $this->assertSame($res2->json('data.kpis'), $res3->json('data.kpis'));
    }

    public function test_issue_11_api_response_envelope_format(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $this->actingAs($superAdmin, 'sanctum');

        $deps = $this->makeMasterDependencies();

        // Paginated envelope: { data: [...], meta: { current_page, last_page, per_page, total } }
        $rolesRes = $this->getJson('/api/v1/system/roles')->assertOk();
        $this->assertIsArray($rolesRes->json('data'));
        $this->assertArrayHasKey('current_page', $rolesRes->json('meta'));
        $this->assertArrayHasKey('last_page', $rolesRes->json('meta'));
        $this->assertArrayHasKey('per_page', $rolesRes->json('meta'));
        $this->assertArrayHasKey('total', $rolesRes->json('meta'));

        // Master data show envelope: { data: ... }
        $customer = Customer::create([
            'kode_customer'  => 'CST-ENV-' . uniqid(),
            'nama_customer'  => 'PT Envelope Test',
            'alamat_lengkap' => 'Jl. Industri No. 1',
            'kode_group'     => 'GRP',
            'nama_group'     => 'Group Test',
            'nama_pic'       => 'Budi',
        ]);
        $custRes = $this->getJson("/api/v1/master/customers/{$customer->id}")->assertOk();
        $this->assertArrayHasKey('data', $custRes->json());
        $this->assertSame('PT Envelope Test', $custRes->json('data.nama_customer'));
    }

    public function test_issue_12_show_update_routes_exposed(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $this->actingAs($superAdmin, 'sanctum');

        $deps = $this->makeMasterDependencies();

        // --- Master data: customer show & update (show baru terbuka) ---
        $customer = Customer::create([
            'kode_customer'  => 'CST-SHOW-' . uniqid(),
            'nama_customer'  => 'PT Show Test',
            'alamat_lengkap' => 'Jl. Industri No. 1',
            'kode_group'     => 'GRP',
            'nama_group'     => 'Group Test',
            'nama_pic'       => 'Budi',
        ]);

        $showRes = $this->getJson("/api/v1/master/customers/{$customer->id}")->assertOk();
        $this->assertSame('PT Show Test', $showRes->json('data.nama_customer'));

        $updateRes = $this->putJson("/api/v1/master/customers/{$customer->id}", [
            'kode_customer'  => 'CST-SHOW-' . uniqid(),
            'nama_customer'  => 'PT Show Test Updated',
            'alamat_lengkap' => 'Jl. Industri No. 2',
            'kode_group'     => 'GRP',
            'nama_group'     => 'Group Test',
            'nama_pic'       => 'Budi',
        ])->assertOk();
        $this->assertSame('PT Show Test Updated', $updateRes->json('data.nama_customer'));

        // --- Purchasing: purchase-request show & update (show + update baru terbuka) ---
        $pr = PurchaseRequest::create([
            'nomor_pr'      => 'PR-SHOW-' . uniqid(),
            'departemen_id' => $deps['dept']->id,
            'tanggal_pr'    => now()->toDateString(),
            'status'        => 'otorisasi',
        ]);

        $this->getJson("/api/v1/purchasing/purchase-requests/{$pr->id}")->assertOk();
        $this->putJson("/api/v1/purchasing/purchase-requests/{$pr->id}", [
            'departemen_id' => $deps['dept']->id,
            'tanggal_pr'    => now()->toDateString(),
            'status'        => 'otorisasi',
            'items'         => [
                ['item_id' => $deps['itemA']->id, 'qty' => 50],
            ],
        ])->assertOk();

        // --- Purchasing: purchase-order show & update (show + update baru terbuka) ---
        $po = PurchaseOrder::create([
            'no_po'               => 'PO-SHOW-' . uniqid(),
            'purchase_request_id' => $pr->id,
            'supplier_id'         => $deps['supplier']->id,
            'po_date'             => now()->toDateString(),
            'po_type'             => 'reguler',
            'status'              => 'Open',
        ]);
        $po->items()->create([
            'item_id'      => $deps['itemA']->id,
            'qty_pr'       => 100,
            'qty_po'       => 100,
            'qty_konversi' => 100,
            'price'        => 5000,
            'discount'     => 0,
            'total'        => 500000,
        ]);

        $this->getJson("/api/v1/purchasing/purchase-orders/{$po->id}")->assertOk();
        $this->putJson("/api/v1/purchasing/purchase-orders/{$po->id}", [
            'supplier_id'         => $deps['supplier']->id,
            'po_date'             => now()->toDateString(),
            'po_type'             => 'reguler',
            'items'               => [
                [
                    'id'           => $po->items->first()->id,
                    'item_id'      => $deps['itemA']->id,
                    'qty_po'       => 100,
                    'price'        => 5000,
                    'discount'     => 0,
                ],
            ],
        ])->assertOk();
    }

    public function test_issue_13_per_page_clamp(): void
    {
        $superAdmin = $this->makeUserWithRole('super_admin');
        $this->actingAs($superAdmin, 'sanctum');

        // per_page=100000 harus di-clamp ke 100
        $res = $this->getJson('/api/v1/system/roles?per_page=100000')->assertOk();
        $this->assertSame(100, $res->json('meta.per_page'));

        // per_page=0 harus di-clamp ke 1
        $res = $this->getJson('/api/v1/system/roles?per_page=0')->assertOk();
        $this->assertSame(1, $res->json('meta.per_page'));

        // per_page=-5 harus di-clamp ke 1
        $res = $this->getJson('/api/v1/system/roles?per_page=-5')->assertOk();
        $this->assertSame(1, $res->json('meta.per_page'));

        // Default per_page = 15
        $res = $this->getJson('/api/v1/system/roles')->assertOk();
        $this->assertSame(15, $res->json('meta.per_page'));
    }

    public function test_issue_14_order_confirmation_update_blocked_when_converted_to_so(): void
    {
        $marketing = $this->makeUserWithRole('marketing');
        $deps = $this->makeMasterDependencies();

        $oc = OrderConfirmation::create([
            'order_id'    => 'OR-BLOCK-' . uniqid(),
            'doc_no'      => 'SC-BLOCK-' . uniqid(),
            'customer_id' => $deps['customer']->id,
            'tanggal'     => now()->toDateString(),
            'status'      => 'draft',
            'diskon'      => 0,
        ]);

        OrderConfirmationItem::create([
            'order_confirmation_id' => $oc->id,
            'item_name'             => 'Item Barang',
            'qty'                   => 10,
            'harga'                 => 100,
            'total'                 => 1000,
            'finish_good_item_id'   => $deps['fg']->id,
        ]);

        // Buat Sales Order yang terkait dengan OC ini -> converted_to_so
        SalesOrder::create([
            'no_sales_order' => 'SO-BLOCK-' . uniqid(),
            'customer_id'    => $deps['customer']->id,
            'tanggal_po'     => now()->toDateString(),
            'order_type'     => 'SPK',
            'tax_type'       => TaxType::PPN,
            'itemable_type'  => FinishGoodItem::class,
            'itemable_id'    => $deps['fg']->id,
            'product_name'   => $deps['fg']->nama_barang,
            'qty'            => 1000,
            'harga_pcs'      => 100,
            'order_confirmation_id' => $oc->id,
        ]);

        $this->assertTrue($oc->fresh()->salesOrders()->exists());

        // Update OC yang sudah dikonversi ke SO harus diblokir dengan 422
        $this->actingAs($marketing, 'sanctum');
        $this->putJson("/api/v1/marketing/order-confirmations/{$oc->id}", [
            'tanggal' => now()->toDateString(),
            'status'  => 'sent',
            'diskon'  => 500,
            'items'   => [
                [
                    'item_name' => 'Item Diubah',
                    'qty'       => 20,
                    'harga'     => 150,
                ],
            ],
        ])->assertStatus(422);

        // Data OC harus tidak berubah
        $this->assertSame('draft', $oc->fresh()->status);
    }
}
