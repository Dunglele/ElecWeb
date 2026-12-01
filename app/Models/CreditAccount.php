<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditAccount extends Model
{
    protected $fillable = [
        'user_id',
        'status',
        'credit_limit',
        'credit_used',
        'payment_terms_days',
        'approved_by',
        'approved_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:2',
            'credit_used' => 'decimal:2',
            'payment_terms_days' => 'integer',
            'approved_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(PoCreditTransaction::class);
    }

    public function availableCredit(): string
    {
        $diff = bcsub((string) $this->credit_limit, (string) $this->credit_used, 2);

        return bccomp($diff, '0.00', 2) < 0 ? '0.00' : $diff;
    }
}
