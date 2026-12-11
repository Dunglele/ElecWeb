<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute as EloquentAttribute;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use MongoDB\BSON\Binary;

class MediaAsset extends BaseMongoModel
{
    protected $fillable = [
        'provider',
        'scope',
        'public_id',
        'asset_id',
        'version',
        'secure_url',
        'width',
        'height',
        'bytes',
        'format',
        'mime_type',
        'sha256',
        'idempotency_key',
        'uploaded_by',
        'metadata_json',
        'binary_data',
    ];

    protected $hidden = [
        'binary_data',
    ];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'bytes' => 'integer',
            'metadata_json' => 'array',
        ];
    }

    protected function binaryData(): EloquentAttribute
    {
        return EloquentAttribute::make(
            get: static function (mixed $value): ?string {
                if ($value instanceof Binary) {
                    return $value->getData();
                }

                return is_string($value) ? $value : null;
            },
            set: static function (mixed $value): mixed {
                if ($value instanceof Binary || $value === null || $value === '') {
                    return $value;
                }

                return new Binary((string) $value, Binary::TYPE_GENERIC);
            },
        );
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
