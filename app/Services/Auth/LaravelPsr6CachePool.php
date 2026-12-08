<?php

declare(strict_types=1);

namespace App\Services\Auth;

use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Lightweight PSR-6 CacheItemPool adapter backed by Laravel's Cache repository
 * so `kreait/firebase-tokens` / `kreait/firebase-php` can persist Google X.509 certificates
 * in the configured Laravel cache store across HTTP requests.
 */
final class LaravelPsr6CachePool implements CacheItemPoolInterface
{
    /** @var array<string, CacheItemInterface> */
    private array $deferred = [];

    public function __construct(
        private readonly CacheRepository $store,
        private readonly string $prefix = 'firebase_psr6:',
    ) {}

    public function getItem(string $key): CacheItemInterface
    {
        $prefixed = $this->prefixedKey($key);
        $sentinel = new \stdClass;
        $value = $this->store->get($prefixed, $sentinel);

        if ($value === $sentinel) {
            return new LaravelPsr6CacheItem($key, null, false);
        }

        return new LaravelPsr6CacheItem($key, $value, true);
    }

    /**
     * @param  string[]  $keys
     * @return iterable<string, CacheItemInterface>
     */
    public function getItems(array $keys = []): iterable
    {
        $items = [];
        foreach ($keys as $key) {
            $items[$key] = $this->getItem($key);
        }

        return $items;
    }

    public function hasItem(string $key): bool
    {
        return $this->store->has($this->prefixedKey($key));
    }

    public function clear(): bool
    {
        $this->deferred = [];

        return true;
    }

    public function deleteItem(string $key): bool
    {
        unset($this->deferred[$key]);

        return $this->store->forget($this->prefixedKey($key));
    }

    /**
     * @param  string[]  $keys
     */
    public function deleteItems(array $keys): bool
    {
        $ok = true;
        foreach ($keys as $key) {
            $ok = $this->deleteItem($key) && $ok;
        }

        return $ok;
    }

    public function save(CacheItemInterface $item): bool
    {
        $prefixed = $this->prefixedKey($item->getKey());
        $expiresAt = $item instanceof LaravelPsr6CacheItem ? $item->getExpiration() : null;

        if ($expiresAt instanceof DateTimeInterface) {
            $ttl = $expiresAt->getTimestamp() - time();
            if ($ttl <= 0) {
                return $this->store->forget($prefixed);
            }

            return $this->store->put($prefixed, $item->get(), $ttl);
        }

        return $this->store->put($prefixed, $item->get(), 3600);
    }

    public function saveDeferred(CacheItemInterface $item): bool
    {
        $this->deferred[$item->getKey()] = $item;

        return true;
    }

    public function commit(): bool
    {
        $ok = true;
        foreach ($this->deferred as $item) {
            $ok = $this->save($item) && $ok;
        }
        $this->deferred = [];

        return $ok;
    }

    private function prefixedKey(string $key): string
    {
        return $this->prefix.$key;
    }
}
