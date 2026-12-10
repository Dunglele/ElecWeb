<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MediaAsset extends Model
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

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
