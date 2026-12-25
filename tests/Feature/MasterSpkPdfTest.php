<?php

namespace Tests\Feature;

use App\Filament\Admin\Resources\SuratPerintahKerjaResource\Pages\ListSuratPerintahKerjas;
use App\Models\MasterSpk;
use App\Models\User;
use App\Support\TaxType;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MasterSpkPdfTest extends TestCase
{
    use DatabaseTransactions;

    public function test_master_spk_preview_and_download_pdf_render_cleanly(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));

        $admin = User::create([
            'name'     => 'Admin SPK PDF Test',
            'email'    => 'admin.spk.pdf.' . uniqid() . '@ttc-test.local',
            'password' => Hash::make('password123'),
        ]);
        $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']));
        $this->actingAs($admin);

        $spk = MasterSpk::with(['salesOrder.customer', 'salesOrder.itemable'])->latest('id')->first();
        if (! $spk) {
            $spk = MasterSpk::create([
                'no_spk'             => 'SPK/TEST/2026/' . rand(100, 999),
                'kode_ik'            => 'IK-001/PRT',
                'tax_type'           => TaxType::NON_PPN,
                'status'             => 'ON PROCESS',
                'production_plan'    => 'Produksi Internal',
                'up_satu'            => 4,
                'up_dua'             => 2,
                'up_tiga'            => 2,
                'ukuran_potong'      => '178 x 119 mm',
                'ukuran_cetak'       => '264 x 412.8 mm',
                'spesifikasi_kertas' => 'Ivory 230 GSM',
            ]);
        }

        // 1. Preview PDF endpoint mengembalikan PDF valid
        $previewRes = $this->get(route('master-spk.preview', $spk));
        $previewRes->assertOk();
        $previewRes->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', $previewRes->getContent());

        // 2. Download PDF endpoint mengembalikan attachment PDF valid
        $downloadRes = $this->get(route('master-spk.download', $spk));
        $downloadRes->assertOk();
        $downloadRes->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('attachment', (string) $downloadRes->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', $downloadRes->getContent());

        // 3. View HTML memuat nomor SPK, kop surat TTC, dan label NPN (tidak pernah Non-PPN)
        $spk->tax_type = TaxType::NON_PPN;
        $html = view('pdf.master-spk', ['spk' => $spk])->render();
        $this->assertStringContainsString($spk->no_spk, $html);
        $this->assertStringContainsString('SURAT PERINTAH KERJA (SPK)', $html);
        $this->assertStringContainsString('NPN', $html);
        $this->assertStringNotContainsString('Non-PPN', $html);

        // 4. Halaman List Master SPK menampilkan aksi preview_pdf & download_pdf
        Livewire::test(ListSuratPerintahKerjas::class)
            ->assertOk()
            ->assertTableActionVisible('preview_pdf', $spk)
            ->assertTableActionVisible('download_pdf', $spk);
    }
}
