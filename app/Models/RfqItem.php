<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqItem extends Model
{
    protected $fillable = [
        'rfq_id',
        'product_id',
        'requested_mpn',
        'requested_qty',
        'target_unit_price',
        'quoted_unit_price',
        'lead_time_days',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'requested_qty' => 'integer',
            'target_unit_price' => 'decimal:4',
            'quoted_unit_price' => 'decimal:4',
            'lead_time_days' => 'integer',
        ];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
