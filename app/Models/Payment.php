<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'order_id',
        'gateway',
        'status',
        'amount',
        'currency',
        'idempotency_key',
        'gateway_transaction_id',
        'qr_payload',
        'transfer_reference',
        'signature_verified',
        'is_mock',
        'exception_code',
        'raw_request_json',
        'raw_callback_json',
        'expires_at',
        'paid_at',
        'refunded_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => PaymentStatus::class,
            'amount' => 'decimal:2',
            'signature_verified' => 'boolean',
            'is_mock' => 'boolean',
            'raw_request_json' => 'array',
            'raw_callback_json' => 'array',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
