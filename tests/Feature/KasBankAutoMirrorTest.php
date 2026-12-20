<?php

namespace Tests\Feature;

use App\Models\CoaMovement;
use App\Models\MasterCOA;
use App\Models\TransKas;
use App\Models\TransKasBank;
use App\Models\User;
use App\Services\Finance\FinancialReportService;
use App\Services\Finance\TreasuryService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class KasBankAutoMirrorTest extends TestCase
{
    use DatabaseTransactions;

    protected MasterCOA $kasKecil;
    protected MasterCOA $bankBca;
    protected MasterCOA $bankBri;
    protected MasterCOA $salesCoa;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user);

        $this->kasKecil = MasterCOA::where('kode_akun', '101.001')->firstOrFail();
        $this->bankBca = MasterCOA::where('kode_akun', '101.101')->firstOrFail();
        $this->bankBri = MasterCOA::where('kode_akun', '101.102')->firstOrFail();
        $this->salesCoa = MasterCOA::where('kode_akun', 'like', '401.%')->firstOrFail();
    }

    public function test_kas_masuk_from_bank_creates_bank_keluar_mirror_without_double_posting(): void
    {
        $treasury = app(TreasuryService::class);

        $kas = $treasury->recordKas([
            'tipe_transaksi'    => 'KAS_MASUK',
            'gudang'            => 'TTC',
            'tanggal_transaksi' => now()->toDateString(),
            'account_kas_id'    => $this->kasKecil->id,
            'account_bank_id'   => $this->bankBca->id,
            'nominal'           => 1000000,
            'keterangan'        => 'Modal Petty Cash TTC',
        ]);

        // 1. Mirror BANK_KELUAR otomatis muncul di trans_kas_banks
        $mirror = TransKasBank::where('mirror_source_type', 'TRANS_KAS')
            ->where('mirror_source_id', $kas->id)
            ->first();

        $this->assertNotNull($mirror, 'Mirror BANK_KELUAR harus otomatis dibuat di trans_kas_banks.');
        $this->assertTrue($mirror->isMirror());
        $this->assertSame('BANK_KELUAR', $mirror->tipe_transaksi);
        $this->assertEquals($this->bankBca->id, $mirror->account_bank_id);
        $this->assertEquals($this->kasKecil->id, $mirror->account_lawan_id);
        $this->assertEquals(1000000.0, (float) $mirror->nominal);
        $this->assertSame($kas->kode_transaksi, $mirror->mirror_source_code);

        // 2. ZERO double-posting: hanya 2 baris jurnal di coa_movements (milik TRANS_KAS saja)
        $kasMovements = CoaMovement::where('reference_type', 'TRANS_KAS')->where('reference_id', $kas->id)->get();
        $mirrorMovements = CoaMovement::where('reference_type', 'TRANS_BANK')->where('reference_id', $mirror->id)->get();

        $this->assertCount(2, $kasMovements);
        $this->assertCount(0, $mirrorMovements, 'Baris mirror tidak boleh memposting jurnal ganda!');
        $this->assertEquals(1000000.0, (float) $kasMovements->where('coa_id', $this->kasKecil->id)->sum('debit'));
        $this->assertEquals(1000000.0, (float) $kasMovements->where('coa_id', $this->bankBca->id)->sum('kredit'));

        // 3. Mirror read-only guard: edit / hapus langsung pada mirror harus ditolak
        $editBlocked = false;
        try {
            $treasury->updateBank($mirror, ['nominal' => 500000]);
        } catch (ValidationException) {
            $editBlocked = true;
        }
        $this->assertTrue($editBlocked, 'Update langsung pada baris mirror harus ditolak.');

        $deleteBlocked = false;
        try {
            $treasury->deleteBank($mirror);
        } catch (ValidationException) {
            $deleteBlocked = true;
        }
        $this->assertTrue($deleteBlocked, 'Hapus langsung pada baris mirror harus ditolak.');

        // 4. Update sumber Kas Masuk -> mirror ikut terupdate & kode mirror tidak berubah
        $originalMirrorCode = $mirror->kode_transaksi;
        $treasury->updateKas($kas, ['nominal' => 1500000, 'keterangan' => 'Topup Petty Cash Revisi']);
        $mirror->refresh();
        $this->assertEquals(1500000.0, (float) $mirror->nominal);
        $this->assertSame($originalMirrorCode, $mirror->kode_transaksi);
        $this->assertStringContainsString('Topup Petty Cash Revisi', (string) $mirror->keterangan);
        $this->assertEquals(1500000.0, (float) CoaMovement::where('reference_type', 'TRANS_KAS')->where('reference_id', $kas->id)->where('coa_id', $this->bankBca->id)->sum('kredit'));

        // 5. Jika COA lawan diubah ke non-bank (Penjualan), mirror lama otomatis terhapus
        $treasury->updateKas($kas, ['account_bank_id' => $this->salesCoa->id]);
        $this->assertNull(TransKasBank::find($mirror->id));

        // Kembalikan ke Bank BCA lalu hapus sumber -> mirror & jurnal bersih
        $treasury->updateKas($kas, ['account_bank_id' => $this->bankBca->id]);
        $recreatedMirror = TransKasBank::where('mirror_source_type', 'TRANS_KAS')->where('mirror_source_id', $kas->id)->first();
        $this->assertNotNull($recreatedMirror);

        $treasury->deleteKas($kas);
        $this->assertNull(TransKasBank::find($recreatedMirror->id));
        $this->assertEquals(0, CoaMovement::where('reference_type', 'TRANS_KAS')->where('reference_id', $kas->id)->count());
    }

    public function test_bank_keluar_to_kas_kecil_creates_kas_masuk_mirror_without_double_posting(): void
    {
        $treasury = app(TreasuryService::class);

        $bank = $treasury->recordBank([
            'tipe_transaksi'    => 'BANK_KELUAR',
            'gudang'            => 'TTC',
            'tanggal_transaksi' => now()->toDateString(),
            'account_bank_id'   => $this->bankBca->id,
            'account_lawan_id'  => $this->kasKecil->id,
            'nominal'           => 750000,
            'keterangan'        => 'Tarik tunai pengisian kas kecil',
        ]);

        $kasMirror = TransKas::where('mirror_source_type', 'TRANS_BANK')
            ->where('mirror_source_id', $bank->id)
            ->first();

        $this->assertNotNull($kasMirror, 'Mirror KAS_MASUK harus otomatis muncul di trans_kas.');
        $this->assertTrue($kasMirror->isMirror());
        $this->assertSame('KAS_MASUK', $kasMirror->tipe_transaksi);
        $this->assertEquals($this->kasKecil->id, $kasMirror->account_kas_id);
        $this->assertEquals($this->bankBca->id, $kasMirror->account_bank_id);
        $this->assertEquals(750000.0, (float) $kasMirror->nominal);

        // Hanya 2 baris jurnal milik TRANS_BANK, 0 baris milik mirror TRANS_KAS
        $this->assertEquals(2, CoaMovement::where('reference_type', 'TRANS_BANK')->where('reference_id', $bank->id)->count());
        $this->assertEquals(0, CoaMovement::where('reference_type', 'TRANS_KAS')->where('reference_id', $kasMirror->id)->count());

        // Delete sumber Bank -> mirror Kas ikut terhapus
        $treasury->deleteBank($bank);
        $this->assertNull(TransKas::find($kasMirror->id));
    }

    public function test_inter_bank_transfer_creates_opposite_bank_mirror_without_double_posting(): void
    {
        $treasury = app(TreasuryService::class);

        // Transfer Antar Bank: BCA PT -> BRI PT
        $bankOut = $treasury->recordBank([
            'tipe_transaksi'    => 'BANK_KELUAR',
            'gudang'            => 'TTC',
            'tanggal_transaksi' => now()->toDateString(),
            'account_bank_id'   => $this->bankBca->id,
            'account_lawan_id'  => $this->bankBri->id,
            'nominal'           => 5000000,
            'keterangan'        => 'Pindah buku BCA ke BRI',
        ]);

        $bankInMirror = TransKasBank::where('mirror_source_type', 'TRANS_BANK')
            ->where('mirror_source_id', $bankOut->id)
            ->first();

        $this->assertNotNull($bankInMirror, 'Transfer antar bank harus otomatis membuat mirror BANK_MASUK.');
        $this->assertSame('BANK_MASUK', $bankInMirror->tipe_transaksi);
        $this->assertEquals($this->bankBri->id, $bankInMirror->account_bank_id);
        $this->assertEquals($this->bankBca->id, $bankInMirror->account_lawan_id);
        $this->assertEquals(5000000.0, (float) $bankInMirror->nominal);

        // Hanya 2 baris jurnal milik sumber (Debit BRI 5jt, Kredit BCA 5jt), 0 baris milik mirror
        $srcMovements = CoaMovement::where('reference_type', 'TRANS_BANK')->where('reference_id', $bankOut->id)->get();
        $this->assertCount(2, $srcMovements);
        $this->assertEquals(5000000.0, (float) $srcMovements->where('coa_id', $this->bankBri->id)->sum('debit'));
        $this->assertEquals(5000000.0, (float) $srcMovements->where('coa_id', $this->bankBca->id)->sum('kredit'));
        $this->assertEquals(0, CoaMovement::where('reference_type', 'TRANS_BANK')->where('reference_id', $bankInMirror->id)->count());

        // Delete sumber -> mirror ikut bersih
        $treasury->deleteBank($bankOut);
        $this->assertNull(TransKasBank::find($bankInMirror->id));
    }

    public function test_backdated_movements_automatically_recalculate_running_balances_chronologically(): void
    {
        $treasury = app(TreasuryService::class);

        $coa = $this->bankBca->replicate();
        $coa->kode_akun = '101.998';
        $coa->nama_akun = 'TEST BACKDATE BANK';
        $coa->saldo_debit = 1000000;
        $coa->saldo_kredit = 0;
        $coa->save();

        // 1. Transaksi tgl 15 Des: +500.000 -> 1.500.000
        $mv15 = $treasury->postMovement([
            'coa_id'         => $coa->id,
            'tanggal'        => '2026-12-15',
            'reference_type' => 'MANUAL',
            'reference_id'   => 1,
            'reference_no'   => 'TEST-15',
            'movement_type'  => 'DEBIT',
            'nominal'        => 500000,
        ]);
        $this->assertEquals(1000000.0, (float) $mv15->balance_before);
        $this->assertEquals(1500000.0, (float) $mv15->balance_after);

        // 2. Transaksi BACKDATE tgl 08 Des: -200.000 -> harus urut 08 Des (1jt -> 800rb), 15 Des (800rb -> 1,3jt)
        $mv08 = $treasury->postMovement([
            'coa_id'         => $coa->id,
            'tanggal'        => '2026-12-08',
            'reference_type' => 'MANUAL',
            'reference_id'   => 2,
            'reference_no'   => 'TEST-08',
            'movement_type'  => 'KREDIT',
            'nominal'        => 200000,
        ]);

        // 3. Transaksi BACKDATE kedua tgl 09 Des: -50.000 -> urut 08 Des (800rb), 09 Des (750rb), 15 Des (1,25jt)
        $mv09 = $treasury->postMovement([
            'coa_id'         => $coa->id,
            'tanggal'        => '2026-12-09',
            'reference_type' => 'MANUAL',
            'reference_id'   => 3,
            'reference_no'   => 'TEST-09',
            'movement_type'  => 'KREDIT',
            'nominal'        => 50000,
        ]);

        // 4. Transaksi tgl sama dgn terakhir (15 Des): +100.000 -> 1,25jt -> 1,35jt
        $mv15b = $treasury->postMovement([
            'coa_id'         => $coa->id,
            'tanggal'        => '2026-12-15',
            'reference_type' => 'MANUAL',
            'reference_id'   => 4,
            'reference_no'   => 'TEST-15B',
            'movement_type'  => 'DEBIT',
            'nominal'        => 100000,
        ]);

        $mv08->refresh();
        $mv09->refresh();
        $mv15->refresh();
        $mv15b->refresh();

        $this->assertEquals(1000000.0, (float) $mv08->balance_before);
        $this->assertEquals(800000.0, (float) $mv08->balance_after);

        $this->assertEquals(800000.0, (float) $mv09->balance_before);
        $this->assertEquals(750000.0, (float) $mv09->balance_after);

        $this->assertEquals(750000.0, (float) $mv15->balance_before);
        $this->assertEquals(1250000.0, (float) $mv15->balance_after);

        $this->assertEquals(1250000.0, (float) $mv15b->balance_before);
        $this->assertEquals(1350000.0, (float) $mv15b->balance_after);

        $this->assertEquals(1350000.0, $treasury->getCurrentBalance($coa->id));
        $this->assertEquals(1350000.0, (float) $coa->fresh()->saldo_berjalan);
    }

    public function test_general_ledger_labels_inter_cash_bank_transfers_accurately_and_shows_cash_bank_note_in_pdf(): void
    {
        $treasury = app(TreasuryService::class);
        $reportService = app(FinancialReportService::class);
        $expenseCoa = MasterCOA::where('kode_akun', 'like', '60%')->firstOrFail();

        // 1. Pindah buku BRI -> BCA dicatat sebagai BANK_KELUAR dari BRI
        $bankTransfer = $treasury->recordBank([
            'tipe_transaksi'    => 'BANK_KELUAR',
            'gudang'            => 'TTC',
            'tanggal_transaksi' => '2026-12-19',
            'account_bank_id'   => $this->bankBri->id,
            'account_lawan_id'  => $this->bankBca->id,
            'nominal'           => 2500000,
            'keterangan'        => 'Buka rekening BCA',
        ]);

        // 2. Top-up Kas Kecil dari BCA dicatat sebagai KAS_MASUK
        $kasTopup = $treasury->recordKas([
            'tipe_transaksi'    => 'KAS_MASUK',
            'gudang'            => 'TTC',
            'tanggal_transaksi' => '2026-12-19',
            'account_kas_id'    => $this->kasKecil->id,
            'account_bank_id'   => $this->bankBca->id,
            'nominal'           => 1000000,
            'keterangan'        => 'Modal Petty Cash',
        ]);

        // 3. Pengeluaran biasa BCA -> Beban (bukan akun Kas/Bank)
        $bankExpense = $treasury->recordBank([
            'tipe_transaksi'    => 'BANK_KELUAR',
            'gudang'            => 'TTC',
            'tanggal_transaksi' => '2026-12-19',
            'account_bank_id'   => $this->bankBca->id,
            'account_lawan_id'  => $expenseCoa->id,
            'nominal'           => 50000,
            'keterangan'        => 'Biaya Admin BCA',
        ]);

        $bankMovs = CoaMovement::with('coa')
            ->where('reference_type', 'TRANS_BANK')
            ->whereIn('reference_id', [$bankTransfer->id, $bankExpense->id])
            ->get();
        $kasMovs = CoaMovement::with('coa')
            ->where('reference_type', 'TRANS_KAS')
            ->where('reference_id', $kasTopup->id)
            ->get();

        $allMovs = $bankMovs->concat($kasMovs);
        $cbTypes = $reportService->loadCashBankTypes($allMovs);

        // Sisi BRI (KREDIT) pada BANK_KELUAR BRI->BCA tetap "Bank Keluar" (merah)
        $briOut = $bankMovs->first(fn ($m) => $m->reference_id === $bankTransfer->id && $m->coa_id === $this->bankBri->id);
        $briOutMeta = $reportService->resolveMovementRefMeta($briOut, $cbTypes['bank'], $cbTypes['kas']);
        $this->assertSame('Bank Keluar', $briOutMeta['label']);
        $this->assertSame('TRANS_BANK_KELUAR', $briOutMeta['key']);
        $this->assertSame('badge-keluar', $briOutMeta['pdf_class']);

        // Sisi BCA (DEBIT) pada BANK_KELUAR BRI->BCA harus "Transfer Masuk" (hijau), bukan "Bank Keluar" merah!
        $bcaIn = $bankMovs->first(fn ($m) => $m->reference_id === $bankTransfer->id && $m->coa_id === $this->bankBca->id);
        $bcaInMeta = $reportService->resolveMovementRefMeta($bcaIn, $cbTypes['bank'], $cbTypes['kas']);
        $this->assertSame('Transfer Masuk', $bcaInMeta['label']);
        $this->assertSame('TRANS_TRANSFER_MASUK', $bcaInMeta['key']);
        $this->assertSame('badge-masuk', $bcaInMeta['pdf_class']);

        // Sisi Kas Kecil (DEBIT) pada KAS_MASUK tetap "Kas Masuk" (hijau)
        $kasIn = $kasMovs->first(fn ($m) => $m->coa_id === $this->kasKecil->id);
        $kasInMeta = $reportService->resolveMovementRefMeta($kasIn, $cbTypes['bank'], $cbTypes['kas']);
        $this->assertSame('Kas Masuk', $kasInMeta['label']);
        $this->assertSame('TRANS_KAS_MASUK', $kasInMeta['key']);

        // Sisi BCA (KREDIT) pada KAS_MASUK dari BCA harus "Transfer Keluar" (merah), bukan "Kas Masuk" hijau!
        $bcaOutToKas = $kasMovs->first(fn ($m) => $m->coa_id === $this->bankBca->id);
        $bcaOutMeta = $reportService->resolveMovementRefMeta($bcaOutToKas, $cbTypes['bank'], $cbTypes['kas']);
        $this->assertSame('Transfer Keluar', $bcaOutMeta['label']);
        $this->assertSame('TRANS_TRANSFER_KELUAR', $bcaOutMeta['key']);
        $this->assertSame('badge-keluar', $bcaOutMeta['pdf_class']);

        // Sisi Beban (DEBIT) pada BANK_KELUAR ke akun non-Kas/Bank harus tetap "Bank Keluar"
        $expLeg = $bankMovs->first(fn ($m) => $m->reference_id === $bankExpense->id && $m->coa_id === $expenseCoa->id);
        $expMeta = $reportService->resolveMovementRefMeta($expLeg, $cbTypes['bank'], $cbTypes['kas']);
        $this->assertSame('Bank Keluar', $expMeta['label']);
        $this->assertSame('TRANS_BANK_KELUAR', $expMeta['key']);

        // Render PDF untuk akun BCA (Kas/Bank): catatan standar akuntansi & label Transfer Masuk/Keluar muncul
        $bcaReport = $reportService->getGeneralLedgerReport('2026-12-19', '2026-12-19', (string) $this->bankBca->id);
        $bcaHtml = view('pdf.general-ledger', ['logoBase64' => null, 'data' => $bcaReport])->render();
        $this->assertStringContainsString('Standar Buku Besar (Akun Aset Kas/Bank):', $bcaHtml);
        $this->assertStringContainsString('Transfer Masuk', $bcaHtml);
        $this->assertStringContainsString('Transfer Keluar', $bcaHtml);

        // Render PDF untuk akun Beban (non-Kas/Bank): catatan Kas/Bank tidak muncul
        $expReport = $reportService->getGeneralLedgerReport('2026-12-19', '2026-12-19', (string) $expenseCoa->id);
        $expHtml = view('pdf.general-ledger', ['logoBase64' => null, 'data' => $expReport])->render();
        $this->assertStringNotContainsString('Standar Buku Besar (Akun Aset Kas/Bank):', $expHtml);
    }
}
