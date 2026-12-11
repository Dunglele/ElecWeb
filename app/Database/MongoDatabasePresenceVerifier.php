<?php

declare(strict_types=1);

namespace App\Database;

use MongoDB\BSON\Regex;
use MongoDB\Laravel\Validation\DatabasePresenceVerifier as BaseMongoPresenceVerifier;
use Override;

/**
 * Extends laravel-mongodb's DatabasePresenceVerifier so `exists` and `unique`
 * validation rules work seamlessly for both integer ID fields (`id`, `_id`, `*_id`)
 * and case-insensitive string fields (`email`, `slug`, `mpn`, `code`).
 */
class MongoDatabasePresenceVerifier extends BaseMongoPresenceVerifier
{
    #[Override]
    public function getCount($collection, $column, $value, $excludeId = null, $idColumn = null, array $extra = [])
    {
        $query = $this->table($collection);

        if ($this->isNumericIdentifierQuery($column, $value)) {
            $query->where($column, (int) $value);
        } elseif (is_int($value) || is_float($value) || is_bool($value)) {
            $query->where($column, $value);
        } else {
            $query->where($column, new Regex('^'.preg_quote((string) $value, '/').'$', 'i'));
        }

        if ($excludeId !== null && $excludeId !== 'NULL') {
            $resolvedIdColumn = $idColumn ?: 'id';
            $normalizedExcludeId = $this->normalizeExcludeId($resolvedIdColumn, $excludeId);
            $query->where($resolvedIdColumn, '<>', $normalizedExcludeId);
        }

        foreach ($extra as $key => $extraValue) {
            $this->addWhere($query, $key, $extraValue);
        }

        return $query->count();
    }

    #[Override]
    public function getMultiCount($collection, $column, array $values, array $extra = [])
    {
        if ($values === []) {
            return 0;
        }

        $query = $this->table($collection);

        $allNumericIds = true;
        foreach ($values as $v) {
            if (! $this->isNumericIdentifierQuery($column, $v)) {
                $allNumericIds = false;
                break;
            }
        }

        if ($allNumericIds) {
            $query->whereIn($column, array_map(static fn ($v): int => (int) $v, $values));
        } else {
            $regex = new Regex('^('.implode('|', array_map(static fn ($v): string => preg_quote((string) $v, '/'), $values)).')$', 'i');
            $query->where($column, 'regex', $regex);
        }

        foreach ($extra as $key => $extraValue) {
            $this->addWhere($query, $key, $extraValue);
        }

        return $query->count();
    }

    private function isNumericIdentifierQuery(string $column, mixed $value): bool
    {
        $isIdColumn = $column === 'id' || $column === '_id' || str_ends_with($column, '_id');

        if (! $isIdColumn) {
            return false;
        }

        return is_int($value) || (is_string($value) && $value !== '' && ctype_digit($value));
    }

    private function normalizeExcludeId(string $idColumn, mixed $excludeId): mixed
    {
        if ($this->isNumericIdentifierQuery($idColumn, $excludeId)) {
            return (int) $excludeId;
        }

        return $excludeId;
    }
}
