<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VatProfile extends Model
{
    protected $fillable = [
        'user_id',
        'company_name',
        'tax_code',
        'registered_address',
        'province_code',
        'ward_code',
        'province_name',
        'ward_name',
        'address_dataset_version',
        'invoice_email',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'province_code' => 'string',
            'ward_code' => 'string',
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasTwoLevelCodes(): bool
    {
        return trim((string) $this->province_code) !== '' && trim((string) $this->ward_code) !== '';
    }

    public function formattedRegisteredAddress(): string
    {
        $base = trim((string) $this->registered_address);
        if (! $this->hasTwoLevelCodes()) {
            return $base;
        }

        $suffixParts = array_values(array_filter([
            trim((string) $this->ward_name),
            trim((string) $this->province_name),
        ], static fn (string $v): bool => $v !== ''));

        if ($suffixParts === []) {
            return $base;
        }

        $suffix = implode(', ', $suffixParts);
        if ($base === '') {
            return $suffix;
        }

        // Avoid duplicating ward/province if user already typed them inside registered_address.
        if (str_contains(mb_strtolower($base), mb_strtolower((string) $this->province_name))) {
            return $base;
        }

        return $base.', '.$suffix;
    }
}
