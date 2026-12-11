<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Contracts\Support\Arrayable;
use MongoDB\Laravel\Eloquent\Builder as BaseMongoEloquentBuilder;
use Override;

/**
 * MongoDB Eloquent Builder that normalizes numeric string keys (e.g. from HTTP routes or forms)
 * to native integers whenever the underlying model uses integer primary keys.
 *
 * @template TModel of \MongoDB\Laravel\Eloquent\Model
 *
 * @extends BaseMongoEloquentBuilder<TModel>
 */
class MongoEloquentBuilder extends BaseMongoEloquentBuilder
{
    #[Override]
    public function whereKey($id)
    {
        return parent::whereKey($this->normalizeIntegerKeyValue($id));
    }

    #[Override]
    public function whereKeyNot($id)
    {
        return parent::whereKeyNot($this->normalizeIntegerKeyValue($id));
    }

    private function normalizeIntegerKeyValue(mixed $id): mixed
    {
        if ($this->model->getKeyType() !== 'int') {
            return $id;
        }

        if ($id instanceof Arrayable) {
            $id = $id->toArray();
        }

        if (is_array($id)) {
            return array_map(fn (mixed $item): mixed => $this->castScalarToInt($item), $id);
        }

        return $this->castScalarToInt($id);
    }

    private function castScalarToInt(mixed $value): mixed
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && $value !== '' && ctype_digit($value)) {
            return (int) $value;
        }

        return $value;
    }
}
