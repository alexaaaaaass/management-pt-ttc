<?php

namespace App\Http\Controllers;

use App\Services\Guide\DivisionWorkflowService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PanduanAlurKerjaPdfController extends Controller
{
    public function export(Request $request)
    {
        $service = app(DivisionWorkflowService::class);
        $allDivisions = $service->getDivisions();
        $chain = $service->getEndToEndChain();

        $requested = (string) $request->query('divisi', 'all');
        if ($requested !== 'all' && isset($allDivisions[$requested])) {
            $selectedDivisions = [$allDivisions[$requested]];
            $titleSuffix = $allDivisions[$requested]['short'];
            $filename = 'alur-kerja-divisi-' . $requested . '.pdf';
        } else {
            $selectedDivisions = array_values($allDivisions);
            $titleSuffix = 'Semua Divisi';
            $filename = 'alur-kerja-semua-divisi-pt-ttc.pdf';
        }

        $pdf = Pdf::loadView('pdf.alur-kerja-per-divisi', [
            'chain'     => $chain,
            'divisions' => $selectedDivisions,
            'scope'     => $titleSuffix,
            'printedAt' => now('Asia/Jakarta')->format('d/m/Y H:i') . ' WIB',
        ])->setPaper('a4', 'portrait');

        if ($request->boolean('download')) {
            return $pdf->download($filename);
        }

        return $pdf->stream($filename);
    }
}
