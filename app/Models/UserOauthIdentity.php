<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserOauthIdentity extends Model
{
    protected $fillable = [
        'user_id',
        'provider',
        'project_id',
        'provider_uid',
        'provider_subject',
        'email',
        'email_verified',
        'display_name',
        'avatar_url',
        'linked_at',
        'last_login_at',
    ];

    protected function casts(): array
    {
        return [
            'email_verified' => 'boolean',
            'linked_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
