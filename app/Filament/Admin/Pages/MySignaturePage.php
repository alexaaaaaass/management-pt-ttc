<?php

namespace App\Filament\Admin\Pages;

use App\Services\Signature\DigitalSignatureService;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class MySignaturePage extends Page
{
    use WithFileUploads;

    protected static ?string $navigationIcon = 'heroicon-o-pencil-square';
    protected static ?string $navigationGroup = 'Portal Karyawan';
    protected static ?string $navigationLabel = 'Tanda Tangan Saya';
    protected static ?string $title = 'Tanda Tangan Digital Saya';
    protected static ?string $slug = 'tanda-tangan-saya';
    protected static ?int $navigationSort = 4;

    protected static string $view = 'filament.admin.pages.my-signature-page';

    public string $inputMode = 'canvas';
    public string $signatureTitle = '';
    public ?string $canvasDataUrl = null;
    public mixed $uploadedSignature = null;

    public static function canAccess(): bool
    {
        return auth()->check();
    }

    public function getSubheading(): ?string
    {
        return 'Atur tanda tangan digital dan jabatan yang otomatis terpasang pada PDF dokumen saat Anda melakukan approval.';
    }

    public function mount(): void
    {
        $user = auth()->user();
        $this->signatureTitle = (string) ($user?->signature_title ?? $user?->effective_signature_title ?? '');
    }

    public function setInputMode(string $mode): void
    {
        $this->inputMode = in_array($mode, ['canvas', 'upload'], true) ? $mode : 'canvas';
    }

    public function saveCanvasSignature(?string $dataUrl = null): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $payload = $dataUrl ?: $this->canvasDataUrl;
        if (! is_string($payload) || trim($payload) === '') {
            Notification::make()
                ->title('Kanvas masih kosong')
                ->body('Silakan buat coretan tanda tangan terlebih dahulu sebelum menyimpan.')
                ->warning()
                ->send();

            return;
        }

        try {
            app(DigitalSignatureService::class)->saveFromBase64($user, $payload, $this->signatureTitle);
            $this->canvasDataUrl = null;

            Notification::make()
                ->title('Tanda tangan digital berhasil disimpan')
                ->body('TTD Anda kini otomatis digunakan saat menyetujui dokumen PDF.')
                ->success()
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Gagal menyimpan tanda tangan')
                ->body(collect($e->errors())->flatten()->first() ?: 'Data tanda tangan tidak valid.')
                ->danger()
                ->send();
        }
    }

    public function saveUploadedSignature(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        if (! $this->uploadedSignature instanceof TemporaryUploadedFile) {
            Notification::make()
                ->title('File belum dipilih')
                ->body('Pilih gambar PNG, JPG, atau WEBP maksimal 2 MB terlebih dahulu.')
                ->warning()
                ->send();

            return;
        }

        $this->validate([
            'uploadedSignature' => ['required', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'signatureTitle'    => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $storedTemp = $this->uploadedSignature->store('tmp-signatures', 'local');
            app(DigitalSignatureService::class)->saveFromUploadedFile($user, $storedTemp, 'local', $this->signatureTitle);
            $this->uploadedSignature = null;

            Notification::make()
                ->title('Gambar tanda tangan berhasil disimpan')
                ->body('File disimpan di penyimpanan privat dan siap dipakai pada approval dokumen.')
                ->success()
                ->send();
        } catch (ValidationException $e) {
            Notification::make()
                ->title('Gagal menyimpan tanda tangan')
                ->body(collect($e->errors())->flatten()->first() ?: 'File gambar tidak valid.')
                ->danger()
                ->send();
        }
    }

    public function saveTitleOnly(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        $this->validate([
            'signatureTitle' => ['nullable', 'string', 'max:120'],
        ]);

        app(DigitalSignatureService::class)->updateSignatureTitle($user, $this->signatureTitle);

        Notification::make()
            ->title('Jabatan dokumen diperbarui')
            ->success()
            ->send();
    }

    public function deleteSignature(): void
    {
        $user = auth()->user();
        if (! $user) {
            return;
        }

        app(DigitalSignatureService::class)->deleteUserSignature($user);

        Notification::make()
            ->title('Tanda tangan digital dihapus')
            ->body('Dokumen historis yang sudah Anda setujui sebelumnya tetap menyimpan salinan TTD lama.')
            ->warning()
            ->send();
    }

    public function getPageStateProperty(): array
    {
        $user = auth()->user()?->fresh();
        $svc = app(DigitalSignatureService::class);

        $permLabels = [
            'approve_order::confirmation' => 'Order Confirmation',
            'approve_approval::form'      => 'Approval Form',
            'approve_invoice'             => 'Invoice',
            'approve_purchase::request'   => 'Purchase Request',
            'approve_purchase::order'     => 'Purchase Order',
            'approve_npb::request'        => 'NPB Request',
            'approve_npb::settlement'     => 'LPJ Settlement NPB',
        ];

        $grantedDocs = [];
        foreach ($permLabels as $perm => $label) {
            if ($svc->canApprove($user, $perm)) {
                $grantedDocs[] = $label;
            }
        }

        return [
            'name'            => $user?->name ?? '-',
            'title'           => trim($this->signatureTitle) !== '' ? trim($this->signatureTitle) : ($user?->effective_signature_title ?? ''),
            'has_signature'   => (bool) $user?->hasSignature(),
            'data_uri'        => $user?->signature_data_uri,
            'updated_at'      => $user?->signature_updated_at?->format('d M Y, H:i'),
            'granted_docs'    => $grantedDocs,
        ];
    }
}
