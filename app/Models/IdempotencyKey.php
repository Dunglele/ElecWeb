<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdempotencyKey extends Model
{
    protected $fillable = [
        'scope',
        'actor_type',
        'actor_identifier',
        'key_hash',
        'request_hash',
        'user_id',
        'status',
        'response_code',
        'response_payload',
        'resource_type',
        'resource_id',
        'locked_until',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'response_code' => 'integer',
            'response_payload' => 'array',
            'locked_until' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Authorize caller identity before returning any cached idempotent response
     * to prevent cross-user/cross-cart order leakage.
     */
    public function belongsToActor(string $actorType, string $actorIdentifier, ?int $userId = null): bool
    {
        if ($this->actor_type !== $actorType || $this->actor_identifier !== $actorIdentifier) {
            return false;
        }

        if ($this->user_id !== null && (int) $this->user_id !== (int) $userId) {
            return false;
        }

        return true;
    }
}
