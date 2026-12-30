<?php

namespace App\Services\Signature;

use App\Models\DocumentApproval;
use App\Models\DocumentApprovalLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DigitalSignatureService
{
    public const MAX_SIZE_BYTES = 2097152; // 2 MB

    public const PERMISSIONS = [
        'approve_order::confirmation',
        'approve_approval::form',
        'approve_invoice',
        'approve_purchase::request',
        'approve_purchase::order',
        'approve_npb::request',
        'approve_npb::settlement',
    ];

    public function storageRoot(): string
    {
        return storage_path('app/private/signatures');
    }

    public function resolveAbsolutePath(?string $relativePath): ?string
    {
        if (! is_string($relativePath) || trim($relativePath) === '') {
            return null;
        }

        $clean = str_replace('\\', '/', ltrim(trim($relativePath), '/'));
        if (str_contains($clean, '..')) {
            return null;
        }

        $fullPath = $this->storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);

        return is_file($fullPath) ? $fullPath : null;
    }

    public function toDataUri(?string $relativePath): ?string
    {
        $fullPath = $this->resolveAbsolutePath($relativePath);
        if (! $fullPath) {
            return null;
        }

        $binary = @file_get_contents($fullPath);
        if ($binary === false || $binary === '') {
            return null;
        }

        $info = @getimagesizefromstring($binary);
        $mime = is_array($info) && ! empty($info['mime']) ? $info['mime'] : 'image/png';

        return 'data:' . $mime . ';base64,' . base64_encode($binary);
    }

    public function saveFromBase64(User $user, string $dataUrl, ?string $title = null): User
    {
        if (! preg_match('/^data:image\/(png|jpeg|jpg|webp);base64,(.+)$/is', trim($dataUrl), $matches)) {
            throw ValidationException::withMessages([
                'signature' => 'Format gambar tanda tangan tidak valid. Gunakan PNG, JPG, atau WEBP.',
            ]);
        }

        $ext = strtolower($matches[1]) === 'jpeg' ? 'jpg' : strtolower($matches[1]);
        $binary = base64_decode(preg_replace('/\s+/', '', $matches[2]), true);

        return $this->storeValidatedBinary($user, $binary, $ext, $title);
    }

    public function saveFromUploadedFile(User $user, string $storedPath, string $disk = 'local', ?string $title = null): User
    {
        $diskInstance = Storage::disk($disk);
        if (! $diskInstance->exists($storedPath)) {
            throw ValidationException::withMessages([
                'signature' => 'File tanda tangan yang diunggah tidak ditemukan.',
            ]);
        }

        $binary = $diskInstance->get($storedPath);
        $ext = strtolower(pathinfo($storedPath, PATHINFO_EXTENSION) ?: 'png');
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        try {
            return $this->storeValidatedBinary($user, $binary, $ext, $title);
        } finally {
            $diskInstance->delete($storedPath);
        }
    }

    public function updateSignatureTitle(User $user, ?string $title): User
    {
        $cleanTitle = $title !== null ? trim($title) : null;
        $user->signature_title = $cleanTitle !== '' ? mb_substr($cleanTitle, 0, 120) : null;
        $user->save();

        return $user->refresh();
    }

    public function deleteUserSignature(User $user): User
    {
        $this->deleteUserOwnedFile($user->signature_path);

        $user->signature_path = null;
        $user->signature_updated_at = now();
        $user->save();

        return $user->refresh();
    }

    public function canApprove(?User $user, string $permission): bool
    {
        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->can($permission);
    }

    public function approve(
        Model $document,
        User $approver,
        string $permission,
        ?string $note = null,
        string $slot = 'primary',
        bool $requireSignature = false
    ): DocumentApproval {
        if (! $this->canApprove($approver, $permission)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk menyetujui dokumen ini.');
        }

        if ($requireSignature && ! $approver->hasSignature()) {
            throw ValidationException::withMessages([
                'signature' => 'Anda belum mengatur tanda tangan digital. Silakan buat atau unggah TTD di menu Tanda Tangan Saya terlebih dahulu.',
            ]);
        }

        return DB::transaction(function () use ($document, $approver, $note, $slot) {
            $cleanNote = $note !== null ? trim($note) : null;
            $cleanNote = $cleanNote !== '' ? $cleanNote : null;

            $snapshotPath = $this->createSnapshot($approver, $document, $slot);
            $actorTitle = $approver->effective_signature_title;

            $approval = DocumentApproval::updateOrCreate(
                [
                    'approvable_type' => $document->getMorphClass(),
                    'approvable_id'   => $document->getKey(),
                    'slot'            => $slot,
                ],
                [
                    'status'                  => DocumentApproval::STATUS_APPROVED,
                    'approved_by'             => $approver->id,
                    'approved_name'           => $approver->name,
                    'approved_title'          => $actorTitle,
                    'approved_signature_path' => $snapshotPath,
                    'approved_at'             => now(),
                    'approval_note'           => $cleanNote,
                    'revoked_by'              => null,
                    'revoked_at'              => null,
                    'revoke_reason'           => null,
                ]
            );

            DocumentApprovalLog::create([
                'approvable_type' => $document->getMorphClass(),
                'approvable_id'   => $document->getKey(),
                'slot'            => $slot,
                'action'          => DocumentApprovalLog::ACTION_APPROVED,
                'user_id'         => $approver->id,
                'actor_name'      => $approver->name,
                'actor_title'     => $actorTitle,
                'note'            => $cleanNote ?: ($snapshotPath ? 'Disetujui dengan TTD digital.' : 'Disetujui tanpa gambar TTD.'),
                'created_at'      => now(),
            ]);

            if ($document->relationLoaded('digitalApprovals')) {
                $document->load('digitalApprovals');
            }

            return $approval;
        });
    }

    public function revoke(
        Model $document,
        User $actor,
        string $permission,
        ?string $reason = null,
        string $slot = 'primary'
    ): ?DocumentApproval {
        if (! $this->canApprove($actor, $permission)) {
            throw new AuthorizationException('Anda tidak memiliki hak akses untuk membatalkan approval dokumen ini.');
        }

        return DB::transaction(function () use ($document, $actor, $reason, $slot) {
            $approval = DocumentApproval::where('approvable_type', $document->getMorphClass())
                ->where('approvable_id', $document->getKey())
                ->where('slot', $slot)
                ->first();

            if (! $approval) {
                return null;
            }

            $cleanReason = $reason !== null ? trim($reason) : null;
            $cleanReason = $cleanReason !== '' ? $cleanReason : null;

            $approval->update([
                'status'        => DocumentApproval::STATUS_REVOKED,
                'revoked_by'    => $actor->id,
                'revoked_at'    => now(),
                'revoke_reason' => $cleanReason,
            ]);

            DocumentApprovalLog::create([
                'approvable_type' => $document->getMorphClass(),
                'approvable_id'   => $document->getKey(),
                'slot'            => $slot,
                'action'          => DocumentApprovalLog::ACTION_REVOKED,
                'user_id'         => $actor->id,
                'actor_name'      => $actor->name,
                'actor_title'     => $actor->effective_signature_title,
                'note'            => $cleanReason ?: 'Approval dibatalkan.',
                'created_at'      => now(),
            ]);

            if ($document->relationLoaded('digitalApprovals')) {
                $document->load('digitalApprovals');
            }

            return $approval->refresh();
        });
    }

    public function resetOnEdit(
        Model $document,
        ?User $actor = null,
        string $reason = 'Dokumen diubah setelah approval',
        ?string $slot = null
    ): int {
        return DB::transaction(function () use ($document, $actor, $reason, $slot) {
            $query = DocumentApproval::where('approvable_type', $document->getMorphClass())
                ->where('approvable_id', $document->getKey())
                ->where('status', DocumentApproval::STATUS_APPROVED);

            if ($slot !== null) {
                $query->where('slot', $slot);
            }

            $activeApprovals = $query->get();
            if ($activeApprovals->isEmpty()) {
                return 0;
            }

            $resolvedActor = $actor ?? auth()->user();

            foreach ($activeApprovals as $approval) {
                $approval->update([
                    'status'        => DocumentApproval::STATUS_REVOKED,
                    'revoked_by'    => $resolvedActor?->id,
                    'revoked_at'    => now(),
                    'revoke_reason' => $reason,
                ]);

                DocumentApprovalLog::create([
                    'approvable_type' => $document->getMorphClass(),
                    'approvable_id'   => $document->getKey(),
                    'slot'            => $approval->slot,
                    'action'          => DocumentApprovalLog::ACTION_RESET_ON_EDIT,
                    'user_id'         => $resolvedActor?->id,
                    'actor_name'      => $resolvedActor?->name ?: 'Sistem',
                    'actor_title'     => $resolvedActor?->effective_signature_title,
                    'note'            => $reason,
                    'created_at'      => now(),
                ]);
            }

            if ($document->relationLoaded('digitalApprovals')) {
                $document->load('digitalApprovals');
            }

            return $activeApprovals->count();
        });
    }

    protected function storeValidatedBinary(User $user, mixed $binary, string $ext, ?string $title = null): User
    {
        if (! is_string($binary) || $binary === '') {
            throw ValidationException::withMessages([
                'signature' => 'Data tanda tangan kosong atau rusak.',
            ]);
        }

        if (strlen($binary) > self::MAX_SIZE_BYTES) {
            throw ValidationException::withMessages([
                'signature' => 'Ukuran file tanda tangan maksimal 2 MB.',
            ]);
        }

        $info = @getimagesizefromstring($binary);
        $allowedMimes = ['image/png', 'image/jpeg', 'image/webp'];
        if (! is_array($info) || ! in_array($info['mime'] ?? '', $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'signature' => 'File harus berupa gambar valid (PNG, JPG, atau WEBP).',
            ]);
        }

        $extMap = [
            'image/png'  => 'png',
            'image/jpeg' => 'jpg',
            'image/webp' => 'webp',
        ];
        $safeExt = $extMap[$info['mime']] ?? $ext;

        $relativePath = sprintf('users/%d/sig_%s_%s.%s', $user->id, now()->format('YmdHis'), Str::lower(Str::random(6)), $safeExt);
        $targetPath = $this->storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);

        File::ensureDirectoryExists(dirname($targetPath));
        File::put($targetPath, $binary);

        $oldPath = $user->signature_path;

        $user->signature_path = $relativePath;
        if ($title !== null) {
            $cleanTitle = trim($title);
            $user->signature_title = $cleanTitle !== '' ? mb_substr($cleanTitle, 0, 120) : null;
        }
        $user->signature_updated_at = now();
        $user->save();

        if ($oldPath && $oldPath !== $relativePath) {
            $this->deleteUserOwnedFile($oldPath);
        }

        return $user->refresh();
    }

    protected function createSnapshot(User $approver, Model $document, string $slot): ?string
    {
        $sourceFullPath = $this->resolveAbsolutePath($approver->signature_path);
        if (! $sourceFullPath) {
            return null;
        }

        $ext = strtolower(pathinfo($sourceFullPath, PATHINFO_EXTENSION) ?: 'png');
        $docSlug = Str::snake(class_basename($document));
        $slotSlug = Str::slug($slot, '_');

        $relativeSnapshot = sprintf(
            'snapshots/%s_%s_%s_%s_%s.%s',
            $docSlug,
            $document->getKey(),
            $slotSlug,
            now()->format('YmdHis'),
            Str::lower(Str::random(6)),
            $ext
        );

        $destFullPath = $this->storageRoot() . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativeSnapshot);
        File::ensureDirectoryExists(dirname($destFullPath));
        File::copy($sourceFullPath, $destFullPath);

        return $relativeSnapshot;
    }

    protected function deleteUserOwnedFile(?string $relativePath): void
    {
        if (! is_string($relativePath) || ! str_starts_with(ltrim(str_replace('\\', '/', $relativePath), '/'), 'users/')) {
            return;
        }

        $fullPath = $this->resolveAbsolutePath($relativePath);
        if ($fullPath && is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
}
