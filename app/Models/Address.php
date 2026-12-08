<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Address extends Model
{
    public const MODEL_LEGACY = 'legacy_3level';

    public const MODEL_VN_2LEVEL = 'vn_2level';

    protected $fillable = [
        'user_id',
        'label',
        'recipient_name',
        'phone',
        'email',
        'province',
        'province_code',
        'district',
        'ward',
        'ward_code',
        'address_dataset_version',
        'address_model',
        'street_address',
        'is_huit_pickup',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'province_code' => 'string',
            'ward_code' => 'string',
            'is_huit_pickup' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isTwoLevel(): bool
    {
        return $this->address_model === self::MODEL_VN_2LEVEL;
    }

    public function isLegacy(): bool
    {
        return ! $this->isTwoLevel();
    }

    /**
     * Format address cleanly:
     * - 2-level (`vn_2level`): street_address, ward, province (omits district)
     * - legacy (`legacy_3level`): street_address, ward, district, province (preserves district untouched)
     */
    public function formattedAddress(): string
    {
        $parts = $this->isTwoLevel()
            ? [$this->street_address, $this->ward, $this->province]
            : [$this->street_address, $this->ward, $this->district, $this->province];

        $clean = array_values(array_filter(
            array_map(static fn (?string $p): string => trim((string) $p), $parts),
            static fn (string $p): bool => $p !== ''
        ));

        return implode(', ', $clean);
    }
}
