<?php

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\HariLiburResource;
use App\Filament\Admin\Resources\HrShiftResource;
use App\Filament\Admin\Resources\MasterDepartemenResource;
use App\Models\HrPayrollSetting;
use App\Models\MasterCOA;
use Filament\Actions;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Tabs;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;

class HrPayrollSettingPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-cog-6-tooth';
    protected static string $view = 'filament.admin.pages.hr-payroll-setting-page';
    protected static ?string $navigationLabel = 'Pengaturan Payroll & Shift';
    protected static ?string $title = 'Pengaturan Payroll & Shift';
    protected static ?string $navigationGroup = 'HRD';
    protected static ?int $navigationSort = 8;

    public ?array $data = [];

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Konfigurasi jam kerja, periode cut-off, lembur, potongan, BPJS, borongan, dan integrasi COA';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('masterShift')
                ->label('Master Shift')
                ->icon('heroicon-o-clock')
                ->color('gray')
                ->outlined()
                ->url(fn () => HrShiftResource::getUrl('index')),

            Actions\Action::make('hariLibur')
                ->label('Hari Libur')
                ->icon('heroicon-o-calendar-days')
                ->color('gray')
                ->outlined()
                ->url(fn () => HariLiburResource::getUrl('index')),

            Actions\Action::make('departemen')
                ->label('Departemen')
                ->icon('heroicon-o-building-office')
                ->color('gray')
                ->outlined()
                ->url(fn () => MasterDepartemenResource::getUrl('index')),

            Actions\Action::make('saveTop')
                ->label('Simpan Pengaturan')
                ->icon('heroicon-o-check')
                ->color('primary')
                ->action('save'),
        ];
    }

    public function mount(): void
    {
        $setting = HrPayrollSetting::current();
        $this->form->fill($setting->toArray());
    }

    public function form(Form $form): Form
    {
        $allCoa = fn () => MasterCOA::orderBy('kode_akun')
            ->get()
            ->mapWithKeys(fn ($c) => [$c->id => trim((string) $c->kode_akun) . ' - ' . $c->nama_akun])
            ->all();

        $cashCoa = fn () => MasterCOA::query()
            ->where(function ($q) {
                $q->where('kode_akun', 'like', '101%')
                    ->orWhere('kode_akun', 'like', '111%')
                    ->orWhere('nama_akun', 'like', '%KAS%')
                    ->orWhere('nama_akun', 'like', '%BANK%');
            })
            ->orderBy('kode_akun')
            ->get()
            ->mapWithKeys(fn ($c) => [$c->id => trim((string) $c->kode_akun) . ' - ' . $c->nama_akun])
            ->all();

        return $form
            ->schema([
                Tabs::make('PengaturanHRD')
                    ->persistTabInQueryString('tab')
                    ->tabs([
                        Tabs\Tab::make('Jam Kerja & Cut-Off')
                            ->icon('heroicon-o-clock')
                            ->schema([
                                Section::make('Jam Kerja Default & Kebijakan Cuti')
                                    ->description('Berlaku sebagai default jika karyawan belum diatur ke shift khusus di Master Shift.')
                                    ->schema([
                                        Grid::make(['default' => 1, 'md' => 3])->schema([
                                            TextInput::make('jam_masuk_standar')
                                                ->label('Jam Masuk Default')
                                                ->placeholder('08:00')
                                                ->default('08:00')
                                                ->required(),

                                            TextInput::make('jam_pulang_standar')
                                                ->label('Jam Pulang Default')
                                                ->placeholder('17:00')
                                                ->default('17:00')
                                                ->required(),

                                            TextInput::make('toleransi_telat_menit')
                                                ->label('Toleransi Terlambat')
                                                ->suffix('menit')
                                                ->numeric()
                                                ->default(10)
                                                ->required(),
                                        ]),

                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            TextInput::make('kuota_cuti_tahunan')
                                                ->label('Kuota Cuti Tahunan')
                                                ->suffix('hari / tahun')
                                                ->numeric()
                                                ->default(12)
                                                ->required(),

                                            TextInput::make('alert_kontrak_hari')
                                                ->label('Pengingat Kontrak Habis')
                                                ->suffix('hari sebelum habis')
                                                ->helperText('Contoh: 7, 14, 30, atau 60 hari sebelum tanggal akhir kontrak.')
                                                ->numeric()
                                                ->minValue(1)
                                                ->maxValue(365)
                                                ->default(30)
                                                ->required(),
                                        ]),
                                    ]),

                                Section::make('Periode Cut-Off Bulanan')
                                    ->description('Atur apakah absensi dan payroll dihitung berdasarkan cut-off (mis. Tgl 26 – 25) atau bulan kalender penuh.')
                                    ->schema([
                                        Toggle::make('pakai_cutoff_bulanan')
                                            ->label('Gunakan Cut-Off Bulanan')
                                            ->helperText('Nonaktifkan jika ingin memakai Tgl 1 s/d akhir bulan kalender.')
                                            ->default(true)
                                            ->live(),

                                        Grid::make(['default' => 1, 'md' => 2])
                                            ->visible(fn (Get $get): bool => (bool) $get('pakai_cutoff_bulanan'))
                                            ->schema([
                                                TextInput::make('cutoff_tanggal_mulai')
                                                    ->label('Tanggal Mulai (Bulan Lalu)')
                                                    ->prefix('Tgl')
                                                    ->numeric()
                                                    ->minValue(1)
                                                    ->maxValue(31)
                                                    ->default(26)
                                                    ->required(),

                                                TextInput::make('cutoff_tanggal_selesai')
                                                    ->label('Tanggal Selesai (Bulan Berjalan)')
                                                    ->prefix('Tgl')
                                                    ->numeric()
                                                    ->minValue(1)
                                                    ->maxValue(31)
                                                    ->default(25)
                                                    ->required(),
                                            ]),
                                    ]),
                            ]),

                        Tabs\Tab::make('Lembur & Potongan')
                            ->icon('heroicon-o-calculator')
                            ->schema([
                                Section::make('Perhitungan Lembur & Uang Makan')
                                    ->schema([
                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            Select::make('metode_lembur')
                                                ->label('Metode Tarif Lembur')
                                                ->options([
                                                    'PER_173'     => 'Depnaker (1/173 × Gaji Pokok)',
                                                    'TARIF_TETAP' => 'Tarif Tetap per Jam',
                                                ])
                                                ->default('PER_173')
                                                ->live()
                                                ->required(),

                                            TextInput::make('tarif_lembur_tetap_per_jam')
                                                ->label('Tarif Tetap Lembur')
                                                ->prefix('Rp')
                                                ->suffix('/ jam')
                                                ->currencyMask(0)
                                                ->default(15000)
                                                ->visible(fn (Get $get): bool => $get('metode_lembur') === 'TARIF_TETAP'),
                                        ]),

                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            TextInput::make('pengali_lembur_hari_kerja')
                                                ->label('Pengali Hari Kerja')
                                                ->suffix('×')
                                                ->numeric()
                                                ->step(0.5)
                                                ->default(1),

                                            TextInput::make('pengali_lembur_hari_libur')
                                                ->label('Pengali Minggu / Libur')
                                                ->suffix('×')
                                                ->numeric()
                                                ->step(0.5)
                                                ->default(2),
                                        ]),

                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            TextInput::make('uang_makan_lembur_nominal')
                                                ->label('Uang Makan Lembur')
                                                ->helperText('Otomatis ditambahkan jika durasi lembur melebihi batas minimum. Isi 0 untuk menonaktifkan.')
                                                ->prefix('Rp')
                                                ->currencyMask(0)
                                                ->default(15000),

                                            TextInput::make('min_jam_uang_makan_lembur')
                                                ->label('Minimal Durasi Dapat Uang Makan')
                                                ->helperText('Default > 2 jam lembur.')
                                                ->suffix('jam')
                                                ->numeric()
                                                ->step(0.5)
                                                ->default(2),
                                        ]),
                                    ]),

                                Section::make('Potongan Keterlambatan, Alpha & Sakit')
                                    ->schema([
                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            Select::make('metode_potongan_telat')
                                                ->label('Metode Potongan Terlambat')
                                                ->options([
                                                    'FLAT'    => 'Denda Flat per Kejadian',
                                                    'PER_JAM' => 'Proporsional per Jam (GP / 173)',
                                                ])
                                                ->default('FLAT')
                                                ->live()
                                                ->required(),

                                            TextInput::make('potongan_telat_per_kali')
                                                ->label('Nominal Denda Telat')
                                                ->prefix('Rp')
                                                ->suffix('/ kali')
                                                ->currencyMask(0)
                                                ->default(10000)
                                                ->visible(fn (Get $get): bool => ($get('metode_potongan_telat') ?: 'FLAT') === 'FLAT'),
                                        ]),

                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            TextInput::make('potongan_alpha_per_hari')
                                                ->label('Potongan Alpha / Scorsing')
                                                ->helperText('Isi 0 agar otomatis menghitung 1/25 × Gaji Pokok.')
                                                ->prefix('Rp')
                                                ->suffix('/ hari')
                                                ->currencyMask(0)
                                                ->default(0),

                                            Toggle::make('potongan_sakit_tanpa_surat')
                                                ->label('Potong Sakit Tanpa Surat Dokter')
                                                ->helperText('Jika aktif, izin "Sakit Tanpa Surat Dokter" dipotong seperti Alpha.')
                                                ->inline(false)
                                                ->default(false),
                                        ]),
                                    ]),
                            ]),

                        Tabs\Tab::make('BPJS & Borongan')
                            ->icon('heroicon-o-shield-check')
                            ->schema([
                                Section::make('Perhitungan BPJS Otomatis')
                                    ->description('Aktifkan jika ingin menghitung iuran BPJS secara persentase untuk karyawan tanpa nominal manual.')
                                    ->schema([
                                        Toggle::make('auto_hitung_bpjs')
                                            ->label('Hitung BPJS Otomatis (%)')
                                            ->live(),

                                        Grid::make(['default' => 1, 'md' => 2])
                                            ->visible(fn (Get $get): bool => (bool) $get('auto_hitung_bpjs'))
                                            ->schema([
                                                TextInput::make('persen_bpjs_kesehatan')
                                                    ->label('BPJS Kesehatan — Karyawan')
                                                    ->suffix('%')
                                                    ->numeric()
                                                    ->step(0.1)
                                                    ->default(1),

                                                TextInput::make('persen_bpjs_ketenagakerjaan')
                                                    ->label('BPJS Ketenagakerjaan — Karyawan')
                                                    ->suffix('%')
                                                    ->numeric()
                                                    ->step(0.1)
                                                    ->default(2),

                                                TextInput::make('persen_bpjs_kes_perusahaan')
                                                    ->label('BPJS Kesehatan — Perusahaan')
                                                    ->suffix('%')
                                                    ->numeric()
                                                    ->step(0.1)
                                                    ->default(4.0),

                                                TextInput::make('persen_bpjs_tk_perusahaan')
                                                    ->label('BPJS Ketenagakerjaan — Perusahaan')
                                                    ->suffix('%')
                                                    ->numeric()
                                                    ->step(0.1)
                                                    ->default(3.7),
                                            ]),
                                    ]),

                                Section::make('Tarif Default Payroll Borongan / Part-Time')
                                    ->description('Dipakai sebagai nilai awal saat membuat slip borongan baru.')
                                    ->schema([
                                        Grid::make(['default' => 1, 'md' => 3])->schema([
                                            TextInput::make('tarif_protol_default')
                                                ->label('Tarif Protol')
                                                ->prefix('Rp')
                                                ->suffix('/ unit')
                                                ->currencyMask(0)
                                                ->default(0),

                                            TextInput::make('tarif_packing_default')
                                                ->label('Tarif Packing')
                                                ->prefix('Rp')
                                                ->suffix('/ unit')
                                                ->currencyMask(0)
                                                ->default(0),

                                            TextInput::make('tarif_lain_borongan_default')
                                                ->label('Tarif Lainnya')
                                                ->prefix('Rp')
                                                ->suffix('/ unit')
                                                ->currencyMask(0)
                                                ->default(0),
                                        ]),

                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            TextInput::make('tunj_hadir_borongan_default')
                                                ->label('Tunjangan Hadir Default')
                                                ->prefix('Rp')
                                                ->currencyMask(0)
                                                ->default(0),

                                            TextInput::make('tunj_makan_borongan_default')
                                                ->label('Tunjangan Makan Default')
                                                ->prefix('Rp')
                                                ->currencyMask(0)
                                                ->default(0),
                                        ]),
                                    ]),
                            ]),

                        Tabs\Tab::make('Integrasi COA')
                            ->icon('heroicon-o-link')
                            ->schema([
                                Section::make('Pemetaan Akun Finance ↔ HRD (Opsional)')
                                    ->description('Biarkan kosong jika ingin sistem memilih akun COA standar PT TTC secara otomatis saat posting jurnal gaji.')
                                    ->schema([
                                        Select::make('default_account_kas_id')
                                            ->label('Default Rekening Pembayar Gaji (Kas / Bank)')
                                            ->options($cashCoa)
                                            ->searchable()
                                            ->placeholder('Otomatis sesuai rekening saat bayar')
                                            ->nullable(),

                                        Grid::make(['default' => 1, 'md' => 2])->schema([
                                            Select::make('coa_beban_gaji_produksi_id')
                                                ->label('Beban Gaji Produksi / Borongan')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_beban_gaji_umum_id')
                                                ->label('Beban Gaji Karyawan Umum')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_beban_gaji_sales_id')
                                                ->label('Beban Gaji Penjualan / Marketing')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_beban_gaji_admin_id')
                                                ->label('Beban Gaji Administrasi / Finance')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_beban_bpjs_id')
                                                ->label('Beban BPJS Perusahaan')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_piutang_karyawan_id')
                                                ->label('Piutang / Kasbon Karyawan')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_hutang_gaji_id')
                                                ->label('Hutang Gaji (Gaji Terutang)')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_hutang_bpjs_id')
                                                ->label('Hutang BPJS Terutang')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),

                                            Select::make('coa_hutang_pph21_id')
                                                ->label('Hutang PPh 21 Terutang')
                                                ->options($allCoa)
                                                ->searchable()
                                                ->placeholder('Auto-detect')
                                                ->nullable(),
                                        ]),
                                    ]),
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $setting = HrPayrollSetting::current();
        $setting->update($state);

        Notification::make()
            ->title('Pengaturan Payroll & Shift berhasil disimpan')
            ->success()
            ->send();
    }
}
