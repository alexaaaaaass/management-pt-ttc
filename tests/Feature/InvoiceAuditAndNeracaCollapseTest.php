<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\LaporanNeraca;
use App\Filament\Admin\Resources\InvoiceResource\Pages\ViewInvoice;
use App\Filament\Admin\Widgets\PiutangJatuhTempoWidget;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\InvoiceLog;
use App\Models\InvPayment;
use App\Models\Karyawan;
use App\Models\MasterCOA;
use App\Models\MasterDepartemen;
use App\Models\MetodeBayar;
use App\Models\SalesOrder;
use App\Models\SuratJalan;
use App\Models\User;
use App\Services\Finance\InvoicePaymentService;
use App\Services\Finance\InvoiceService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class InvoiceAuditAndNeracaCollapseTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function makeRoleUser(string $roleName, string $displayName): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        $user = User::create([
            'name'     => $displayName,
            'email'    => strtolower($roleName) . '.' . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $user->assignRole($role);

        return $user;
    }

    protected function createFreshSuratJalan(): SuratJalan
    {
        $customer = Customer::first() ?? Customer::create([
            'kode_customer' => 'CUST-TST-' . rand(100, 999),
            'nama_customer' => 'PT Customer Audit Test',
        ]);

        $so = SalesOrder::create([
            'no_sales_order' => 'SO-AUD-' . uniqid(),
            'customer_id'    => $customer->id,
            'mode'           => 'SPK',
            'product_name'   => 'Etiket Audit Box',
            'qty'            => 1000,
            'harga_pcs'      => 1000,
            'tanggal_order'  => now()->toDateString(),
        ]);

        return SuratJalan::create([
            'kode_surat_jalan'    => 'SJ-AUD-' . uniqid(),
            'sales_order_id'      => $so->id,
            'tanggal_surat_jalan' => now()->toDateString(),
            'qty_pengiriman'      => 1000,
            'alamat_tujuan'       => 'Surabaya',
            'transportasi'        => 'Mobil Box',
            'no_polisi'           => 'N 1234 AB',
            'driver'              => 'Driver Test',
            'pengirim'            => 'Gudang TTC',
        ]);
    }

    public function test_neraca_renders_collapsible_aktiva_and_pasiva_default_closed(): void
    {
        $admin = $this->makeRoleUser('super_admin', 'Super Admin Neraca');
        $this->actingAs($admin);

        Livewire::test(LaporanNeraca::class)
            ->assertSee('openAktiva: false, openPasiva: false', false)
            ->assertSee('Aktiva (Aset Perusahaan)')
            ->assertSee('Pasiva (Kewajiban & Ekuitas)')
            ->assertSee('Buka Semua');
    }

    public function test_piutang_widget_uses_no_invoice_label_instead_of_no_faktur(): void
    {
        $admin = $this->makeRoleUser('super_admin', 'Super Admin Widget');
        $this->actingAs($admin);

        Livewire::test(PiutangJatuhTempoWidget::class)
            ->assertSee('No. Invoice')
            ->assertDontSee('No. Faktur');
    }

    public function test_invoice_audit_log_lifecycle_soft_approval_and_role_guard(): void
    {
        $financeUser = $this->makeRoleUser('finance', 'Rina Finance Test');
        $direkturUser = $this->makeRoleUser('direktur', 'Budi Direktur Test');

        $invoiceService = app(InvoiceService::class);
        $paymentService = app(InvoicePaymentService::class);
        $sj = $this->createFreshSuratJalan();

        // 1. Finance menerbitkan Invoice -> created_by & CREATED log tercatat otomatis
        $this->actingAs($financeUser);
        $invoice = $invoiceService->createInvoice([
            'surat_jalan_id'      => $sj->id,
            'tanggal_invoice'     => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(30)->toDateString(),
            'subtotal'            => 1000000,
            'ppn'                 => 0,
            'diskon'              => 0,
            'potongan'            => 0,
            'ongkir'              => 0,
            'uang_muka'           => 0,
        ]);

        $this->assertEquals($financeUser->id, $invoice->created_by);
        $this->assertSame('Rina Finance Test', $invoice->issuer_name);
        $this->assertFalse($invoice->is_approved);
        $this->assertDatabaseHas('invoice_logs', [
            'invoice_id' => $invoice->id,
            'user_id'    => $financeUser->id,
            'action'     => InvoiceLog::ACTION_CREATED,
        ]);

        // 2. Role guard: Finance TIDAK boleh approve Invoice (server-side & UI action hidden)
        $blocked = false;
        try {
            $invoiceService->approveInvoice($invoice, $financeUser, 'Coba approve sendiri');
        } catch (AuthorizationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Role finance harus ditolak saat mencoba approve invoice.');

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertActionHidden('approve_invoice')
            ->assertSee('Rina Finance Test')
            ->assertSee('Invoice diterbitkan')
            ->assertSee('Menunggu Approval');

        // 3. Soft Approval: pembayaran tetap bisa dicatat sebelum approval dan tercatat di audit log
        $metode = MetodeBayar::first() ?? MetodeBayar::create(['metode_pembayaran' => 'Transfer Bank Test']);
        $coa = MasterCOA::where('kode_akun', 'like', '101.%')->first() ?? MasterCOA::first();
        $dept = MasterDepartemen::first() ?? MasterDepartemen::create(['kode' => 'TST-D', 'nama_departemen' => 'Test']);
        $karyawan = Karyawan::first() ?? Karyawan::create([
            'nama'          => 'PIC Kasir Test',
            'nip'           => 'NIP-TST-' . rand(100, 999),
            'departemen_id' => $dept->id,
            'jabatan'       => 'Kasir',
        ]);

        $payment1 = $paymentService->recordPayment([
            'invoice_id'      => $invoice->id,
            'metode_bayar_id' => $metode->id,
            'coa_id'          => $coa->id,
            'karyawan_id'     => $karyawan->id,
            'tanggal_bayar'   => now()->toDateString(),
            'nominal_bayar'   => 400000,
            'keterangan'      => 'Cicilan 1',
        ]);

        $this->assertEquals($financeUser->id, $payment1->created_by);
        $this->assertDatabaseHas('invoice_logs', [
            'invoice_id' => $invoice->id,
            'user_id'    => $financeUser->id,
            'action'     => InvoiceLog::ACTION_PAYMENT_RECORDED,
        ]);

        // 4. Direktur melakukan Approve via ViewInvoice Livewire action
        $this->actingAs($direkturUser);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertActionVisible('approve_invoice')
            ->callAction('approve_invoice', data: [
                'approval_note' => 'Sesuai PO dan Surat Jalan',
            ])
            ->assertHasNoActionErrors();

        $invoice->refresh();
        $this->assertTrue($invoice->is_approved);
        $this->assertEquals($direkturUser->id, $invoice->approved_by);
        $this->assertNotNull($invoice->approved_at);
        $this->assertSame('Sesuai PO dan Surat Jalan', $invoice->approval_note);

        // 5. Pelunasan sisa tagihan -> log PAYMENT_RECORDED & PAID tercatat
        $this->actingAs($financeUser);
        $paymentService->recordPayment([
            'invoice_id'      => $invoice->id,
            'metode_bayar_id' => $metode->id,
            'coa_id'          => $coa->id,
            'karyawan_id'     => $karyawan->id,
            'tanggal_bayar'   => now()->toDateString(),
            'nominal_bayar'   => 600000,
            'keterangan'      => 'Pelunasan',
        ]);

        $invoice->refresh();
        $this->assertSame('Paid', $invoice->status);
        $this->assertDatabaseHas('invoice_logs', [
            'invoice_id' => $invoice->id,
            'action'     => InvoiceLog::ACTION_PAID,
        ]);

        // 6. Halaman ViewInvoice menampilkan seluruh kronologi lengkap
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertSee('Riwayat & Log Aktivitas Invoice')
            ->assertSee('Invoice diterbitkan')
            ->assertSee('Rina Finance Test')
            ->assertSee('Invoice disetujui (Approved)')
            ->assertSee('Budi Direktur Test')
            ->assertSee('Sesuai PO dan Surat Jalan')
            ->assertSee('Pembayaran dicatat')
            ->assertSee('Invoice lunas (PAID)');

        // 7. Direktur dapat membatalkan approval dan pembatalan tercatat di audit log
        $invoiceService->revokeApproval($invoice, $direkturUser, 'Revisi catatan');
        $this->assertFalse($invoice->fresh()->is_approved);
        $this->assertDatabaseHas('invoice_logs', [
            'invoice_id' => $invoice->id,
            'user_id'    => $direkturUser->id,
            'action'     => InvoiceLog::ACTION_APPROVAL_REVOKED,
        ]);
    }

    public function test_legacy_invoice_without_logs_renders_fallback_timeline(): void
    {
        $admin = $this->makeRoleUser('super_admin', 'Legacy Checker');
        $this->actingAs($admin);

        $sj = $this->createFreshSuratJalan();
        $invoice = app(InvoiceService::class)->createInvoice([
            'surat_jalan_id'      => $sj->id,
            'tanggal_invoice'     => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(14)->toDateString(),
            'subtotal'            => 500000,
            'ppn'                 => 0,
        ]);

        // Simulasikan invoice lama (hapus semua invoice_logs)
        InvoiceLog::where('invoice_id', $invoice->id)->delete();

        $timeline = $invoice->fresh()->buildAuditTimeline();
        $this->assertNotEmpty($timeline);
        $this->assertSame(InvoiceLog::ACTION_CREATED, $timeline[0]['action']);
        $this->assertTrue($timeline[0]['is_legacy']);
        $this->assertSame('Legacy Checker', $timeline[0]['actor']);
    }

    public function test_invoice_payment_proof_upload_preview_rbac_and_view_rendering(): void
    {
        Storage::fake('public');

        $financeUser = $this->makeRoleUser('finance', 'Finance Bukti');
        $karyawanUser = $this->makeRoleUser('karyawan', 'Karyawan Biasa');

        $this->actingAs($financeUser);

        $sj = $this->createFreshSuratJalan();
        $invoice = app(InvoiceService::class)->createInvoice([
            'surat_jalan_id'      => $sj->id,
            'tanggal_invoice'     => now()->toDateString(),
            'tanggal_jatuh_tempo' => now()->addDays(14)->toDateString(),
            'subtotal'            => 1000000,
            'ppn'                 => 0,
        ]);

        $metode = MetodeBayar::first() ?? MetodeBayar::create([
            'kode_pembayaran'   => 'MB-PRF-' . rand(100, 999),
            'metode_pembayaran' => 'Transfer Bank',
        ]);
        $coa = MasterCOA::where('status', 'aktif')->where('kode_akun', 'like', '101.%')->firstOrFail();
        $karyawan = Karyawan::first() ?? Karyawan::create([
            'nip'           => 'KRY-PRF-' . rand(100, 999),
            'nama'          => 'Penerima Bukti',
            'departemen_id' => MasterDepartemen::first()?->id,
            'status'        => 'Aktif',
        ]);

        // Simpan file dummy JPG & PDF di disk public fake
        $imgPath = 'invoice-payments/test-transfer-' . rand(1000, 9999) . '.jpg';
        $pdfPath = 'invoice-payments/test-transfer-' . rand(1000, 9999) . '.pdf';
        Storage::disk('public')->put($imgPath, "\xFF\xD8\xFF\xE0dummy-jpeg");
        Storage::disk('public')->put($pdfPath, "%PDF-1.4\ndummy-pdf");

        $paymentService = app(InvoicePaymentService::class);
        $imgPayment = $paymentService->recordPayment([
            'invoice_id'       => $invoice->id,
            'metode_bayar_id'  => $metode->id,
            'coa_id'           => $coa->id,
            'karyawan_id'      => $karyawan->id,
            'tanggal_bayar'    => now()->toDateString(),
            'nominal_bayar'    => 400000,
            'keterangan'       => 'DP 1 dengan bukti foto',
            'bukti_pembayaran' => $imgPath,
        ]);

        $pdfPayment = $paymentService->recordPayment([
            'invoice_id'       => $invoice->id,
            'metode_bayar_id'  => $metode->id,
            'coa_id'           => $coa->id,
            'karyawan_id'      => $karyawan->id,
            'tanggal_bayar'    => now()->toDateString(),
            'nominal_bayar'    => 600000,
            'keterangan'       => 'Pelunasan dengan bukti PDF',
            'bukti_pembayaran' => $pdfPath,
        ]);

        $this->assertTrue($imgPayment->hasProof());
        $this->assertFalse($imgPayment->isProofPdf());
        $this->assertTrue($pdfPayment->hasProof());
        $this->assertTrue($pdfPayment->isProofPdf());

        // 1. Finance dapat mengakses preview & download bukti pembayaran
        $this->actingAs($financeUser)
            ->get(route('inv-payment.proof.show', $imgPayment))
            ->assertOk();
        $this->actingAs($financeUser)
            ->get(route('inv-payment.proof.download', $pdfPayment))
            ->assertOk();

        // 2. Role karyawan biasa (tanpa akses Finance/Invoice) ditolak (403)
        $this->actingAs($karyawanUser)
            ->get(route('inv-payment.proof.show', $imgPayment))
            ->assertForbidden();

        // 3. ViewInvoice menampilkan kolom Bukti, tombol Lihat (foto) & PDF (pdf) serta audit log
        $this->actingAs($financeUser);
        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertSee('Bukti')
            ->assertSee('Lihat')
            ->assertSee('PDF')
            ->assertSee('Bukti pembayaran terlampir');
    }
}
