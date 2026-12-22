<?php

namespace App\Http\Controllers;

use App\Models\Gaji;
use App\Models\PayrollBorongan;
use App\Models\PengPinjaman;
use App\Services\HR\AttendanceService;
use App\Services\HR\HrRecapService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class HrdPdfController extends Controller
{
    protected function respondPdf($pdf, string $filename, Request $request)
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '-', $filename) ?: 'dokumen-hrd.pdf';

        return $request->boolean('download')
            ? $pdf->download($clean)
            : $pdf->stream($clean);
    }

    protected function preparePdfRuntime(): void
    {
        @set_time_limit(300);
        @ini_set('memory_limit', '512M');
    }

    protected function getLogoBase64(): string
    {
        $path = public_path('images/Logo PT Teknografi.png');
        if (file_exists($path)) {
            return 'data:image/png;base64,' . base64_encode(file_get_contents($path));
        }

        return '';
    }

    protected function authorizeHrdOrFinance(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && $user->hasAnyRole(['super_admin', 'direktur', 'hrd', 'finance']),
            403,
            'Anda tidak memiliki hak akses untuk melihat dokumen HRD/Payroll ini.'
        );
    }

    protected function authorizeSlipGaji(Gaji $gaji): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }

        if ($user->hasAnyRole(['super_admin', 'direktur', 'hrd', 'finance'])) {
            return;
        }

        // Karyawan biasa hanya boleh mengakses slip gajinya sendiri yang sudah Approved / Paid
        $ownKaryawanId = $user->getKaryawanId();
        $isOwner = $ownKaryawanId !== null && (int) $gaji->karyawan_id === (int) $ownKaryawanId;
        $isPublished = in_array($gaji->status, ['Approved', 'Paid'], true);

        abort_unless(
            $isOwner && $isPublished,
            403,
            'Anda hanya dapat melihat slip gaji milik Anda sendiri yang sudah disetujui.'
        );
    }

    protected function authorizePinjaman(PengPinjaman $pengPinjaman): void
    {
        $user = auth()->user();
        if (! $user) {
            abort(403);
        }

        if ($user->hasAnyRole(['super_admin', 'direktur', 'hrd', 'finance'])) {
            return;
        }

        $ownKaryawanId = $user->getKaryawanId();
        abort_unless(
            $ownKaryawanId !== null && (int) $pengPinjaman->karyawan_id === (int) $ownKaryawanId,
            403,
            'Anda hanya dapat mengakses formulir pinjaman milik Anda sendiri.'
        );
    }

    public function previewSlipGaji(Gaji $gaji)
    {
        $this->authorizeSlipGaji($gaji);
        $this->preparePdfRuntime();
        $gaji->load(['karyawan.departemen', 'accountKas']);
        $pdf = Pdf::loadView('pdf.slip-gaji', [
            'logoBase64' => $this->getLogoBase64(),
            'slips'      => collect([$gaji]),
        ])->setPaper('A4', 'portrait');

        return $pdf->stream('Slip-Gaji-' . str_replace('/', '-', $gaji->kode_slip) . '.pdf');
    }

    public function downloadSlipGaji(Gaji $gaji)
    {
        $this->authorizeSlipGaji($gaji);
        $this->preparePdfRuntime();
        $gaji->load(['karyawan.departemen', 'accountKas']);
        $pdf = Pdf::loadView('pdf.slip-gaji', [
            'logoBase64' => $this->getLogoBase64(),
            'slips'      => collect([$gaji]),
        ])->setPaper('A4', 'portrait');

        return $pdf->download('Slip-Gaji-' . str_replace('/', '-', $gaji->kode_slip) . '.pdf');
    }

    public function batchSlipGaji(Request $request)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();
        $recap = app(HrRecapService::class)->getPayrollRecap($request->all());

        $pdf = Pdf::loadView('pdf.slip-gaji', [
            'logoBase64' => $this->getLogoBase64(),
            'slips'      => $recap['rows'],
            'periode'    => $recap['periode'],
        ])->setPaper('A4', 'portrait');

        return $this->respondPdf($pdf, "Slip-Gaji-Massal-{$recap['slug']}.pdf", $request);
    }

    public function previewRekapPayroll(Request $request)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();
        $recap = app(HrRecapService::class)->getPayrollRecap($request->all());

        $pdf = Pdf::loadView('pdf.rekap-payroll', [
            'logoBase64'      => $this->getLogoBase64(),
            'periode'         => $recap['periode'],
            'tipe'            => $recap['tipe'],
            'statusFilter'    => $recap['status'],
            'departemenLabel' => $recap['departemen_label'],
            'rows'            => $recap['rows'],
        ])->setPaper('A4', 'landscape');

        return $this->respondPdf($pdf, "Rekap-Payroll-{$recap['slug']}.pdf", $request);
    }

    public function previewRekapBorongan(Request $request)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();
        $recap = app(HrRecapService::class)->getBoronganRecap($request->all());

        $pdf = Pdf::loadView('pdf.rekap-borongan', [
            'logoBase64' => $this->getLogoBase64(),
            'recap'      => $recap,
        ])->setPaper('A4', 'landscape');

        return $this->respondPdf($pdf, "Rekap-Borongan-{$recap['window']['slug']}.pdf", $request);
    }

    public function previewPayrollBorongan(PayrollBorongan $payrollBorongan)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();
        $payrollBorongan->load(['items.karyawan', 'accountKas']);
        $pdf = Pdf::loadView('pdf.payroll-borongan', [
            'logoBase64' => $this->getLogoBase64(),
            'borongan'   => $payrollBorongan,
        ])->setPaper('A4', 'landscape');

        return $pdf->stream('Payroll-Borongan-' . str_replace('/', '-', $payrollBorongan->kode_bukti) . '.pdf');
    }

    public function downloadPayrollBorongan(PayrollBorongan $payrollBorongan)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();
        $payrollBorongan->load(['items.karyawan', 'accountKas']);
        $pdf = Pdf::loadView('pdf.payroll-borongan', [
            'logoBase64' => $this->getLogoBase64(),
            'borongan'   => $payrollBorongan,
        ])->setPaper('A4', 'landscape');

        return $pdf->download('Payroll-Borongan-' . str_replace('/', '-', $payrollBorongan->kode_bukti) . '.pdf');
    }

    public function previewPinjaman(PengPinjaman $pengPinjaman)
    {
        $this->authorizePinjaman($pengPinjaman);
        $this->preparePdfRuntime();
        $pengPinjaman->load(['karyawan.departemen', 'pembayaran']);
        $pdf = Pdf::loadView('pdf.pinjaman-karyawan', [
            'logoBase64' => $this->getLogoBase64(),
            'mode'       => 'single',
            'pinjaman'   => $pengPinjaman,
        ])->setPaper('A4', 'portrait');

        return $pdf->stream('Form-Pinjaman-' . str_replace('/', '-', $pengPinjaman->nomor_bukti) . '.pdf');
    }

    public function previewRekapPinjaman(Request $request)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();

        $filters = $request->all();
        if (blank($filters['status_approval'] ?? null) && filled($filters['status'] ?? null)) {
            $filters['status_approval'] = $filters['status'];
        }

        $recap = app(HrRecapService::class)->getPinjamanRecap($filters);
        $rows = collect($recap['rows'])->pluck('model');

        $pdf = Pdf::loadView('pdf.pinjaman-karyawan', [
            'logoBase64' => $this->getLogoBase64(),
            'mode'       => 'rekap',
            'recap'      => $recap,
            'rows'       => $rows,
        ])->setPaper('A4', 'landscape');

        return $this->respondPdf($pdf, "Rekap-Pinjaman-{$recap['window']['slug']}.pdf", $request);
    }

    public function previewRekapAbsensi(Request $request)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();
        $tahun = (int) $request->query('tahun', now()->year);
        $bulan = (int) $request->query('bulan', now()->month);
        $deptId = filled($request->query('departemen_id')) ? (int) $request->query('departemen_id') : null;
        $tipe = filled($request->query('tipe_gaji')) ? (string) $request->query('tipe_gaji') : null;
        $mode = (string) $request->query('mode_periode', 'bulan');
        $customStart = $mode === 'tanggal' || filled($request->query('tanggal_dari'))
            ? (string) $request->query('tanggal_dari', '')
            : null;
        $customEnd = $mode === 'tanggal' || filled($request->query('tanggal_sampai'))
            ? (string) $request->query('tanggal_sampai', '')
            : null;

        $recap = app(AttendanceService::class)->getMonthlyRecap(
            $tahun,
            $bulan,
            $deptId,
            $tipe,
            filled($customStart) ? $customStart : null,
            filled($customEnd) ? $customEnd : null
        );

        $pdf = Pdf::loadView('pdf.rekap-absensi', [
            'logoBase64' => $this->getLogoBase64(),
            'recap'      => $recap,
        ])->setPaper('A4', 'landscape');

        return $this->respondPdf($pdf, "Rekap-Absensi-{$recap['periode']}.pdf", $request);
    }

    public function previewRekapCuti(Request $request)
    {
        $this->authorizeHrdOrFinance();
        $this->preparePdfRuntime();

        $filters = $request->all();
        if (filled($request->query('tanggal_dari')) || filled($request->query('tanggal_sampai'))) {
            $filters['mode_periode'] = $filters['mode_periode'] ?? 'tanggal';
        }
        $recap = app(HrRecapService::class)->getCutiRecap($filters);

        $pdf = Pdf::loadView('pdf.rekap-cuti', [
            'logoBase64' => $this->getLogoBase64(),
            'recap'      => $recap,
        ])->setPaper('A4', 'landscape');

        return $this->respondPdf($pdf, "Rekap-Cuti-{$recap['window']['slug']}.pdf", $request);
    }

    public function previewRekapAktivitas(Request $request, string $type)
    {
        $this->authorizeHrdOrFinance();
        abort_unless(
            in_array($type, ['cuti', 'izin', 'lembur', 'pinjaman', 'bonus', 'pot_tunjangan'], true),
            404
        );
        $this->preparePdfRuntime();

        $recap = app(HrRecapService::class)->getAktivitasRecap($type, $request->all());

        $pdf = Pdf::loadView('pdf.rekap-aktivitas', [
            'logoBase64' => $this->getLogoBase64(),
            'recap'      => $recap,
        ])->setPaper('A4', 'landscape');

        return $this->respondPdf($pdf, "Rekap-{$type}-{$recap['window']['slug']}.pdf", $request);
    }

    public function downloadPayrollTemplate()
    {
        $this->authorizeHrdOrFinance();
        $service = app(\App\Services\HR\PayrollExcelImportService::class);
        $spreadsheet = $service->generateTemplateSpreadsheet();
        $fileName = 'Template-Impor-Payroll-TTC.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function downloadBoronganTemplate()
    {
        $this->authorizeHrdOrFinance();
        $service = app(\App\Services\HR\PayrollExcelImportService::class);
        $spreadsheet = $service->generateBoronganTemplateSpreadsheet();
        $fileName = 'Template-Impor-Borongan-TTC.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function exportKaryawanExcel(Request $request)
    {
        $this->authorizeHrdOrFinance();
        $templateOnly = (bool) $request->boolean('template', false);
        $service = app(\App\Services\HR\KaryawanExcelService::class);
        $spreadsheet = $service->exportSpreadsheet($templateOnly);
        $fileName = $templateOnly
            ? 'Template-Impor-Karyawan-TTC.xlsx'
            : 'Data-Karyawan-TTC-' . now()->format('Ymd') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
            $writer->save('php://output');
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }
}
