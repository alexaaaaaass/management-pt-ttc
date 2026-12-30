<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DocumentApprovalLog extends Model
{
    public const ACTION_APPROVED = 'APPROVED';
    public const ACTION_REVOKED = 'REVOKED';
    public const ACTION_RESET_ON_EDIT = 'RESET_ON_EDIT';

    public $timestamps = false;

    protected $fillable = [
        'approvable_type',
        'approvable_id',
        'slot',
        'action',
        'user_id',
        'actor_name',
        'actor_title',
        'note',
        'created_at',
    ];

    protected $casts = [
        'created_at' => 'datetime',
    ];

    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
