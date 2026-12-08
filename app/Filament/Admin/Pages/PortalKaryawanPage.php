<?php

namespace App\Filament\Admin\Pages;

use App\Models\Absensi;
use App\Models\Cuti;
use App\Models\Gaji;
use App\Models\Izin;
use App\Models\Karyawan;
use App\Models\Lembur;
use App\Models\PengPinjaman;
use App\Services\HR\AttendanceService;
use App\Services\HR\EmployeeSelfService;
use App\Support\Filament\ShieldProtectedPage;
use Carbon\Carbon;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Validation\ValidationException;

class PortalKaryawanPage extends Page
{
    use ShieldProtectedPage;

    protected static ?string $navigationIcon = 'heroicon-o-identification';
    protected static ?string $navigationGroup = 'Portal Karyawan';
    protected static ?int $navigationSort = 1;
    protected static ?string $navigationLabel = 'Portal Karyawan';
    protected static ?string $title = 'Portal Karyawan';
    protected static string $view = 'filament.admin.pages.portal-karyawan-page';

    public string $activeTab = 'cuti';
    public bool $showSalary = false;
    public int $absensiBulan;
    public int $absensiTahun;

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    public function getSubheading(): ?string
    {
        return 'Ajukan cuti, izin/sakit, lembur, kasbon, serta pantau absensi dan slip gaji Anda secara mandiri';
    }

    public function mount(): void
    {
        $tab = (string) request()->query('tab', 'cuti');
        $allowedTabs = ['cuti', 'izin', 'lembur', 'pinjaman', 'absensi', 'slip_gaji'];
        $this->activeTab = in_array($tab, $allowedTabs, true) ? $tab : 'cuti';
        $this->absensiBulan = (int) request()->query('bulan', now()->month);
        $this->absensiTahun = (int) request()->query('tahun', now()->year);
    }

    public function setTab(string $tab): void
    {
        $allowedTabs = ['cuti', 'izin', 'lembur', 'pinjaman', 'absensi', 'slip_gaji'];
        if (in_array($tab, $allowedTabs, true)) {
            $this->activeTab = $tab;
        }
    }

    public function toggleSalary(): void
    {
        $this->showSalary = ! $this->showSalary;
    }

    public function getLinkedKaryawan(): ?Karyawan
    {
        return app(EmployeeSelfService::class)->getKaryawanForUser(auth()->user());
    }

