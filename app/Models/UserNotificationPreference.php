<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserNotificationPreference extends Model
{
    protected $fillable = [
        'user_id',
        'email_order_updates',
        'email_stock_alerts',
        'email_rfq_updates',
        'email_rma_updates',
        'email_promotions',
        'preferred_locale',
        'preferred_currency',
        'preferred_vat_mode',
    ];

    protected function casts(): array
    {
        return [
            'email_order_updates' => 'boolean',
            'email_stock_alerts' => 'boolean',
            'email_rfq_updates' => 'boolean',
            'email_rma_updates' => 'boolean',
            'email_promotions' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
