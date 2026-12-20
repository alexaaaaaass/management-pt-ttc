<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class InvoiceLog extends Model
{
    public const ACTION_CREATED = 'CREATED';
    public const ACTION_UPDATED = 'UPDATED';
    public const ACTION_PPN_TOGGLED = 'PPN_TOGGLED';
    public const ACTION_APPROVED = 'APPROVED';
    public const ACTION_APPROVAL_REVOKED = 'APPROVAL_REVOKED';
    public const ACTION_PAYMENT_RECORDED = 'PAYMENT_RECORDED';
    public const ACTION_PAYMENT_UPDATED = 'PAYMENT_UPDATED';
    public const ACTION_PAYMENT_DELETED = 'PAYMENT_DELETED';
    public const ACTION_PAID = 'PAID';

    public $timestamps = false;

    protected $fillable = [
        'invoice_id',
        'user_id',
        'actor_name',
        'action',
        'title',
        'description',
        'meta',
        'created_at',
    ];

    protected $casts = [
        'meta'       => 'array',
        'created_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function record(
        Invoice $invoice,
        string $action,
        string $title,
        ?string $description = null,
        ?User $actor = null,
        ?array $meta = null,
        ?string $actorNameFallback = null
    ): ?self {
        if (! $invoice->exists || ! \App\Support\AppCache::hasTable('invoice_logs')) {
            return null;
        }

        $resolvedActor = $actor ?? auth()->user();
        $actorName = trim((string) ($resolvedActor?->name ?: ($actorNameFallback ?: 'Sistem')));

        return static::create([
            'invoice_id'  => $invoice->id,
            'user_id'     => $resolvedActor?->id,
            'actor_name'  => $actorName !== '' ? $actorName : 'Sistem',
            'action'      => $action,
            'title'       => $title,
            'description' => $description,
            'meta'        => $meta,
            'created_at'  => now(),
        ]);
    }
}
