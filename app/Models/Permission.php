<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Permission extends BaseMongoModel
{
    protected $fillable = [
        'name',
        'module',
        'action',
        'display_name',
        'description',
    ];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, null, 'permission_ids', 'role_ids');
    }
}
