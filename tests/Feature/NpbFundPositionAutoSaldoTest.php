<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\NpbRequestResource\Pages\CreateNpbRequest;
use App\Models\CoaMovement;
use App\Models\Karyawan;
use App\Models\MasterCOA;
use App\Models\User;
use App\Services\Finance\NpbService;
use App\Support\AppCache;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class NpbFundPositionAutoSaldoTest extends TestCase
{
    use DatabaseTransactions;

    public function test_selecting_link_coa_auto_fills_current_ledger_balance_as_of_request_date(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $admin = User::create([
            'name'     => 'Admin NPB Auto Saldo Test',
            'email'    => 'admin.npb.autosaldo.' . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));
        $this->actingAs($admin);

        $templateCoa = MasterCOA::firstOrFail();
        $coa = $templateCoa->replicate();
        $coa->fill([
            'kode_akun'     => '101.998',
            'nama_akun'     => 'KAS BESAR TEST AUTO SALDO',
            'account_class' => 'BANK',
            'posting'       => 'Yes',
            'status'        => 'aktif',
            'saldo_debit'   => 10000000,
            'saldo_kredit'  => 0,
        ]);
        $coa->save();
        AppCache::forgetMasterCoa();

        // Movement <= tanggal_pengajuan (2026-12-20) -> ikut dihitung (+25.000.000 => 35.000.000)
        CoaMovement::create([
            'coa_id'         => $coa->id,
            'tanggal'        => '2026-12-15',
            'movement_type'  => 'BANK_IN',
            'debit'          => 25000000,
            'kredit'         => 0,
            'balance_after'  => 35000000,
            'reference_type' => 'TEST_SEED',
            'reference_id'   => 1,
            'remarks'        => 'Setoran sebelum cut-off NPB',
        ]);

        // Movement > tanggal_pengajuan (2026-12-25) -> TIDAK boleh ikut dihitung saat tanggal_pengajuan = 2026-12-20
        CoaMovement::create([
            'coa_id'         => $coa->id,
            'tanggal'        => '2026-12-25',
            'movement_type'  => 'BANK_IN',
            'debit'          => 50000000,
            'kredit'         => 0,
            'balance_after'  => 85000000,
            'reference_type' => 'TEST_SEED',
            'reference_id'   => 2,
            'remarks'        => 'Setoran setelah cut-off NPB',
        ]);

        // 1. Unit check NpbService::getCoaBalanceAsOf
        $res = app(NpbService::class)->getCoaBalanceAsOf($coa->id, '2026-12-20');
        $this->assertNotNull($res);
        $this->assertEquals(35000000.0, $res['saldo']);

        // 2. Livewire check pada form Create NPB -> memilih Link COA otomatis mengisi Saldo Saat Ini
        Livewire::test(CreateNpbRequest::class)
            ->set('data.tanggal_pengajuan', '2026-12-20')
            ->set('data.fundPositions', [
                'row-1' => [
                    'nama_rekening' => 'BCA',
                    'coa_id'        => null,
                    'saldo'         => '0',
                    'keterangan'    => null,
                ],
                'row-2' => [
                    'nama_rekening' => '',
                    'coa_id'        => null,
                    'saldo'         => '0',
                    'keterangan'    => null,
                ],
            ])
            ->set('data.fundPositions.row-1.coa_id', $coa->id)
            ->assertSet('data.fundPositions.row-1.saldo', '35,000,000')
            ->assertSet('data.fundPositions.row-1.nama_rekening', 'BCA')
            ->assertSet('data.fundPositions.row-1.keterangan', 'Auto saldo COA 101.998')
            ->set('data.fundPositions.row-2.coa_id', $coa->id)
            ->assertSet('data.fundPositions.row-2.saldo', '35,000,000')
            ->assertSet('data.fundPositions.row-2.nama_rekening', 'KAS BESAR TEST AUTO SALDO');
    }
}
