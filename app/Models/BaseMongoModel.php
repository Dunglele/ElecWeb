<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\UsesMongoAutoIncrementId;
use MongoDB\Laravel\Eloquent\Model as MongoModel;

/**
 * Base Eloquent model backed by MongoDB Cloud (Atlas) with atomic auto-incrementing integer IDs.
 */
abstract class BaseMongoModel extends MongoModel
{
    use UsesMongoAutoIncrementId;

    /**
     * Guard nullable decimal columns against upstream laravel-mongodb calling
     * `fromDecimal(null)` -> `BigDecimal::of('')` which throws MathException.
     */
    protected function fromDecimal($value, $decimals)
    {
        if ($value === null || $value === '') {
            return null;
        }

        return parent::fromDecimal($value, $decimals);
    }
}
