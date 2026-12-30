<?php

namespace App\Models;

use App\Services\Signature\DigitalSignatureService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DocumentApproval extends Model
{
    public const STATUS_APPROVED = 'APPROVED';
    public const STATUS_REVOKED = 'REVOKED';

    protected $fillable = [
        'approvable_type',
        'approvable_id',
        'slot',
        'status',
        'approved_by',
        'approved_name',
        'approved_title',
        'approved_signature_path',
        'approved_at',
        'approval_note',
        'revoked_by',
        'revoked_at',
        'revoke_reason',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
        'revoked_at'  => 'datetime',
    ];

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by');
    }

    public function isApproved(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_APPROVED;
    }

    public function getSignatureDataUriAttribute(): ?string
    {
        if (! $this->isApproved()) {
            return null;
        }

        return app(DigitalSignatureService::class)->toDataUri($this->approved_signature_path);
    }
}
