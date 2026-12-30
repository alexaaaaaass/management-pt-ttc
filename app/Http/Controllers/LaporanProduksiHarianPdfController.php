<?php

namespace App\Http\Controllers;

use App\Filament\Admin\Pages\LaporanProduksiHarianPage;
use App\Services\Production\DailyProductionReportService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class LaporanProduksiHarianPdfController extends Controller
{
    /**
     * @return array<string, mixed>
     */
    protected function resolveData(Request $request): array
    {
        abort_unless(LaporanProduksiHarianPage::canAccess(), 403);

        $startDate = (string) $request->query('start_date', now()->toDateString());
        $endDate = (string) $request->query('end_date', now()->toDateString());
        $station = $request->query('station') ?: null;
        $shift = $request->query('shift') ?: null;
        $spkId = $request->filled('spk_id') ? (int) $request->query('spk_id') : null;

        return app(DailyProductionReportService::class)->getDailyReportData(
            startDate: $startDate,
            endDate: $endDate,
            station: is_string($station) ? $station : null,
            shift: is_string($shift) ? $shift : null,
            spkId: $spkId,
        );
    }

    protected function makeFilename(array $report): string
    {
        $start = $report['period']['start'] ?? now()->toDateString();
        $end = $report['period']['end'] ?? now()->toDateString();
        $range = $start === $end ? $start : "{$start}_sd_{$end}";

        return "Laporan-Produksi-Harian-{$range}.pdf";
    }

    public function preview(Request $request)
    {
        $report = $this->resolveData($request);

        $pdf = Pdf::loadView('pdf.laporan-produksi-harian', [
            'report' => $report,
        ])->setPaper('a4', 'landscape');

        return $pdf->stream($this->makeFilename($report));
    }

    public function download(Request $request)
    {
        $report = $this->resolveData($request);

        $pdf = Pdf::loadView('pdf.laporan-produksi-harian', [
            'report' => $report,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($this->makeFilename($report));
    }
}
