<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\MySignaturePage;
use App\Models\ApprovalForm;
use App\Models\Customer;
use App\Models\DocumentApproval;
use App\Models\DocumentApprovalLog;
use App\Models\Invoice;
use App\Models\MasterDepartemen;
use App\Models\MasterSupplier;
use App\Models\NpbRequest;
use App\Models\NpbSettlement;
use App\Models\OrderConfirmation;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequest;
use App\Models\SalesOrder;
use App\Models\SuratJalan;
use App\Models\User;
use App\Services\Finance\InvoiceService;
use App\Services\Signature\DigitalSignatureService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DigitalApprovalSignatureTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<int, string> */
    protected array $createdRelativeFiles = [];

    /** @var array<int, int> */
    protected array $createdUserIds = [];

    // 1x1 valid transparent PNG
    protected const PNG_ONE_B64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    // 1x1 valid dark-blue PNG (different binary payload to prove snapshot immutability)
    protected const PNG_TWO_B64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNgYGBgAAAABQABXvMqOgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function tearDown(): void
    {
        $sigService = app(DigitalSignatureService::class);
        $root = $sigService->storageRoot();

        foreach ($this->createdRelativeFiles as $relative) {
            $full = $sigService->resolveAbsolutePath($relative);
            if ($full && is_file($full)) {
                @unlink($full);
            }
        }

        foreach ($this->createdUserIds as $userId) {
            $dir = $root . DIRECTORY_SEPARATOR . 'users' . DIRECTORY_SEPARATOR . $userId;
            if (is_dir($dir)) {
                File::deleteDirectory($dir);
            }
        }

        parent::tearDown();
    }

    protected function makeUser(string $roleName, string $name, array $permissions = []): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user = User::create([
            'name'     => $name,
            'email'    => strtolower($roleName) . '.sig.' . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole($role);

        foreach ($permissions as $permName) {
            $perm = Permission::firstOrCreate(['name' => $permName, 'guard_name' => 'web']);
            $user->givePermissionTo($perm);
        }

        $this->createdUserIds[] = $user->id;

        return $user;
    }

    protected function trackSnapshot(?DocumentApproval $approval): void
    {
        if ($approval && $approval->approved_signature_path) {
            $this->createdRelativeFiles[] = $approval->approved_signature_path;
        }
    }

    protected function makeCustomer(): Customer
    {
        return Customer::first() ?? Customer::create([
            'kode_customer' => 'CUST-SIG-' . rand(100, 999),
            'nama_customer' => 'PT Customer Signature Test',
        ]);
    }

    public function test_my_signature_page_saves_private_png_and_renders_livewire_ui(): void
    {
        $permPage = Permission::firstOrCreate(['name' => 'page_MySignaturePage', 'guard_name' => 'web']);
        $approver = $this->makeUser('direktur', 'Direktur TTD Test', [$permPage->name, 'approve_order::confirmation']);
        $this->actingAs($approver);

        $dataUrl = 'data:image/png;base64,' . self::PNG_ONE_B64;

        Livewire::test(MySignaturePage::class)
            ->assertSee('Pengaturan Tanda Tangan')
            ->assertSee('Tanda Tangan di Layar')
            ->assertSee('Upload PNG / JPG')
            ->set('signatureTitle', 'Direktur Operasional')
            ->call('saveCanvasSignature', $dataUrl)
            ->assertHasNoErrors();

        $approver->refresh();
        $this->assertTrue($approver->hasSignature());
        $this->assertSame('Direktur Operasional', $approver->signature_title);
        $this->assertStringStartsWith('users/' . $approver->id . '/', (string) $approver->signature_path);
        $this->createdRelativeFiles[] = (string) $approver->signature_path;

        $sigService = app(DigitalSignatureService::class);
        $fullPath = $sigService->resolveAbsolutePath($approver->signature_path);
        $this->assertNotNull($fullPath);
        $this->assertFileExists($fullPath);
        $this->assertStringNotContainsString(public_path('storage'), $fullPath);
        $this->assertStringStartsWith('data:image/png;base64,', (string) $approver->signature_data_uri);

        // Mode switch & delete signature
        Livewire::test(MySignaturePage::class)
            ->call('setInputMode', 'upload')
            ->assertSet('inputMode', 'upload')
            ->call('deleteSignature');

        $approver->refresh();
        $this->assertFalse($approver->hasSignature());
        $this->assertFileDoesNotExist($fullPath);
    }

    public function test_unauthorized_user_cannot_approve_or_revoke_document(): void
    {
        $karyawan = $this->makeUser('karyawan', 'Staf Tanpa Akses');
        $customer = $this->makeCustomer();

        $oc = OrderConfirmation::create([
            'order_id'    => 'OR-SIG-' . uniqid(),
            'doc_no'      => 'SC-SIG-' . uniqid(),
            'customer_id' => $customer->id,
            'tanggal'     => now()->toDateString(),
            'subtotal'    => 1000000,
            'grand_total' => 1000000,
            'status'      => 'draft',
            'created_by'  => $karyawan->id,
        ]);

        $sigService = app(DigitalSignatureService::class);

        $this->expectException(AuthorizationException::class);
        $sigService->approve($oc, $karyawan, 'approve_order::confirmation');
    }

    public function test_order_confirmation_approval_snapshot_is_immutable_and_renders_in_pdf(): void
    {
        $direktur = $this->makeUser('direktur', 'Heri Direktur Test', ['approve_order::confirmation']);
        $sigService = app(DigitalSignatureService::class);

        $sigService->saveFromBase64($direktur, 'data:image/png;base64,' . self::PNG_ONE_B64, 'Direktur Utama');
        $this->createdRelativeFiles[] = (string) $direktur->signature_path;

        $customer = $this->makeCustomer();
        $oc = OrderConfirmation::create([
            'order_id'    => 'OR-SIG-' . uniqid(),
            'doc_no'      => 'SC-SIG-' . uniqid(),
            'customer_id' => $customer->id,
            'tanggal'     => now()->toDateString(),
            'subtotal'    => 5000000,
            'grand_total' => 5000000,
            'status'      => 'sent',
            'created_by'  => $direktur->id,
        ]);

        $approval = $sigService->approve($oc, $direktur, 'approve_order::confirmation', 'ACC harga final');
        $this->trackSnapshot($approval);

        $this->assertTrue($oc->fresh()->isDigitallyApproved());
        $this->assertDatabaseHas('document_approval_logs', [
            'approvable_type' => $oc->getMorphClass(),
            'approvable_id'   => $oc->id,
            'slot'            => 'primary',
            'action'          => DocumentApprovalLog::ACTION_APPROVED,
            'user_id'         => $direktur->id,
        ]);

        $htmlBefore = view('pdf.order-confirmation', [
            'orderConfirmation' => $oc->fresh()->load(['customer', 'items', 'digitalApprovals']),
        ])->render();

        $this->assertStringContainsString(self::PNG_ONE_B64, $htmlBefore);
        $this->assertStringContainsString('( Heri Direktur Test )', $htmlBefore);
        $this->assertStringContainsString('Direktur Utama', $htmlBefore);
        $this->assertStringContainsString('Disetujui ', $htmlBefore);

        // Ganti TTD profil user lalu hapus TTD aktif -> snapshot dokumen historis TIDAK boleh berubah
        $sigService->saveFromBase64($direktur, 'data:image/png;base64,' . self::PNG_TWO_B64, 'Komisaris');
        $this->createdRelativeFiles[] = (string) $direktur->signature_path;
        $sigService->deleteUserSignature($direktur);

        $htmlAfter = view('pdf.order-confirmation', [
            'orderConfirmation' => $oc->fresh()->load(['customer', 'items', 'digitalApprovals']),
        ])->render();

        $this->assertStringContainsString(self::PNG_ONE_B64, $htmlAfter);
        $this->assertStringNotContainsString(self::PNG_TWO_B64, $htmlAfter);
        $this->assertStringContainsString('Direktur Utama', $htmlAfter);
    }

    public function test_reset_on_edit_and_revoke_remove_signature_from_pdf_and_log_audit(): void
    {
        $direktur = $this->makeUser('direktur', 'Juan Approver Test', ['approve_order::confirmation']);
        $sigService = app(DigitalSignatureService::class);
        $sigService->saveFromBase64($direktur, 'data:image/png;base64,' . self::PNG_ONE_B64, 'Direktur');
        $this->createdRelativeFiles[] = (string) $direktur->signature_path;

        $oc = OrderConfirmation::create([
            'order_id'    => 'OR-RST-' . uniqid(),
            'doc_no'      => 'SC-RST-' . uniqid(),
            'customer_id' => $this->makeCustomer()->id,
            'tanggal'     => now()->toDateString(),
            'subtotal'    => 2000000,
            'grand_total' => 2000000,
            'status'      => 'sent',
            'created_by'  => $direktur->id,
        ]);

        $approval = $sigService->approve($oc, $direktur, 'approve_order::confirmation');
        $this->trackSnapshot($approval);

        // Reset on edit (simulating grand_total mutation)
        $resetCount = $sigService->resetOnEdit($oc, $direktur, 'Nominal Grand Total OC diubah.');
        $this->assertSame(1, $resetCount);
        $this->assertFalse($oc->fresh()->isDigitallyApproved());
        $this->assertDatabaseHas('document_approval_logs', [
            'approvable_type' => $oc->getMorphClass(),
            'approvable_id'   => $oc->id,
            'action'          => DocumentApprovalLog::ACTION_RESET_ON_EDIT,
        ]);

        $htmlAfterReset = view('pdf.order-confirmation', [
            'orderConfirmation' => $oc->fresh()->load(['customer', 'items', 'digitalApprovals']),
        ])->render();
        $this->assertStringNotContainsString(self::PNG_ONE_B64, $htmlAfterReset);

        // Re-approve lalu revoke manual
        $approval2 = $sigService->approve($oc, $direktur, 'approve_order::confirmation');
        $this->trackSnapshot($approval2);
        $sigService->revoke($oc, $direktur, 'approve_order::confirmation', 'Revisi customer');

        $this->assertFalse($oc->fresh()->isDigitallyApproved());
        $this->assertDatabaseHas('document_approval_logs', [
            'approvable_type' => $oc->getMorphClass(),
            'approvable_id'   => $oc->id,
            'action'          => DocumentApprovalLog::ACTION_REVOKED,
        ]);
    }

    public function test_all_remaining_six_document_pdf_templates_render_digital_signatures(): void
    {
        $sigService = app(DigitalSignatureService::class);
        $customer = $this->makeCustomer();

        $approverA = $this->makeUser('direktur', 'Approver Satu', [
            'approve_approval::form',
            'approve_invoice',
            'approve_purchase::request',
            'approve_purchase::order',
            'approve_npb::request',
            'approve_npb::settlement',
        ]);
        $approverB = $this->makeUser('ppic', 'Kepala Produksi Test', ['approve_approval::form']);

        $sigService->saveFromBase64($approverA, 'data:image/png;base64,' . self::PNG_ONE_B64, 'Direktur');
        $this->createdRelativeFiles[] = (string) $approverA->signature_path;
        $sigService->saveFromBase64($approverB, 'data:image/png;base64,' . self::PNG_TWO_B64, 'Kepala Produksi');
        $this->createdRelativeFiles[] = (string) $approverB->signature_path;

        // 1. Approval Form (2 slots: marketing + produksi)
        $af = ApprovalForm::create([
            'order_id'    => 'OR-AF-' . uniqid(),
            'form_no'     => 'AF-SIG-' . uniqid(),
            'customer_id' => $customer->id,
            'tanggal'     => now()->toDateString(),
            'status'      => 'approved',
            'created_by'  => $approverA->id,
        ]);
        $this->trackSnapshot($sigService->approve($af, $approverA, 'approve_approval::form', null, 'marketing'));
        $this->trackSnapshot($sigService->approve($af, $approverB, 'approve_approval::form', null, 'produksi'));

        $afHtml = view('pdf.approval-form', [
            'approvalForm' => $af->fresh()->load(['customer', 'items', 'digitalApprovals']),
        ])->render();
        $this->assertStringContainsString(self::PNG_ONE_B64, $afHtml);
        $this->assertStringContainsString(self::PNG_TWO_B64, $afHtml);
        $this->assertStringContainsString('( Approver Satu )', $afHtml);
        $this->assertStringContainsString('( Kepala Produksi Test )', $afHtml);

        // 2. Invoice (melalui InvoiceService::approveInvoice & revokeApproval)
        $so = SalesOrder::create([
            'no_sales_order' => 'SO-SIG-' . uniqid(),
            'customer_id'    => $customer->id,
            'mode'           => 'SPK',
            'product_name'   => 'Etiket Sig Test',
            'qty'            => 1000,
            'harga_pcs'      => 1000,
            'tanggal_order'  => now()->toDateString(),
        ]);
        $sj = SuratJalan::create([
            'kode_surat_jalan'    => 'SJ-SIG-' . uniqid(),
            'sales_order_id'      => $so->id,
            'tanggal_surat_jalan' => now()->toDateString(),
            'qty_pengiriman'      => 1000,
            'alamat_tujuan'       => 'Malang',
            'transportasi'        => 'Mobil Box',
            'no_polisi'           => 'N 9999 XX',
            'driver'              => 'Driver',
            'pengirim'            => 'Gudang TTC',
        ]);

        $this->actingAs($approverA);
        $invoiceService = app(InvoiceService::class);
        $invoice = $invoiceService->createInvoice([
            'surat_jalan_id'      => $sj->id,
            'tanggal_invoice'     => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(14)->toDateString(),
        ]);
        $invoiceService->approveInvoice($invoice, $approverA, 'Disetujui finance & direksi');
        $this->trackSnapshot($invoice->fresh()->getDigitalApproval('primary'));

        $invHtml = view('pdf.invoice', [
            'invoice'    => $invoice->fresh()->load(['items', 'customer', 'salesOrder.customer', 'suratJalan.salesOrder.customer', 'digitalApprovals']),
            'logoBase64' => '',
        ])->render();
        $this->assertStringContainsString(self::PNG_ONE_B64, $invHtml);
        $this->assertStringContainsString('( Approver Satu )', $invHtml);

        $invoiceService->revokeApproval($invoice->fresh(), $approverA, 'Batal sementara');
        $this->assertFalse($invoice->fresh()->isDigitallyApproved());

        // 3. Purchase Request
        $dept = MasterDepartemen::first() ?? MasterDepartemen::create([
            'kode_departemen' => 'DEPT-SIG-' . rand(10, 99),
            'nama_departemen' => 'Produksi',
        ]);
        $pr = PurchaseRequest::create([
            'nomor_pr'      => 'PR-SIG-' . uniqid(),
            'departemen_id' => $dept->id,
            'tanggal_pr'    => now()->toDateString(),
            'tax_type'      => 'PPN',
            'status'        => 'otorisasi',
        ]);
        $this->trackSnapshot($sigService->approve($pr, $approverA, 'approve_purchase::request'));

        $prHtml = view('pdf.purchase-request', [
            'pr' => $pr->fresh()->load(['departemen', 'items.material', 'digitalApprovals']),
        ])->render();
        $this->assertStringContainsString(self::PNG_ONE_B64, $prHtml);
        $this->assertStringContainsString('( Approver Satu )', $prHtml);

        // 4. Purchase Order
        $supplier = MasterSupplier::first() ?? MasterSupplier::create([
            'kode_supplier' => 'SUP-SIG-' . rand(100, 999),
            'nama_supplier' => 'PT Supplier Sig Test',
        ]);
        $po = PurchaseOrder::create([
            'no_po'               => 'PO-SIG-' . uniqid(),
            'po_type'             => 'reguler',
            'tax_type'            => 'PPN',
            'purchase_request_id' => $pr->id,
            'supplier_id'         => $supplier->id,
            'po_date'             => now()->toDateString(),
            'currency'            => 'IDR',
            'status'              => 'Open',
        ]);
        $this->trackSnapshot($sigService->approve($po, $approverA, 'approve_purchase::order'));

        $poHtml = view('pdf.purchase-order', [
            'po' => $po->fresh()->load(['supplier', 'purchaseRequest.departemen', 'items.material', 'digitalApprovals']),
        ])->render();
        $this->assertStringContainsString(self::PNG_ONE_B64, $poHtml);
        $this->assertStringContainsString('( Approver Satu )', $poHtml);

        // 5. NPB Request
        $npb = NpbRequest::create([
            'nomor_pengajuan'          => 'NPB-SIG-' . uniqid(),
            'tanggal_pengajuan'        => now()->toDateString(),
            'departemen_kode'          => 'FIN',
            'perihal'                  => 'Pengajuan Operasional Test',
            'periode_utama'            => 'Desember 2026',
            'total_kebutuhan_utama'    => 1500000,
            'total_kebutuhan_proyeksi' => 0,
            'total_kebutuhan_gabungan' => 1500000,
            'total_saldo_sebelumnya'   => 0,
            'total_dana_tersedia'      => 0,
            'kekurangan_pendanaan'     => 1500000,
            'status'                   => 'APPROVED',
            'disetujui_oleh'           => $approverA->name,
            'disetujui_at'             => now(),
            'created_by'               => $approverA->id,
        ]);
        $this->trackSnapshot($sigService->approve($npb, $approverA, 'approve_npb::request'));

        $npbHtml = view('pdf.npb-request', [
            'npb'        => $npb->fresh()->load(['fundPositions.coa', 'items.coa', 'digitalApprovals']),
            'logoBase64' => '',
        ])->render();
        $this->assertStringContainsString(self::PNG_ONE_B64, $npbHtml);
        $this->assertStringContainsString('Approver Satu', $npbHtml);

        // 6. NPB Settlement (LPJ)
        $settlement = NpbSettlement::create([
            'nomor_penyelesaian'   => 'LPJ-SIG-' . uniqid(),
            'npb_request_id'       => $npb->id,
            'tanggal_penyelesaian' => now()->toDateString(),
            'periode_realisasi'    => 'UTAMA',
            'label_periode'        => 'Desember 2026',
            'total_anggaran'       => 1500000,
            'total_dana_dicairkan' => 1500000,
            'total_realisasi'      => 1400000,
            'selisih_anggaran'     => 100000,
            'sisa_dana'            => 100000,
            'tindak_lanjut_sisa'   => 'CARRY_OVER',
            'posting_mode'         => 'MANUAL_LINK_ONLY',
            'status'               => 'APPROVED',
            'disetujui_oleh'       => $approverA->name,
            'disetujui_at'         => now(),
            'created_by'           => $approverA->id,
        ]);
        $this->trackSnapshot($sigService->approve($settlement, $approverA, 'approve_npb::settlement'));

        $lpjHtml = view('pdf.npb-settlement', [
            'settlement' => $settlement->fresh()->load(['npbRequest', 'items', 'digitalApprovals']),
            'logoBase64' => '',
        ])->render();
        $this->assertStringContainsString(self::PNG_ONE_B64, $lpjHtml);
        $this->assertStringContainsString('Approver Satu', $lpjHtml);
    }
}
