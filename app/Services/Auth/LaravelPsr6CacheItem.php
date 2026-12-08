<?php

declare(strict_types=1);

namespace App\Services\Auth;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use Psr\Cache\CacheItemInterface;

final class LaravelPsr6CacheItem implements CacheItemInterface
{
    private ?DateTimeImmutable $expiration = null;

    public function __construct(
        private readonly string $key,
        private mixed $value,
        private readonly bool $isHit,
    ) {}

    public function getKey(): string
    {
        return $this->key;
    }

    public function get(): mixed
    {
        return $this->value;
    }

    public function isHit(): bool
    {
        return $this->isHit;
    }

    public function set(mixed $value): static
    {
        $this->value = $value;

        return $this;
    }

    public function expiresAt(?DateTimeInterface $expiration): static
    {
        if ($expiration === null) {
            $this->expiration = null;
        } elseif ($expiration instanceof DateTimeImmutable) {
            $this->expiration = $expiration;
        } else {
            $this->expiration = DateTimeImmutable::createFromInterface($expiration);
        }

        return $this;
    }

    public function expiresAfter(int|DateInterval|null $time): static
    {
        if ($time === null) {
            $this->expiration = null;
        } elseif (is_int($time)) {
            $this->expiration = (new DateTimeImmutable)->modify("+{$time} seconds");
        } else {
            $this->expiration = (new DateTimeImmutable)->add($time);
        }

        return $this;
    }

    public function getExpiration(): ?DateTimeImmutable
    {
        return $this->expiration;
    }
}
