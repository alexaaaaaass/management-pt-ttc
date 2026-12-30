<?php

namespace App\Http\Controllers;

use App\Models\FinishGoodItem;
use App\Models\MasterSpk;
use Barryvdh\DomPDF\Facade\Pdf;

class MasterSpkPdfController extends Controller
{
    protected function loadSpk(MasterSpk $masterSpk): MasterSpk
    {
        $masterSpk->load([
            'salesOrder.customer',
            'salesOrder.orderConfirmation',
            'salesOrder.itemable',
            'pracetaks.mesin',
            'pracetaks.operator',
            'printings',
            'diemakings',
            'finishings',
            'packagings',
            'suratJalans',
            'subcountOutItems.subcountOut.supplier',
            'subcountInItems',
        ]);

        if ($masterSpk->salesOrder?->itemable instanceof FinishGoodItem) {
            $masterSpk->salesOrder->itemable->load([
                'typeItem',
                'satuan',
                'materials.material.satuan',
                'materials.satuan',
                'materials.departemen',
            ]);
        }

        return $masterSpk;
    }

    protected function makeFilename(MasterSpk $spk): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($spk->no_spk ?: 'SPK-' . $spk->id));
        $safe = trim((string) $safe, '-');

        return 'SPK-' . ($safe !== '' ? $safe : $spk->id) . '.pdf';
    }

    public function preview(MasterSpk $masterSpk)
    {
        $spk = $this->loadSpk($masterSpk);

        $pdf = Pdf::loadView('pdf.master-spk', [
            'spk' => $spk,
        ])->setPaper('a4', 'portrait');

        return $pdf->stream($this->makeFilename($spk));
    }

    public function download(MasterSpk $masterSpk)
    {
        $spk = $this->loadSpk($masterSpk);

        $pdf = Pdf::loadView('pdf.master-spk', [
            'spk' => $spk,
        ])->setPaper('a4', 'portrait');

        return $pdf->download($this->makeFilename($spk));
    }
}
