<?php

namespace App\Support\Filament;

use App\Filament\Admin\Pages\MySignaturePage;
use App\Models\User;
use Filament\Forms\Components\Placeholder;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\HtmlString;

class DigitalApprovalUi
{
    /**
     * Komponen Placeholder untuk pratinjau TTD approver di dalam modal konfirmasi Approve.
     */
    public static function signaturePreviewPlaceholder(string $label = 'Tanda Tangan yang Akan Dipasang'): Placeholder
    {
        return Placeholder::make('digital_signature_preview')
            ->label($label)
            ->content(function (): HtmlString {
                /** @var User|null $user */
                $user = auth()->user()?->fresh();
                $routeName = MySignaturePage::getRouteName();
                $mySigUrl = Route::has($routeName)
                    ? MySignaturePage::getUrl()
                    : url('/admin/tanda-tangan-saya');

                if ($user && $user->hasSignature() && $user->signature_data_uri) {
                    $titleHtml = $user->effective_signature_title
                        ? '<div style="font-size: 11px; color: #475569; margin-top: 2px;">' . e($user->effective_signature_title) . '</div>'
                        : '';

                    return new HtmlString(
                        '<div style="border: 1px solid #cbd5e1; border-radius: 10px; background: #ffffff; color: #0f172a; padding: 12px 14px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px;">'
                        . '<div>'
                        . '<div style="font-size: 12.5px; font-weight: 600; color: #0f172a;">' . e($user->name) . '</div>'
                        . $titleHtml
                        . '<div style="font-size: 11px; color: #047857; margin-top: 4px; font-weight: 600;">TTD digital aktif: otomatis tercetak di PDF dokumen ini.</div>'
                        . '</div>'
                        . '<div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 6px 12px;">'
                        . '<img src="' . $user->signature_data_uri . '" alt="TTD ' . e($user->name) . '" style="max-height: 44px; max-width: 150px; width: auto; height: auto; display: block;" />'
                        . '</div>'
                        . '</div>'
                    );
                }

                return new HtmlString(
                    '<div style="border: 1px solid rgba(146,64,14,0.3); border-radius: 10px; background: #fffbeb; color: #92400e; padding: 10px 14px; font-size: 12px; line-height: 1.45;">'
                    . '<div style="font-weight: 600;">Tanda tangan digital belum diatur pada akun Anda.</div>'
                    . '<div style="margin-top: 3px;">Dokumen tetap dapat disetujui (nama terang &amp; waktu approval tercetak di PDF), atau atur gambar TTD dulu di '
                    . '<a href="' . e($mySigUrl) . '" target="_blank" style="color: #1d4ed8; font-weight: 600; text-decoration: underline;">Tanda Tangan Saya</a>.</div>'
                    . '</div>'
                );
            });
    }

    /**
     * Kolom badge standar status approval digital untuk tabel Resource Filament.
     */
    public static function approvalBadgeColumn(string $slot = 'primary', string $label = 'Approval'): TextColumn
    {
        return TextColumn::make("digital_approval_{$slot}")
            ->label($label)
            ->badge()
            ->getStateUsing(function (Model $record) use ($slot): string {
                if (! method_exists($record, 'getDigitalApproval')) {
                    return 'Menunggu ACC';
                }

                $approval = $record->getDigitalApproval($slot);
                if (! $approval || ! $approval->isApproved()) {
                    return 'Menunggu ACC';
                }

                return 'ACC · ' . ($approval->approved_name ?: 'Approved');
            })
            ->color(function (Model $record) use ($slot): string {
                return method_exists($record, 'isDigitallyApproved') && $record->isDigitallyApproved($slot)
                    ? 'success'
                    : 'gray';
            })
            ->tooltip(function (Model $record) use ($slot): ?string {
                if (! method_exists($record, 'getDigitalApproval')) {
                    return null;
                }

                $approval = $record->getDigitalApproval($slot);
                if (! $approval || ! $approval->isApproved()) {
                    return 'Belum disetujui secara digital';
                }

                $when = $approval->approved_at?->format('d/m/Y H:i') ?? '-';
                $hasImg = filled($approval->approved_signature_path) ? 'dengan gambar TTD' : 'tanpa gambar TTD';

                return "Disetujui {$approval->approved_name} pada {$when} ({$hasImg})";
            });
    }
}
