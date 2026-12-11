<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends BaseMongoModel
{
    protected $fillable = [
        'name',
        'display_name',
        'description',
        'is_system',
    ];

    protected function casts(): array
    {
        return [
            'is_system' => 'boolean',
        ];
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, null, 'role_ids', 'permission_ids');
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, null, 'role_ids', 'user_ids');
    }
}
