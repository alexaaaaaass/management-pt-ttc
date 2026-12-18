<?php

namespace App\Http\Controllers;

use App\Models\InvPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class InvPaymentProofController extends Controller
{
    public function __construct()
    {
        $this->middleware(function (Request $request, $next) {
            $user = auth()->user();
            if (! $user) {
                abort(403);
            }

            if (
                $user->hasAnyRole(['super_admin', 'direktur', 'finance'])
                || $user->can('view_invoice')
                || $user->can('view_inv::payment')
            ) {
                return $next($request);
            }

            abort(403, 'Anda tidak memiliki hak akses untuk melihat bukti pembayaran invoice.');
        });
    }

    protected function resolveFilePath(InvPayment $invPayment): array
    {
        $relative = ltrim(str_replace('\\', '/', trim((string) $invPayment->bukti_pembayaran)), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            abort(404, 'Bukti pembayaran tidak ditemukan.');
        }

        foreach (['public', 'local'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($relative)) {
                return [$disk->path($relative), $relative];
            }
        }

        abort(404, 'File bukti pembayaran tidak ditemukan di server.');
    }

    protected function buildDownloadName(InvPayment $invPayment, string $relative): string
    {
        $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION)) ?: 'bin';
        $invCode = Str::slug((string) ($invPayment->invoice?->kode_invoice ?: 'invoice-' . $invPayment->invoice_id), '-');

        return "Bukti_Pembayaran_{$invCode}_{$invPayment->id}.{$ext}";
    }

    public function show(InvPayment $invPayment): BinaryFileResponse
    {
        [$fullPath, $relative] = $this->resolveFilePath($invPayment);
        $mime = mime_content_type($fullPath) ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'inline; filename="' . $this->buildDownloadName($invPayment, $relative) . '"',
            'Cache-Control'       => 'private, max-age=3600',
        ]);
    }

    public function download(InvPayment $invPayment): BinaryFileResponse
    {
        [$fullPath, $relative] = $this->resolveFilePath($invPayment);

        return response()->download($fullPath, $this->buildDownloadName($invPayment, $relative));
    }
}
