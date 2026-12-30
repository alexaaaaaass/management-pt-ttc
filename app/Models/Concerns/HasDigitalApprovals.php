<?php

namespace App\Models\Concerns;

use App\Models\DocumentApproval;
use App\Models\DocumentApprovalLog;
use App\Services\Signature\DigitalSignatureService;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait HasDigitalApprovals
{
    public function digitalApprovals(): MorphMany
    {
        return $this->morphMany(DocumentApproval::class, 'approvable');
    }

    public function digitalApprovalLogs(): MorphMany
    {
        return $this->morphMany(DocumentApprovalLog::class, 'approvable')
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function getDigitalApproval(string $slot = 'primary'): ?DocumentApproval
    {
        if ($this->relationLoaded('digitalApprovals')) {
            return $this->digitalApprovals->firstWhere('slot', $slot);
        }

        return $this->digitalApprovals()->where('slot', $slot)->first();
    }

    public function isDigitallyApproved(string $slot = 'primary'): bool
    {
        $approval = $this->getDigitalApproval($slot);

        return $approval !== null && $approval->isApproved();
    }

    /**
     * Ambil payload siap render untuk partial PDF tanda tangan digital.
     *
     * @return array{approved: bool, signature_data_uri: ?string, name: ?string, title: ?string, approved_at: ?\Illuminate\Support\Carbon}
     */
    public function getDigitalSignatureRenderData(string $slot = 'primary'): array
    {
        $approval = $this->getDigitalApproval($slot);

        if (! $approval || ! $approval->isApproved()) {
            return [
                'approved'           => false,
                'signature_data_uri' => null,
                'name'               => null,
                'title'              => null,
                'approved_at'        => null,
            ];
        }

        return [
            'approved'           => true,
            'signature_data_uri' => app(DigitalSignatureService::class)->toDataUri($approval->approved_signature_path),
            'name'               => $approval->approved_name,
            'title'              => $approval->approved_title,
            'approved_at'        => $approval->approved_at,
        ];
    }
}
