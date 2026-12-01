<?php

namespace App\Services\Checkout;

use App\Models\IdempotencyKey;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Throwable;

class IdempotencyService
{
    /**
     * Execute an operation guarded by subject-bound, transaction-atomic idempotency per ADR-0002.
     *
     * Atomicity guarantee:
     * - The `idempotency_keys` row is created/locked and marked `completed` (with `response_code`,
     *   `response_payload`, `resource_type`, `resource_id`) INSIDE THE EXACT SAME DB::transaction
     *   as `$operation()`. If the transaction fails or rolls back, BOTH the business side-effect
     *   AND the key completion roll back together, allowing safe retry with the same key.
     *
     * @param  array<string, mixed>  $canonicalPayload
     * @param  callable(): array{response_code: int, payload: array<string, mixed>, resource_type?: ?string, resource_id?: ?int}  $operation
     * @return array{replayed: bool, response_code: int, payload: array<string, mixed>, record: IdempotencyKey}
     */
    public function execute(
        string $scope,
        string $actorType,
        string $actorIdentifier,
        ?int $userId,
        string $rawKey,
        array $canonicalPayload,
        callable $operation,
        int $ttlMinutes = 1440,
    ): array {
        $keyHash = hash('sha256', $rawKey);
        $requestHash = hash('sha256', (string) json_encode($canonicalPayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        return DB::transaction(function () use (
            $scope,
            $actorType,
            $actorIdentifier,
            $userId,
            $keyHash,
            $requestHash,
            $operation,
            $ttlMinutes
        ): array {
            $existing = IdempotencyKey::query()
                ->where('scope', $scope)
                ->where('actor_type', $actorType)
                ->where('actor_identifier', $actorIdentifier)
                ->where('key_hash', $keyHash)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return $this->resolveExisting($existing, $actorType, $actorIdentifier, $userId, $requestHash);
            }

            try {
                $record = IdempotencyKey::create([
                    'scope' => $scope,
                    'actor_type' => $actorType,
                    'actor_identifier' => $actorIdentifier,
                    'key_hash' => $keyHash,
                    'request_hash' => $requestHash,
                    'user_id' => $userId,
                    'status' => 'in_progress',
                    'locked_until' => now()->addMinutes(2),
                    'expires_at' => now()->addMinutes($ttlMinutes),
                ]);
            } catch (UniqueConstraintViolationException) {
                $concurrent = IdempotencyKey::query()
                    ->where('scope', $scope)
                    ->where('actor_type', $actorType)
                    ->where('actor_identifier', $actorIdentifier)
                    ->where('key_hash', $keyHash)
                    ->lockForUpdate()
                    ->firstOrFail();

                return $this->resolveExisting($concurrent, $actorType, $actorIdentifier, $userId, $requestHash);
            }

            $result = $operation();

            $record->forceFill([
                'status' => 'completed',
                'response_code' => (int) ($result['response_code'] ?? 200),
                'response_payload' => $result['payload'] ?? [],
                'resource_type' => $result['resource_type'] ?? null,
                'resource_id' => $result['resource_id'] ?? null,
                'locked_until' => null,
            ])->save();

            return [
                'replayed' => false,
                'response_code' => (int) $record->response_code,
                'payload' => (array) $record->response_payload,
                'record' => $record,
            ];
        });
    }

    /**
     * Find a completed idempotency record owned by the caller (used before cart-empty checks
     * when replaying a valid checkout request whose cart has already been converted).
     */
    public function findCompletedForActor(
        string $scope,
        string $actorType,
        string $actorIdentifier,
        ?int $userId,
        string $rawKey,
    ): ?IdempotencyKey {
        $record = IdempotencyKey::query()
            ->where('scope', $scope)
            ->where('actor_type', $actorType)
            ->where('actor_identifier', $actorIdentifier)
            ->where('key_hash', hash('sha256', $rawKey))
            ->where('status', 'completed')
            ->first();

        if ($record && ! $record->belongsToActor($actorType, $actorIdentifier, $userId)) {
            return null;
        }

        return $record;
    }

    /**
     * @return array{replayed: bool, response_code: int, payload: array<string, mixed>, record: IdempotencyKey}
     */
    private function resolveExisting(
        IdempotencyKey $record,
        string $actorType,
        string $actorIdentifier,
        ?int $userId,
        string $requestHash,
    ): array {
        if (! $record->belongsToActor($actorType, $actorIdentifier, $userId)) {
            throw new IdempotencyConflictException('Không có quyền truy cập bản ghi idempotency của chủ thể khác.');
        }

        if (! hash_equals($record->request_hash, $requestHash)) {
            throw new IdempotencyConflictException('Idempotency key đã được sử dụng cho một payload khác.');
        }

        if ($record->status === 'completed') {
            return [
                'replayed' => true,
                'response_code' => (int) ($record->response_code ?? 200),
                'payload' => (array) ($record->response_payload ?? []),
                'record' => $record,
            ];
        }

        throw new IdempotencyConflictException('Yêu cầu với khóa idempotency này đang được xử lý; vui lòng thử lại sau giây lát.');
    }
}
