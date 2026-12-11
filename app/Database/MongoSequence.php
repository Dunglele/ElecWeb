<?php

declare(strict_types=1);

namespace App\Database;

use Illuminate\Support\Facades\DB;
use MongoDB\Laravel\Connection as MongoLaravelConnection;
use MongoDB\Operation\FindOneAndUpdate;

/**
 * Atomic per-collection integer sequence generator backed by MongoDB `_counters`.
 *
 * Runs outside active multi-document transactions so concurrent inserts never
 * collide with WriteConflict errors on the sequence counter document.
 */
final class MongoSequence
{
    public const COLLECTION = '_counters';

    public static function next(string $sequenceName, ?string $connectionName = null): int
    {
        return self::nextBatch($sequenceName, 1, $connectionName);
    }

    /**
     * Atomically reserve a contiguous range of `$count` integer IDs in a single round-trip
     * and return the first ID in the reserved range.
     */
    public static function nextBatch(string $sequenceName, int $count, ?string $connectionName = null): int
    {
        $qty = max(1, $count);
        $connection = DB::connection($connectionName);

        if (! $connection instanceof MongoLaravelConnection) {
            return (int) (hrtime(true) % 2147483647);
        }

        $collection = $connection->getCollection(self::COLLECTION);

        $doc = $collection->findOneAndUpdate(
            ['_id' => $sequenceName],
            ['$inc' => ['seq' => $qty]],
            [
                'upsert' => true,
                'returnDocument' => FindOneAndUpdate::RETURN_DOCUMENT_AFTER,
            ],
        );

        $end = 1;
        if (is_array($doc)) {
            $end = (int) ($doc['seq'] ?? $qty);
        } elseif (is_object($doc) && isset($doc->seq)) {
            $end = (int) $doc->seq;
        }

        return $end - $qty + 1;
    }

    /**
     * Ensure the counter for a collection is at least the maximum existing integer `_id`.
     */
    public static function sync(string $sequenceName, int $minValue, ?string $connectionName = null): void
    {
        $connection = DB::connection($connectionName);

        if (! $connection instanceof MongoLaravelConnection) {
            return;
        }

        $connection->getCollection(self::COLLECTION)->updateOne(
            ['_id' => $sequenceName],
            ['$max' => ['seq' => $minValue]],
            ['upsert' => true],
        );
    }
}