    protected function getHeaderActions(): array
    {
        $hasProfile = fn (): bool => $this->getLinkedKaryawan() !== null;

        return [
            Actions\Action::make('ajukanCuti')
                ->label('Ajukan Cuti')
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->visible($hasProfile)
                ->modalHeading('Formulir Pengajuan Cuti')
                ->modalDescription('Pengajuan akan langsung masuk ke antrean approval HRD.')
                ->form([
                    Forms\Components\Placeholder::make('info_kuota_saya')
                        ->label('Sisa Kuota Cuti Tahunan Anda')
                        ->content(function () {
                            $k = $this->getLinkedKaryawan();
                            if (! $k) {
                                return '-';
                            }
                            $q = app(AttendanceService::class)->getRemainingAnnualLeave($k->id, now()->year);

                            return "Tahun " . now()->year . ": Kuota {$q['kuota']} hari · Terpakai {$q['digunakan']} hari · Sisa {$q['sisa']} hari";
                        }),

                    Forms\Components\Select::make('jenis_cuti')
                        ->label('Jenis Cuti')
                        ->options(EmployeeSelfService::JENIS_CUTI_OPTIONS)
                        ->default('Cuti Tahunan')
                        ->required(),

                    Forms\Components\Grid::make(2)
                        ->schema([
                            Forms\Components\DatePicker::make('tanggal_mulai')
                                ->label('Tanggal Mulai')
                                ->default(now()->addDay())
                                ->required(),

                            Forms\Components\DatePicker::make('tanggal_selesai')
                                ->label('Tanggal Selesai')
                                ->default(now()->addDay())
                                ->required(),
                        ]),

                    Forms\Components\FileUpload::make('lampiran')
                        ->label('Lampiran Pendukung (Opsional)')
                        ->disk('public')
                        ->directory('hrd-cuti-lampiran')
                        ->visibility('public')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(5120)
                        ->openable()
                        ->downloadable(),

                    Forms\Components\Textarea::make('keterangan')
                        ->label('Alasan / Keterangan Cuti')
                        ->rows(3)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $k = $this->getLinkedKaryawan();
                    if (! $k) {
                        return;
                    }

                    try {
                        app(EmployeeSelfService::class)->submitCuti($k, $data);
                        $this->activeTab = 'cuti';

                        Notification::make()
                            ->title('Pengajuan cuti berhasil dikirim ke HRD')
                            ->success()
                            ->send();
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title('Gagal Mengajukan Cuti')
                            ->body(collect($e->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();
                    }
                }),

            Actions\Action::make('ajukanIzin')
                ->label('Lapor Sakit / Izin')
                ->icon('heroicon-o-document-plus')
                ->color('warning')
                ->visible($hasProfile)
                ->modalHeading('Formulir Izin / Sakit Karyawan')
                ->modalDescription('Unggah foto Surat Dokter jika mengajukan sakit dengan keterangan dokter.')
                ->form([
                    Forms\Components\Grid::make(2)
                        ->schema([
                            Forms\Components\Select::make('jenis_izin')
                                ->label('Jenis Izin / Sakit')
                                ->options(EmployeeSelfService::EMPLOYEE_IZIN_OPTIONS)
                                ->default('sakit_surat_dokter')
                                ->required(),

                            Forms\Components\DatePicker::make('tanggal_izin')
                                ->label('Tanggal')
                                ->default(now())
                                ->required(),
                        ]),

                    Forms\Components\Grid::make(2)
                        ->schema([
                            Forms\Components\TimePicker::make('jam_mulai')
                                ->label('Jam Mulai (Opsional)')
                                ->seconds(false),

                            Forms\Components\TimePicker::make('jam_selesai')
                                ->label('Jam Selesai (Opsional)')
                                ->seconds(false),
                        ]),

                    Forms\Components\FileUpload::make('lampiran')
                        ->label('Foto Surat Dokter / Bukti Pendukung')
                        ->disk('public')
                        ->directory('hrd-izin-lampiran')
                        ->visibility('public')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(5120)
                        ->openable()
                        ->downloadable(),

                    Forms\Components\Textarea::make('keterangan')
                        ->label('Keterangan / Alasan')
                        ->rows(3)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $k = $this->getLinkedKaryawan();
                    if (! $k) {
                        return;
                    }

                    try {
                        app(EmployeeSelfService::class)->submitIzin($k, $data);
                        $this->activeTab = 'izin';

                        Notification::make()
                            ->title('Pengajuan izin / sakit berhasil dikirim ke HRD')
                            ->success()
                            ->send();
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title('Gagal Mengajukan Izin / Sakit')
                            ->body(collect($e->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();
                    }
                }),

            Actions\Action::make('ajukanLembur')
                ->label('Ajukan Lembur')
                ->icon('heroicon-o-clock')
                ->color('info')
                ->visible($hasProfile)
                ->modalHeading('Formulir Pengajuan Lembur')
                ->form([
                    Forms\Components\DatePicker::make('tanggal_lembur')
                        ->label('Tanggal Lembur')
                        ->default(now())
                        ->required(),

                    Forms\Components\Grid::make(2)
                        ->schema([
                            Forms\Components\TimePicker::make('jam_mulai')
                                ->label('Jam Mulai')
                                ->default('17:00')
                                ->seconds(false)
                                ->required(),

                            Forms\Components\TimePicker::make('jam_selesai')
                                ->label('Jam Selesai')
                                ->default('20:00')
                                ->seconds(false)
                                ->required(),
                        ]),

                    Forms\Components\Textarea::make('keterangan')
                        ->label('Pekerjaan / Alasan Lembur')
                        ->rows(3)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $k = $this->getLinkedKaryawan();
                    if (! $k) {
                        return;
                    }

                    try {
                        app(EmployeeSelfService::class)->submitLembur($k, $data);
                        $this->activeTab = 'lembur';

                        Notification::make()
                            ->title('Pengajuan lembur berhasil dikirim ke HRD')
                            ->success()
                            ->send();
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title('Gagal Mengajukan Lembur')
                            ->body(collect($e->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();
                    }
                }),

            Actions\Action::make('ajukanKasbon')
                ->label('Ajukan Kasbon')
                ->icon('heroicon-o-banknotes')
                ->color('gray')
                ->outlined()
                ->visible($hasProfile)
                ->modalHeading('Formulir Pengajuan Kasbon / Pinjaman')
                ->form([
                    Forms\Components\Grid::make(2)
                        ->schema([
                            Forms\Components\TextInput::make('nilai_pinjaman')
                                ->label('Nominal Pengajuan')
                                ->prefix('Rp')
                                ->currencyMask(0)
                                ->required(),

                            Forms\Components\TextInput::make('jangka_waktu')
                                ->label('Tenor Cicilan (Bulan)')
                                ->numeric()
                                ->minValue(1)
                                ->maxValue(24)
                                ->default(3)
                                ->required(),
                        ]),

                    Forms\Components\Textarea::make('keperluan_pinjaman')
                        ->label('Keperluan Pinjaman')
                        ->rows(3)
                        ->required(),
                ])
                ->action(function (array $data) {
                    $k = $this->getLinkedKaryawan();
                    if (! $k) {
                        return;
                    }

                    try {
                        app(EmployeeSelfService::class)->submitPinjaman($k, $data);
                        $this->activeTab = 'pinjaman';

                        Notification::make()
                            ->title('Pengajuan kasbon berhasil dikirim ke HRD')
                            ->success()
                            ->send();
                    } catch (ValidationException $e) {
                        Notification::make()
                            ->title('Gagal Mengajukan Kasbon')
                            ->body(collect($e->errors())->flatten()->implode(' '))
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    public function cancelRequest(string $type, int $id): void
    {
        $k = $this->getLinkedKaryawan();
        if (! $k) {
            return;
        }

        $ok = app(EmployeeSelfService::class)->cancelOwnPendingRequest($k, $type, $id);
        if ($ok) {
            Notification::make()
                ->title('Pengajuan Pending berhasil dibatalkan')
                ->success()
                ->send();
        } else {
            Notification::make()
                ->title('Pengajuan tidak dapat dibatalkan (sudah diproses atau bukan milik Anda)')
                ->warning()
                ->send();
        }
    }

    public function getPortalDataProperty(): array
    {
        $service = app(EmployeeSelfService::class);
        $karyawan = $service->getKaryawanForUser(auth()->user());

        if (! $karyawan) {
            return ['linked' => false];
        }

        $overview = $service->getEmployeeOverview($karyawan);
        $range = app(AttendanceService::class)->getPeriodDateRange($this->absensiTahun, $this->absensiBulan);

        $absensiLogs = Absensi::where('karyawan_id', $karyawan->id)
            ->whereDate('tanggal_scan', '>=', $range['start']->toDateString())
            ->whereDate('tanggal_scan', '<=', $range['end']->toDateString())
            ->orderByDesc('tanggal_scan')
            ->get()
            ->groupBy(fn ($row) => Carbon::parse($row->tanggal_scan)->toDateString())
            ->map(function ($dayLogs, $dateStr) {
                $sorted = $dayLogs->sortBy('tanggal_scan')->values();
                $first = $sorted->first();
                $last = $sorted->count() > 1 ? $sorted->last() : null;

                return [
                    'tanggal'   => Carbon::parse($dateStr)->translatedFormat('D, d M Y'),
                    'masuk'     => $first ? Carbon::parse($first->tanggal_scan)->format('H:i:s') : '-',
                    'pulang'    => $last ? Carbon::parse($last->tanggal_scan)->format('H:i:s') : '-',
                    'scan_cnt'  => $sorted->count(),
                    'mesin'     => $first?->mesin ?: '-',
                ];
            })
            ->values()
            ->all();

        return [
            'linked'           => true,
            'overview'         => $overview,
            'cutis'            => Cuti::where('karyawan_id', $karyawan->id)->latest('id')->limit(30)->get(),
            'izins'            => Izin::where('karyawan_id', $karyawan->id)->latest('id')->limit(30)->get(),
            'lemburs'          => Lembur::where('karyawan_id', $karyawan->id)->latest('id')->limit(30)->get(),
            'pinjamans'        => PengPinjaman::with('pembayaran')->where('karyawan_id', $karyawan->id)->latest('id')->limit(30)->get(),
            'slips'            => Gaji::where('karyawan_id', $karyawan->id)
                ->whereIn('status', ['Approved', 'Paid'])
                ->orderByDesc('periode')
                ->orderByDesc('id')
                ->limit(24)
                ->get(),
            'absensi_logs'     => $absensiLogs,
            'absensi_period'   => $range['start']->format('d M Y') . ' – ' . $range['end']->format('d M Y'),
        ];
    }
}
