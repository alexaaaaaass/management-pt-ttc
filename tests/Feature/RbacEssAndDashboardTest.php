<?php

namespace Tests\Feature;

use App\Filament\Admin\Pages\AdaptiveDashboard;
use App\Filament\Admin\Pages\HrdApprovalPage;
use App\Filament\Admin\Pages\LaporanLabaRugi;
use App\Filament\Admin\Pages\LaporanNeraca;
use App\Filament\Admin\Pages\PortalKaryawanPage;
use App\Models\Cuti;
use App\Models\Gaji;
use App\Models\Karyawan;
use App\Models\MasterDepartemen;
use App\Models\User;
use App\Services\HR\EmployeeSelfService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class RbacEssAndDashboardTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    protected function makeEmployeeWithUser(string $suffix, array $roles = ['karyawan'], string $statusPegawai = 'Aktif'): array
    {
        $user = User::create([
            'name'     => "Employee {$suffix}",
            'email'    => "emp.{$suffix}." . uniqid() . '@ttcgroup.io',
            'password' => Hash::make('secret123'),
        ]);
        if (! empty($roles)) {
            $user->syncRoles($roles);
        }

        $deptId = MasterDepartemen::value('id')
            ?? MasterDepartemen::create(['kode' => 'TST', 'nama_departemen' => 'Testing'])->id;

        $karyawan = Karyawan::create([
            'user_id'        => $user->id,
            'departemen_id'  => $deptId,
            'nama'           => "Employee {$suffix}",
            'nip'            => 'NIP-' . strtoupper($suffix) . '-' . rand(100, 999),
            'jabatan'        => 'Operator',
            'status_pegawai' => $statusPegawai,
            'tipe_gaji'      => 'Bulanan',
            'gaji_pokok'     => 4500000,
        ]);

        return [$user->fresh(['roles', 'karyawan']), $karyawan->fresh()];
    }

    public function test_zero_role_user_is_denied_and_nonaktif_employee_cannot_access_panel(): void
    {
        [$zeroRoleUser] = $this->makeEmployeeWithUser('norole', []);
        $this->actingAs($zeroRoleUser);

        $this->assertFalse(LaporanLabaRugi::canAccess());
        $this->assertFalse(HrdApprovalPage::canAccess());
        $this->assertFalse(PortalKaryawanPage::canAccess());

        $this->get(route('finance.report.laba-rugi.preview'))->assertForbidden();

        // Resigned/Nonaktif employee must be blocked from panel
        [$resignedUser] = $this->makeEmployeeWithUser('resigned', ['karyawan'], 'Nonaktif');
        $this->assertFalse($resignedUser->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_role_page_isolation_across_karyawan_hrd_and_finance(): void
    {
        [$empUser] = $this->makeEmployeeWithUser('ess', ['karyawan']);
        $this->actingAs($empUser);
        $this->assertTrue(PortalKaryawanPage::canAccess());
        $this->assertFalse(HrdApprovalPage::canAccess());
        $this->assertFalse(LaporanLabaRugi::canAccess());
        $this->assertFalse(LaporanNeraca::canAccess());

        [$hrdUser] = $this->makeEmployeeWithUser('hrd', ['karyawan', 'hrd']);
        $this->actingAs($hrdUser);
        $this->assertTrue(PortalKaryawanPage::canAccess());
        $this->assertTrue(HrdApprovalPage::canAccess());
        $this->assertFalse(LaporanLabaRugi::canAccess());

        [$finUser] = $this->makeEmployeeWithUser('fin', ['karyawan', 'finance']);
        $this->actingAs($finUser);
        $this->assertTrue(PortalKaryawanPage::canAccess());
        $this->assertTrue(LaporanLabaRugi::canAccess());
        $this->assertTrue(LaporanNeraca::canAccess());
        $this->assertFalse(HrdApprovalPage::canAccess());
    }

    public function test_ess_submission_guardrails_hrd_approval_and_notifications(): void
    {
        [$empA, $karyawanA] = $this->makeEmployeeWithUser('a', ['karyawan']);
        [$empB, $karyawanB] = $this->makeEmployeeWithUser('b', ['karyawan']);
        [$hrdUser] = $this->makeEmployeeWithUser('hrd_mgr', ['karyawan', 'hrd']);

        $ess = app(EmployeeSelfService::class);

        // 1. Employee A submits Cuti, Sakit, Lembur, Kasbon
        $this->actingAs($empA);
        $cuti = $ess->submitCuti($karyawanA, [
            'jenis_cuti'      => 'Cuti Tahunan',
            'tanggal_mulai'   => now()->addDays(2)->toDateString(),
            'tanggal_selesai' => now()->addDays(3)->toDateString(),
            'keterangan'      => 'Keperluan keluarga',
        ]);
        $this->assertSame('Pending', $cuti->status);
        $this->assertSame(2, $cuti->jumlah_hari);
        $this->assertSame($karyawanA->id, $cuti->karyawan_id);

        $izin = $ess->submitIzin($karyawanA, [
            'jenis_izin'   => 'sakit_surat_dokter',
            'tanggal_izin' => now()->toDateString(),
            'keterangan'   => 'Demam tinggi',
        ]);
        $this->assertSame('Pending', $izin->status);

        $lembur = $ess->submitLembur($karyawanA, [
            'tanggal_lembur' => now()->toDateString(),
            'jam_mulai'      => '17:00',
            'jam_selesai'    => '20:00',
            'keterangan'     => 'Kejar deadline cetak',
        ]);
        $this->assertSame(3.0, (float) $lembur->durasi_lembur);

        $kasbon = $ess->submitPinjaman($karyawanA, [
            'nilai_pinjaman'     => 1500000,
            'jangka_waktu'       => 3,
            'keperluan_pinjaman' => 'Biaya sekolah',
        ]);
        $this->assertSame('Pending', $kasbon->status);
        $this->assertFalse($kasbon->is_disbursed);
        $this->assertSame(500000.0, (float) $kasbon->cicilan_per_bulan);

        // HRD must have received database notifications
        $this->assertGreaterThanOrEqual(4, $hrdUser->notifications()->count());

        // 2. Employee A CANNOT submit HRD-only jenis_izin ('scorsing' or 'alpha')
        $blocked = false;
        try {
            $ess->submitIzin($karyawanA, [
                'jenis_izin'   => 'scorsing',
                'tanggal_izin' => now()->toDateString(),
                'keterangan'   => 'hack',
            ]);
        } catch (ValidationException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Jenis scorsing harus ditolak di ESS karyawan.');

        // 3. Employee B CANNOT cancel Employee A's pending Cuti
        $this->assertFalse($ess->cancelOwnPendingRequest($karyawanB, 'cuti', $cuti->id));
        $this->assertDatabaseHas('cutis', ['id' => $cuti->id]);

        // 4. HRD approves Employee A's Cuti -> status becomes Approved + Employee A gets notified
        $this->actingAs($hrdUser);
        Livewire::test(HrdApprovalPage::class)
            ->call('approveItem', 'cuti', $cuti->id);

        $this->assertSame('Approved', $cuti->fresh()->status);
        $this->assertGreaterThanOrEqual(1, $empA->notifications()->count());

        // Approved request can no longer be cancelled by Employee A
        $this->assertFalse($ess->cancelOwnPendingRequest($karyawanA, 'cuti', $cuti->id));
    }

    public function test_slip_gaji_pdf_prevents_idor_and_hides_draft_from_employees(): void
    {
        [$empA, $karyawanA] = $this->makeEmployeeWithUser('slipa', ['karyawan']);
        [$empB, $karyawanB] = $this->makeEmployeeWithUser('slipb', ['karyawan']);
        [$hrdUser] = $this->makeEmployeeWithUser('hrdslip', ['karyawan', 'hrd']);

        $draftA = Gaji::create([
            'karyawan_id'        => $karyawanA->id,
            'periode'            => '2026-11',
            'tipe_payroll'       => 'Bulanan',
            'tanggal_pembayaran' => '2026-11-30',
            'gaji_pokok'         => 4500000,
            'total_pendapatan'   => 4500000,
            'gaji_bersih'        => 4500000,
            'status'             => 'Draft',
        ]);

        $paidA = Gaji::create([
            'karyawan_id'        => $karyawanA->id,
            'periode'            => '2026-10',
            'tipe_payroll'       => 'Bulanan',
            'tanggal_pembayaran' => '2026-10-30',
            'gaji_pokok'         => 4500000,
            'total_pendapatan'   => 4500000,
            'gaji_bersih'        => 4500000,
            'status'             => 'Paid',
        ]);

        $paidB = Gaji::create([
            'karyawan_id'        => $karyawanB->id,
            'periode'            => '2026-10',
            'tipe_payroll'       => 'Bulanan',
            'tanggal_pembayaran' => '2026-10-30',
            'gaji_pokok'         => 6000000,
            'total_pendapatan'   => 6000000,
            'gaji_bersih'        => 6000000,
            'status'             => 'Paid',
        ]);

        // Employee A: Draft own -> 403, Paid own -> 200, Paid Employee B -> 403 (anti-IDOR!)
        $this->actingAs($empA);
        $this->get(route('hrd.slip-gaji.preview', $draftA))->assertForbidden();
        $this->get(route('hrd.slip-gaji.preview', $paidA))->assertOk();
        $this->get(route('hrd.slip-gaji.preview', $paidB))->assertForbidden();
        $this->get(route('hrd.rekap-payroll.preview'))->assertForbidden();

        // HRD can view Employee B's slip
        $this->actingAs($hrdUser);
        $this->get(route('hrd.slip-gaji.preview', $paidB))->assertOk();
    }

    public function test_adaptive_dashboard_and_portal_render_uniquely_per_role(): void
    {
        // 1. Employee-Only ESS Dashboard (0 ERP widgets, shows personal KPI & masked salary)
        [$empUser] = $this->makeEmployeeWithUser('dashemp', ['karyawan']);
        $this->actingAs($empUser);

        $empDash = Livewire::test(AdaptiveDashboard::class)
            ->assertSee('Dashboard Saya')
            ->assertSee('Sisa Cuti Tahunan')
            ->assertSee('Riwayat Pengajuan Terakhir Saya')
            ->assertDontSeeHtml('<span class="ad-pill">Portal Karyawan</span>')
            ->assertDontSeeHtml('<div class="ad-hero-meta">')
            ->assertDontSee($empUser->email);

        $this->assertSame([], $empDash->instance()->getWidgets());

        Livewire::test(PortalKaryawanPage::class)
            ->assertSee('Sisa Cuti Tahunan')
            ->assertSee('Cuti Saya')
            ->assertSee('Slip Gaji Saya')
            ->call('toggleSalary')
            ->assertSet('showSalary', true);

        // 2. Printing Unit Dashboard (unique Printing KPI + ProductionMonitoringWidget)
        [$printUser] = $this->makeEmployeeWithUser('dashprint', ['karyawan', 'printing']);
        $this->actingAs($printUser);

        $printDash = Livewire::test(AdaptiveDashboard::class)
            ->assertSee('Unit Printing')
            ->assertSee('Job Printing Bulan Ini')
            ->assertDontSeeHtml('<span class="ad-pill">Unit Printing</span>')
            ->assertDontSee('Portal Pribadi Saya:');

        $this->assertNotEmpty($printDash->instance()->getWidgets());

        // 3. HRD Dashboard (unique HRD Approval KPI)
        [$hrdUser] = $this->makeEmployeeWithUser('dashhrd', ['karyawan', 'hrd']);
        $this->actingAs($hrdUser);

        Livewire::test(AdaptiveDashboard::class)
            ->assertSee('HRD & Personalia')
            ->assertSee('Antrean Approval HRD')
            ->assertDontSeeHtml('<span class="ad-pill">HRD &amp; Personalia</span>');

        // 4. Finance Dashboard
        [$finUser] = $this->makeEmployeeWithUser('dashfin', ['karyawan', 'finance']);
        $this->actingAs($finUser);

        Livewire::test(AdaptiveDashboard::class)
            ->assertSee('Finance & Accounting')
            ->assertSee('Total Saldo Kas & Bank')
            ->assertDontSeeHtml('<span class="ad-pill">Finance &amp; Accounting</span>');

        // 5. Greeting follows Indonesia login time brackets accurately
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
        $this->assertSame('Selamat Pagi', \App\Services\Dashboard\RoleDashboardService::greetingForHour(5));
        $this->assertSame('Selamat Pagi', \App\Services\Dashboard\RoleDashboardService::greetingForHour(10));
        $this->assertSame('Selamat Siang', \App\Services\Dashboard\RoleDashboardService::greetingForHour(11));
        $this->assertSame('Selamat Siang', \App\Services\Dashboard\RoleDashboardService::greetingForHour(14));
        $this->assertSame('Selamat Sore', \App\Services\Dashboard\RoleDashboardService::greetingForHour(15));
        $this->assertSame('Selamat Sore', \App\Services\Dashboard\RoleDashboardService::greetingForHour(17));
        $this->assertSame('Selamat Malam', \App\Services\Dashboard\RoleDashboardService::greetingForHour(18));
        $this->assertSame('Selamat Malam', \App\Services\Dashboard\RoleDashboardService::greetingForHour(22));
        $this->assertSame('Selamat Malam', \App\Services\Dashboard\RoleDashboardService::greetingForHour(2));
    }
}
