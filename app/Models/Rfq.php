<?php

namespace App\Models;

use App\Enums\RfqStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Rfq extends Model
{
    protected $fillable = [
        'rfq_code',
        'user_id',
        'status',
        'currency',
        'company_or_lab_name',
        'contact_email',
        'contact_phone',
        'customer_notes',
        'admin_notes',
        'quoted_total',
        'valid_until',
        'quoted_by',
        'quoted_at',
        'converted_order_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => RfqStatus::class,
            'quoted_total' => 'decimal:2',
            'valid_until' => 'datetime',
            'quoted_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function quoter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'quoted_by');
    }

    public function convertedOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'converted_order_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(RfqItem::class);
    }
}
