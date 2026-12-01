<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CmsContent extends Model
{
    protected $fillable = [
        'type',
        'slug',
        'title',
        'summary',
        'body',
        'image_path',
        'link_url',
        'status',
        'sort_order',
        'published_at',
        'author_id',
        'metadata_json',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'published_at' => 'datetime',
            'metadata_json' => 'array',
        ];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
