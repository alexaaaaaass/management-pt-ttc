<?php

namespace App\Http\Controllers;

use App\Models\PoBilling;
use App\Models\PoBillPay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ApProofController extends Controller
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
                || $user->can('view_po::billing')
                || $user->can('view_po::bill::pay')
            ) {
                return $next($request);
            }

            abort(403, 'Anda tidak memiliki hak akses untuk melihat lampiran tagihan atau bukti pembayaran supplier.');
        });
    }

    protected function resolveFilePath(?string $rawPath): array
    {
        $relative = ltrim(str_replace('\\', '/', trim((string) $rawPath)), '/');
        if ($relative === '' || str_contains($relative, '..')) {
            abort(404, 'Lampiran tidak ditemukan.');
        }

        foreach (['public', 'local'] as $diskName) {
            $disk = Storage::disk($diskName);
            if ($disk->exists($relative)) {
                return [$disk->path($relative), $relative];
            }
        }

        abort(404, 'File lampiran tidak ditemukan di server.');
    }

    protected function streamOrDownload(string $fullPath, string $relative, string $prefix, string $code, int $id, bool $download): BinaryFileResponse
    {
        $ext = strtolower(pathinfo($relative, PATHINFO_EXTENSION)) ?: 'bin';
        $slug = Str::slug($code ?: (string) $id, '-');
        $filename = "{$prefix}_{$slug}_{$id}.{$ext}";

        if ($download) {
            return response()->download($fullPath, $filename);
        }

        $mime = mime_content_type($fullPath) ?: 'application/octet-stream';

        return response()->file($fullPath, [
            'Content-Type'        => $mime,
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control'       => 'private, max-age=3600',
        ]);
    }

    public function showBillingProof(PoBilling $poBilling, string $type): BinaryFileResponse
    {
        $rawPath = match ($type) {
            'tagihan' => $poBilling->bukti_tagihan,
            'dp'      => $poBilling->bukti_dp,
            default   => abort(404),
        };
        [$fullPath, $relative] = $this->resolveFilePath($rawPath);
        $prefix = $type === 'dp' ? 'Bukti_DP_Tagihan' : 'Invoice_Vendor';

        return $this->streamOrDownload($fullPath, $relative, $prefix, (string) $poBilling->kode_tagihan, $poBilling->id, false);
    }

    public function downloadBillingProof(PoBilling $poBilling, string $type): BinaryFileResponse
    {
        $rawPath = match ($type) {
            'tagihan' => $poBilling->bukti_tagihan,
            'dp'      => $poBilling->bukti_dp,
            default   => abort(404),
        };
        [$fullPath, $relative] = $this->resolveFilePath($rawPath);
        $prefix = $type === 'dp' ? 'Bukti_DP_Tagihan' : 'Invoice_Vendor';

        return $this->streamOrDownload($fullPath, $relative, $prefix, (string) $poBilling->kode_tagihan, $poBilling->id, true);
    }

    public function showPaymentProof(PoBillPay $poBillPay): BinaryFileResponse
    {
        [$fullPath, $relative] = $this->resolveFilePath($poBillPay->bukti_pembayaran);

        return $this->streamOrDownload($fullPath, $relative, 'Bukti_Bayar_Supplier', (string) $poBillPay->kode_pembayaran, $poBillPay->id, false);
    }

    public function downloadPaymentProof(PoBillPay $poBillPay): BinaryFileResponse
    {
        [$fullPath, $relative] = $this->resolveFilePath($poBillPay->bukti_pembayaran);

        return $this->streamOrDownload($fullPath, $relative, 'Bukti_Bayar_Supplier', (string) $poBillPay->kode_pembayaran, $poBillPay->id, true);
    }
}
