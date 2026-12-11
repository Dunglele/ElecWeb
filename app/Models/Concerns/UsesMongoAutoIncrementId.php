<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Database\MongoEloquentBuilder;
use App\Database\MongoSequence;

/**
 * Provides SQL-compatible auto-incrementing integer primary keys (`_id` aliased as `id`)
 * for MongoDB document models so existing routes, validators, foreign keys, and int type hints
 * continue to work seamlessly on MongoDB Cloud (Atlas).
 */
trait UsesMongoAutoIncrementId
{
    protected $primaryKey = 'id';

    protected $keyType = 'int';

    public $incrementing = false;

    protected static function bootUsesMongoAutoIncrementId(): void
    {
        static::creating(function (self $model): void {
            $existingId = $model->getAttribute('id') ?? $model->getAttribute('_id');

            if ($existingId === null || $existingId === '') {
                $nextId = MongoSequence::next($model->getTable(), $model->getConnectionName());
                $model->setAttribute('id', $nextId);

                return;
            }

            if (is_numeric($existingId)) {
                $intId = (int) $existingId;
                $model->setAttribute('id', $intId);
                MongoSequence::sync($model->getTable(), $intId, $model->getConnectionName());
            }
        });
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     * @return MongoEloquentBuilder<static>
     */
    public function newEloquentBuilder($query): MongoEloquentBuilder
    {
        return new MongoEloquentBuilder($query);
    }

    /**
     * Normalize route model binding values to integer when resolving by primary key.
     */
    public function resolveRouteBinding($value, $field = null)
    {
        $resolvedField = $field ?? $this->getRouteKeyName();

        if (($resolvedField === 'id' || $resolvedField === '_id') && is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }

        return parent::resolveRouteBinding($value, $field);
    }
}
