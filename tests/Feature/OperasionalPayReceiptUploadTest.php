<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\OperasionalPayResource\Pages\CreateOperasionalPay;
use App\Filament\Admin\Resources\OperasionalPayResource\Pages\EditOperasionalPay;
use App\Filament\Admin\Resources\OperasionalPayResource\Pages\ListOperasionalPays;
use App\Models\Karyawan;
use App\Models\MasterCOA;
use App\Models\OperasionalPay;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class OperasionalPayReceiptUploadTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_create_edit_and_list_operasional_pay_with_receipt_upload(): void
    {
        Storage::fake('public');

        $kasCoa = MasterCOA::where('status', 'aktif')
            ->where(fn ($q) => $q->where('kode_akun', 'like', '101.0%')->orWhere('kode_akun', 'like', '101.1%')->orWhere('kode_akun', 'like', '111%'))
            ->firstOrFail();

        $bebanCoa = MasterCOA::where('status', 'aktif')
            ->where('id', '!=', $kasCoa->id)
            ->where(fn ($q) => $q->where('kode_akun', 'like', '602.%')->orWhere('kode_akun', 'like', '6%'))
            ->firstOrFail();

        $karyawan = Karyawan::first() ?? Karyawan::create([
            'nip'            => 'TST-OPS-01',
            'nama'           => 'Test PIC Operasional',
            'status_pegawai' => 'Aktif',
        ]);

        $fakeReceipt = UploadedFile::fake()->image('struk-galon-atk.jpg', 600, 800);

        Livewire::test(CreateOperasionalPay::class)
            ->fillForm([
                'gudang'            => 'TTC',
                'tanggal_transaksi' => '2026-12-04',
                'periode'           => 'December 2026',
                'account_kas_id'    => $kasCoa->id,
                'account_beban_id'  => $bebanCoa->id,
                'karyawan_id'       => $karyawan->id,
                'nominal'           => 85000,
                'jenis'             => 'ATK & Operasional Kantor',
                'keterangan'        => 'Beli 2 galon air minum dan 2 pack tisu kantor',
                'bukti_struk'       => $fakeReceipt,
                'status'            => 'ACTIVE',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $op = OperasionalPay::where('keterangan', 'Beli 2 galon air minum dan 2 pack tisu kantor')
            ->latest('id')
            ->first();

        $this->assertNotNull($op, 'OperasionalPay harus tersimpan di database');
        $this->assertNotEmpty($op->bukti_struk, 'Kolom bukti_struk harus terisi path file');
        $this->assertStringStartsWith('operasional-bukti/', $op->bukti_struk);
        Storage::disk('public')->assertExists($op->bukti_struk);

        // Edit page loads existing receipt cleanly & saves without error
        Livewire::test(EditOperasionalPay::class, ['record' => $op->getRouteKey()])
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($op->bukti_struk, $op->fresh()->bukti_struk);

        // List page renders the Struk / Nota column cleanly
        Livewire::test(ListOperasionalPays::class)
            ->assertCanSeeTableRecords([$op])
            ->assertSee('Lihat Struk');
    }
}
