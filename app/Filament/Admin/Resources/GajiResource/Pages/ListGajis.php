<?php

namespace App\Filament\Admin\Resources\GajiResource\Pages;

use App\Filament\Admin\Pages\FinanceHrdSyncPage;
use App\Filament\Admin\Resources\BonusKaryawanResource;
use App\Filament\Admin\Resources\GajiResource;
use App\Filament\Admin\Resources\PotTunjanganResource;
use App\Jobs\GenerateMonthlyPayrollJob;
use App\Models\Gaji;
use App\Models\Karyawan;
use App\Services\Finance\FinanceHrdSyncService;
use App\Services\HR\AttendanceService;
use App\Services\HR\PayrollExcelImportService;
use App\Services\HR\PayrollService;
use App\Support\Filament\PeriodDatePicker;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Support\Facades\Storage;

class ListGajis extends ListRecords
{
    protected static string $resource = GajiResource::class;

    public function getSubheading(): ?string
    {
        return 'Skema Bulanan, Harian & Freelance';
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('importExcel')
                ->label('Import Excel')
                ->icon('heroicon-o-arrow-up-tray')
                ->color('success')
                ->modalHeading('Import Data Payroll dari Excel')
                ->modalDescription('Unggah file Excel laporan penggajian TTC (format resmi bulanan multi-sheet maupun template datar standar).')
                ->form([
                    Forms\Components\FileUpload::make('attachment')
                        ->label('File Excel / CSV Payroll (.xlsx, .xls, .csv)')
                        ->acceptedFileTypes([
                            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                            'application/vnd.ms-excel',
                            'application/octet-stream',
                            'application/zip',
                            'application/x-zip-compressed',
                            'text/csv',
                            'text/plain',
                            'application/csv',
                        ])
                        ->disk('local')
                        ->directory('payroll-imports')
                        ->required()
                        ->helperText('Mendukung .xlsx, .xls, dan .csv (template resmi maupun workbook bulanan TTC).'),

                    Forms\Components\Grid::make(2)
                        ->schema([
                            PeriodDatePicker::make('periode', 'Periode Payroll', defaultToCurrentMonth: false)
                                ->helperText('Kosongkan agar sistem mendeteksi otomatis dari teks judul/laporan di Excel.'),

                            Forms\Components\Select::make('status')
                                ->label('Status Slip Hasil Impor')
                                ->options([
                                    'Draft'    => 'Draft (Rancangan)',
                                    'Approved' => 'Approved (Disetujui)',
                                ])
                                ->default('Draft')
                                ->required(),
                        ]),

                    Forms\Components\Toggle::make('auto_create_karyawan')
                        ->label('Otomatis Daftarkan Karyawan Baru')
                        ->helperText('Jika NIP/Nama karyawan belum terdaftar di master data HRD, sistem akan mendaftarkannya otomatis.')
                        ->default(true),

                    Forms\Components\Toggle::make('sync_kasbon')
                        ->label('Sinkronkan Sheet Kasbon ke Modul Pinjaman Karyawan')
                        ->helperText('Jika file Excel memiliki sheet Kasbon, otomatis mencatat master pinjaman karyawan aktif untuk pelacakan sisa cicilan.')
                        ->default(true),
                ])
                ->action(function (array $data) {
                    $rawAttachment = $data['attachment'] ?? null;
                    $relativePath = is_array($rawAttachment) ? reset($rawAttachment) : $rawAttachment;

                    try {
                        if (! is_string($relativePath) || $relativePath === '' || ! Storage::disk('local')->exists($relativePath)) {
                            throw new \RuntimeException('File upload tidak ditemukan di penyimpanan sementara. Silakan unggah ulang file Excel/CSV.');
                        }

                        $fullPath = Storage::disk('local')->path($relativePath);

                        $service = app(PayrollExcelImportService::class);
                        $result = $service->importFromSpreadsheet($fullPath, [
                            'periode'              => $data['periode'] ?? null,
                            'status'               => $data['status'] ?? 'Draft',
                            'auto_create_karyawan' => (bool) ($data['auto_create_karyawan'] ?? true),
                            'sync_kasbon'          => (bool) ($data['sync_kasbon'] ?? true),
                        ]);

                        $msg = "Berhasil memproses {$result['total_records']} slip gaji ({$result['imported_count']} baru, {$result['updated_count']} diperbarui) untuk periode {$result['periode']}. Total Take Home Pay: Rp " . number_format($result['total_thp'], 0, ',', '.');
                        if ($result['karyawan_created_count'] > 0) {
                            $msg .= " ({$result['karyawan_created_count']} karyawan baru otomatis didaftarkan).";
                        }

                        Notification::make()
                            ->title('Impor Payroll Berhasil!')
                            ->body($msg)
                            ->success()
                            ->duration(10000)
                            ->send();

                        if (! empty($result['errors'])) {
                            Notification::make()
                                ->title('Catatan Impor')
                                ->body(implode("\n", $result['errors']))
                                ->warning()
                                ->send();
                        }
                    } catch (\Throwable $e) {
                        report($e);

                        Notification::make()
                            ->title('Gagal Mengimpor Excel')
                            ->body($e->getMessage())
                            ->danger()
                            ->persistent()
                            ->send();
                    } finally {
                        if (is_string($relativePath) && $relativePath !== '') {
                            Storage::disk('local')->delete($relativePath);
                        }
                    }
                }),

            Actions\ActionGroup::make([
                Actions\Action::make('bonusKaryawan')
                    ->label('Bonus Karyawan')
                    ->icon('heroicon-o-gift')
                    ->color('success')
                    ->url(fn () => BonusKaryawanResource::getUrl('index')),

                Actions\Action::make('potonganTunjangan')
                    ->label('Potongan Tunjangan')
                    ->icon('heroicon-o-scissors')
                    ->color('danger')
                    ->url(fn () => PotTunjanganResource::getUrl('index')),

                Actions\Action::make('openFinanceSync')
                    ->label('Sinkron Finance & NPB')
                    ->icon('heroicon-o-arrows-right-left')
                    ->color('primary')
                    ->url(fn () => FinanceHrdSyncPage::getUrl()),

                Actions\Action::make('cetakRekap')
                    ->label('PDF Rekap Payroll')
                    ->icon('heroicon-o-printer')
                    ->color('info')
                    ->form(fn () => self::payrollPdfForm(includeSkemaAndStatus: true))
                    ->action(function (array $data) {
                        $url = route('hrd.rekap-payroll.preview', self::buildPayrollPdfParams($data));
                        $this->js('window.open(' . json_encode($url) . ", '_blank')");
                    }),

                Actions\Action::make('cetakSlipMassal')
                    ->label('PDF Slip Massal')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->form(fn () => self::payrollPdfForm(includeSkemaAndStatus: true))
                    ->action(function (array $data) {
                        $url = route('hrd.slip-gaji.batch', self::buildPayrollPdfParams($data));
                        $this->js('window.open(' . json_encode($url) . ", '_blank')");
                    }),

                Actions\Action::make('downloadTemplate')
                    ->label('Download Template Excel')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->url(route('hrd.payroll.template'))
                    ->openUrlInNewTab(),
            ])
                ->label('Menu & Cetak')
                ->icon('heroicon-o-ellipsis-horizontal-circle')
                ->color('gray')
                ->button(),

            Actions\Action::make('generate_massal')
                ->label('Generate')
                ->icon('heroicon-o-bolt')
                ->color('info')
                ->form([
                    Forms\Components\Select::make('tipe_gaji')
                        ->label('Skema Karyawan')
                        ->options([
                            'Bulanan'   => 'Bulanan (Tetap / Kontrak)',
                            'Harian'    => 'Harian',
                            'Freelance' => 'Freelance',
                            'ALL'       => 'Semua (Bulanan + Harian + Freelance)',
                        ])
                        ->default('Bulanan')
                        ->required(),

                    PeriodDatePicker::make('periode', 'Periode Payroll')
                        ->live()
                        ->afterStateUpdated(function ($state, callable $set) {
                            $periode = PeriodDatePicker::toPeriod($state);
                            if (is_string($periode) && preg_match('/^(\d{4})-(\d{2})$/', $periode, $m)) {
                                $range = app(AttendanceService::class)->getPeriodDateRange((int) $m[1], (int) $m[2]);
                                $set('tanggal_mulai', $range['start']->toDateString());
                                $set('tanggal_selesai', $range['end']->toDateString());
                            }
                        })
                        ->required(),

                    Forms\Components\DatePicker::make('tanggal_mulai')
                        ->label('Tgl Mulai Hitung Absensi/Lembur')
                        ->default(fn () => app(AttendanceService::class)->getPeriodDateRange(now()->year, now()->month)['start'])
                        ->helperText('Otomatis mengikuti aturan cut-off 26–25 di Pengaturan Payroll')
                        ->required(),

                    Forms\Components\DatePicker::make('tanggal_selesai')
                        ->label('Tgl Selesai Hitung Absensi/Lembur')
                        ->default(fn () => app(AttendanceService::class)->getPeriodDateRange(now()->year, now()->month)['end'])
                        ->required(),

                    Forms\Components\DatePicker::make('tanggal_pembayaran')
                        ->label('Tanggal Pembayaran Default')
                        ->default(now())
                        ->required(),
                ])
                ->action(function (array $data) {
                    $periode = $data['periode'];
                    $tipe = $data['tipe_gaji'];

                    $job = new GenerateMonthlyPayrollJob(
                        periode: $periode,
                        tipeGaji: $tipe,
                        tanggalMulai: (string) $data['tanggal_mulai'],
                        tanggalSelesai: (string) $data['tanggal_selesai'],
                        tanggalPembayaran: (string) $data['tanggal_pembayaran'],
                        requestedByUserId: auth()->id(),
                    );

                    // Di VPS dengan QUEUE_CONNECTION=redis, jalankan di background worker agar tidak memblokir PHP-FPM.
                    if (config('queue.default') !== 'sync') {
                        dispatch($job);

                        Notification::make()
                            ->title('Generate Payroll Dikirim ke Antrean Background')
                            ->body("Pembuatan slip gaji ({$tipe}) periode {$periode} sedang diproses oleh queue worker. Refresh tabel beberapa detik lagi.")
                            ->info()
                            ->send();

                        return;
                    }

                    $count = $job->handle(app(PayrollService::class));

                    Notification::make()
                        ->title('Generate Payroll Selesai')
                        ->body("Berhasil membuat {$count} slip gaji draft ({$tipe}) untuk periode {$periode}.")
                        ->success()
                        ->send();
                }),

            Actions\CreateAction::make()
                ->label('+ Slip Manual'),
        ];
    }

    protected static function payrollPdfForm(bool $includeSkemaAndStatus = true): array
    {
        $schema = [
            Forms\Components\Select::make('mode_filter')
                ->label('Mode Periode')
                ->options([
                    'bulan'   => '1 Periode Bulan',
                    'rentang' => 'Rentang Periode (Dari – Sampai Bulan)',
                    'tanggal' => 'Rentang Tanggal Pembayaran',
                ])
                ->default('bulan')
                ->live()
                ->required(),

            PeriodDatePicker::make('periode', 'Periode')
                ->visible(fn (Forms\Get $get) => $get('mode_filter') === 'bulan')
                ->required(fn (Forms\Get $get) => $get('mode_filter') === 'bulan'),

            Forms\Components\Grid::make(2)
                ->schema([
                    PeriodDatePicker::make('periode_dari', 'Dari Periode')
                        ->visible(fn (Forms\Get $get) => $get('mode_filter') === 'rentang'),
                    PeriodDatePicker::make('periode_sampai', 'Sampai Periode')
                        ->visible(fn (Forms\Get $get) => $get('mode_filter') === 'rentang'),
                ]),

            Forms\Components\Grid::make(2)
                ->schema([
                    Forms\Components\DatePicker::make('tanggal_dari')
                        ->label('Dari Tanggal Bayar')
                        ->default(now()->startOfMonth()->toDateString())
                        ->visible(fn (Forms\Get $get) => $get('mode_filter') === 'tanggal'),
                    Forms\Components\DatePicker::make('tanggal_sampai')
                        ->label('Sampai Tanggal Bayar')
                        ->default(now()->endOfMonth()->toDateString())
                        ->visible(fn (Forms\Get $get) => $get('mode_filter') === 'tanggal'),
                ]),

            Forms\Components\Select::make('departemen_id')
                ->label('Departemen')
                ->options(fn () => ['' => 'Semua Departemen'] + \App\Models\MasterDepartemen::orderBy('nama_departemen')->pluck('nama_departemen', 'id')->toArray())
                ->searchable()
                ->default(''),
        ];

        if ($includeSkemaAndStatus) {
            $schema[] = Forms\Components\Grid::make(2)->schema([
                Forms\Components\Select::make('tipe')
                    ->label('Skema Gaji')
                    ->options([
                        ''          => 'Semua Skema',
                        'Bulanan'   => 'Bulanan',
                        'Harian'    => 'Harian',
                        'Freelance' => 'Freelance',
                    ])
                    ->default(''),
                Forms\Components\Select::make('status')
                    ->label('Status Slip')
                    ->options([
                        ''         => 'Semua Status',
                        'Draft'    => 'Draft',
                        'Approved' => 'Approved',
                        'Paid'     => 'Paid',
                    ])
                    ->default(''),
            ]);
        }

        return $schema;
    }

    protected static function buildPayrollPdfParams(array $data): array
    {
        $mode = $data['mode_filter'] ?? 'bulan';
        $params = [
            'departemen_id' => $data['departemen_id'] ?? null,
            'tipe'          => $data['tipe'] ?? null,
            'status'        => $data['status'] ?? null,
        ];

        if ($mode === 'rentang') {
            $params['periode_dari'] = PeriodDatePicker::toPeriod($data['periode_dari'] ?? null);
            $params['periode_sampai'] = PeriodDatePicker::toPeriod($data['periode_sampai'] ?? null);
        } elseif ($mode === 'tanggal') {
            $params['tanggal_dari'] = $data['tanggal_dari'] ?? null;
            $params['tanggal_sampai'] = $data['tanggal_sampai'] ?? null;
        } else {
            $params['periode'] = PeriodDatePicker::toPeriod($data['periode'] ?? null);
        }

        return array_filter($params, fn ($v) => $v !== null && $v !== '');
    }
}
