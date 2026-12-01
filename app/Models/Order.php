<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    protected $fillable = [
        'order_code',
        'user_id',
        'guest_name',
        'guest_email',
        'guest_phone',
        'status',
        'payment_status',
        'payment_method',
        'shipping_method',
        'esd_packaging',
        'requires_vat_invoice',
        'currency',
        'vat_mode',
        'vat_rate',
        'subtotal_amount',
        'discount_amount',
        'vat_amount',
        'shipping_fee',
        'esd_packaging_fee',
        'grand_total',
        'refunded_amount',
        'coupon_id',
        'coupon_code_snapshot',
        'po_number',
        'po_document_path',
        'po_approved_by',
        'po_approved_at',
        'po_due_date',
        'carrier_name',
        'tracking_number',
        'vat_invoice_path',
        'vat_invoice_is_mock',
        'pricing_snapshot_json',
        'shipping_address_snapshot_json',
        'vat_profile_snapshot_json',
        'customer_notes',
        'internal_notes',
        'idempotency_key',
        'payment_expires_at',
        'paid_at',
        'stock_dispatched_at',
        'shipped_at',
        'delivered_at',
        'cancelled_at',
        'expired_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'esd_packaging' => 'boolean',
            'requires_vat_invoice' => 'boolean',
            'vat_rate' => 'decimal:4',
            'subtotal_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'vat_amount' => 'decimal:2',
            'shipping_fee' => 'decimal:2',
            'esd_packaging_fee' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'refunded_amount' => 'decimal:2',
            'vat_invoice_is_mock' => 'boolean',
            'pricing_snapshot_json' => 'array',
            'shipping_address_snapshot_json' => 'array',
            'vat_profile_snapshot_json' => 'array',
            'po_approved_at' => 'datetime',
            'po_due_date' => 'date',
            'payment_expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'stock_dispatched_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    public function poApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'po_approved_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(StockReservation::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function rmas(): HasMany
    {
        return $this->hasMany(Rma::class);
    }

    public function requiresExternalTrackingNumber(): bool
    {
        return $this->shipping_method !== 'huit_pickup';
    }

    public function remainingRefundableAmount(): string
    {
        $remaining = bcsub((string) $this->grand_total, (string) ($this->refunded_amount ?? '0.00'), 2);

        return bccomp($remaining, '0.00', 2) < 0 ? '0.00' : $remaining;
    }

    public function isFullyRefunded(): bool
    {
        return bccomp((string) ($this->refunded_amount ?? '0.00'), (string) $this->grand_total, 2) >= 0
            && bccomp((string) $this->grand_total, '0.00', 2) > 0;
    }
}
