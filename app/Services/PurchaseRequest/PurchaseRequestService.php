<?php

namespace App\Services\PurchaseRequest;

use App\Models\PurchaseRequest;
use Carbon\Carbon;

class PurchaseRequestService
{
    public function generateNumber(array &$data): void
    {
        $tanggal = $data['tanggal_pr'] ?? now();

        $date = Carbon::parse($tanggal)->format('Ymd');
        $prefix = "PR-{$date}-";

        $lastNomor = PurchaseRequest::where('nomor_pr', 'like', "{$prefix}%")
            ->orderByDesc('nomor_pr')
            ->value('nomor_pr');

        $nextNumber = 1;
        if ($lastNomor && preg_match('/-(\d+)$/', $lastNomor, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $nextNumber = PurchaseRequest::whereDate('tanggal_pr', $tanggal)->count() + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
            $exists = PurchaseRequest::where('nomor_pr', $candidate)->exists();
            if ($exists) {
                $nextNumber++;
            }
        } while ($exists);

        $data['nomor_pr'] = $candidate;
        $data['status'] = 'deotorisasi';
    }

    /**
     * Generate nomor PR format API (PR/TTC/YYYY/MM/XXX) yang aman dari tabrakan.
     */
    public function generateUniqueApiNumber(?string $tanggal = null): string
    {
        $parsed = $tanggal ? Carbon::parse($tanggal) : now();
        $prefix = 'PR/TTC/' . $parsed->format('Y/m') . '/';

        $lastNomor = PurchaseRequest::where('nomor_pr', 'like', "{$prefix}%")
            ->orderByDesc('nomor_pr')
            ->value('nomor_pr');

        $nextNumber = 1;
        if ($lastNomor && preg_match('/\/(\d+)$/', $lastNomor, $matches)) {
            $nextNumber = ((int) $matches[1]) + 1;
        } else {
            $nextNumber = PurchaseRequest::whereYear('tanggal_pr', $parsed->year)
                ->whereMonth('tanggal_pr', $parsed->month)
                ->count() + 1;
        }

        do {
            $candidate = $prefix . str_pad((string) $nextNumber, 3, '0', STR_PAD_LEFT);
            $exists = PurchaseRequest::where('nomor_pr', $candidate)->exists();
            if ($exists) {
                $nextNumber++;
            }
        } while ($exists);

        return $candidate;
    }
}