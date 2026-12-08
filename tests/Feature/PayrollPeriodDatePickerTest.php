<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\GajiResource\Pages\CreateGaji;
use App\Filament\Admin\Resources\GajiResource\Pages\EditGaji;
use App\Filament\Admin\Resources\PayrollBoronganResource\Pages\CreatePayrollBorongan;
use App\Filament\Admin\Resources\PayrollBoronganResource\Pages\EditPayrollBorongan;
use App\Models\Gaji;
use App\Models\Karyawan;
use App\Models\PayrollBorongan;
use App\Models\User;
use App\Support\Filament\PeriodDatePicker;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

class PayrollPeriodDatePickerTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $user = User::first() ?? User::factory()->create();
        $this->actingAs($user);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_period_date_picker_helpers_handle_short_months_without_overflow(): void
    {
        $this->assertSame('2026-02-01', PeriodDatePicker::toDateString('2026-02'));
        $this->assertSame('2026-11-15', PeriodDatePicker::toDateString('2026-11-15'));
        $this->assertSame('2026-11', PeriodDatePicker::toPeriod('2026-11-15'));
        $this->assertSame('2026-02', PeriodDatePicker::toPeriod('2026-02'));
        $this->assertNull(PeriodDatePicker::toPeriod(''));
        $this->assertNull(PeriodDatePicker::toDateString(null));
    }

    public function test_create_and_edit_gaji_uses_date_picker_and_stores_yyyy_mm(): void
    {
        $karyawan = Karyawan::first();
        if (! $karyawan) {
            $karyawan = Karyawan::create([
                'nip'            => 'TST-9999',
                'nama'           => 'Test Karyawan Period',
                'status_pegawai' => 'Aktif',
                'tipe_gaji'      => 'Bulanan',
                'gaji_pokok'     => 5000000,
            ]);
        }

        // 1. Create Gaji with a full date picked in DatePicker ('2026-02-15')
        Livewire::test(CreateGaji::class)
            ->assertSee('type="date"', false)
            ->fillForm([
                'karyawan_id'        => $karyawan->id,
                'periode'            => '2026-02-15',
                'tanggal_pembayaran' => '2026-02-28',
                'status'             => 'Draft',
            ])
            ->assertFormSet([
                'tanggal_mulai'   => '2026-01-26',
                'tanggal_selesai' => '2026-02-25',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $gaji = Gaji::where('karyawan_id', $karyawan->id)
            ->where('periode', '2026-02')
            ->latest('id')
            ->first();

        $this->assertNotNull($gaji, 'Gaji harus tersimpan dengan periode YYYY-MM (2026-02)');
        $this->assertSame('2026-02', $gaji->periode);

        // 2. Edit Gaji: '2026-02' must hydrate cleanly as '2026-02-01' and save back as '2026-02'
        Livewire::test(EditGaji::class, ['record' => $gaji->getRouteKey()])
            ->assertFormSet([
                'periode' => '2026-02-01',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-02', $gaji->fresh()->periode);
    }

    public function test_create_and_edit_payroll_borongan_uses_date_picker_and_stores_yyyy_mm(): void
    {
        Livewire::test(CreatePayrollBorongan::class)
            ->assertSee('type="date"', false)
            ->fillForm([
                'periode'           => '2026-10-18',
                'tanggal_transaksi' => '2026-10-20',
                'tanggal_mulai'     => '2026-10-12',
                'tanggal_selesai'   => '2026-10-18',
                'kode_gudang'       => 'TTC',
                'items'             => [
                    [
                        'nama_pekerja'  => 'Pekerja Uji Borongan',
                        'protol_qty'    => 100,
                        'protol_tarif'  => 1000,
                        'protol_gaji'   => 100000,
                        'packing_qty'   => 0,
                        'packing_tarif' => 0,
                        'packing_gaji'  => 0,
                        'lain_qty'      => 0,
                        'lain_tarif'    => 0,
                        'lain_gaji'     => 0,
                        'tunj_hadir'    => 0,
                        'tunj_makan'    => 0,
                        'tunj_lain'     => 0,
                        'potongan'      => 0,
                        'total'         => 100000,
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $pb = PayrollBorongan::where('periode', '2026-10')->latest('id')->first();
        $this->assertNotNull($pb, 'PayrollBorongan harus tersimpan dengan periode YYYY-MM (2026-10)');
        $this->assertSame('2026-10', $pb->periode);

        Livewire::test(EditPayrollBorongan::class, ['record' => $pb->getRouteKey()])
            ->assertFormSet([
                'periode' => '2026-10-01',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-10', $pb->fresh()->periode);
    }
}
