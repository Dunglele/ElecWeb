<?php

declare(strict_types=1);

namespace App\Database;

use Closure;
use MongoDB\Driver\Exception\RuntimeException as MongoRuntimeException;
use MongoDB\Laravel\Connection as BaseMongoConnection;
use Override;
use Throwable;

/**
 * MongoDB Atlas / Cloud connection extension:
 * - Supports nested `DB::transaction()` calls by reusing the active MongoDB session transaction.
 * - Falls back gracefully only when connected to a standalone local MongoDB without replica set
 *   (error code 20 / 263), while enforcing real ACID multi-document transactions on MongoDB Atlas.
 */
class MongoConnection extends BaseMongoConnection
{
    #[Override]
    public function transaction(Closure $callback, $attempts = 1, array $options = []): mixed
    {
        if ($this->transactions > 0) {
            return $callback($this);
        }

        try {
            return parent::transaction($callback, $attempts, $options);
        } catch (MongoRuntimeException $e) {
            if ($this->isUnsupportedStandaloneTransactionError($e)) {
                $this->transactions = 0;

                return $callback($this);
            }

            throw $e;
        } catch (Throwable $e) {
            throw $e;
        }
    }

    private function isUnsupportedStandaloneTransactionError(MongoRuntimeException $e): bool
    {
        $code = (int) $e->getCode();
        if (in_array($code, [20, 263], true)) {
            return true;
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'transaction numbers are only allowed on a replica set')
            || str_contains($message, 'transactions are not supported');
    }
}
