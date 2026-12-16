<?php

namespace TfnSolutions\Monitor\Support;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Throwable;

/**
 * The cache used for throttling and heartbeats. Falls back to the file
 * store when the configured one is unreachable (e.g. Redis is down), so
 * an outage does not also break the alerts about that outage.
 */
class Store
{
    public function __construct(
        private CacheFactory $cache,
        private ?string $storeName,
    ) {}

    /**
     * Run $callback against the configured store, retrying on the file store.
     *
     * @template T
     *
     * @param  callable(Repository): T  $callback
     * @return T
     */
    public function using(callable $callback): mixed
    {
        try {
            return $callback($this->cache->store($this->storeName));
        } catch (Throwable $e) {
            if ($this->storeName === 'file') {
                throw $e;
            }

            return $callback($this->cache->store('file'));
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->using(fn (Repository $store) => $store->get($key, $default));
    }

    public function put(string $key, mixed $value, ?int $seconds = null): void
    {
        $this->using(fn (Repository $store) => $seconds === null
            ? $store->forever($key, $value)
            : $store->put($key, $value, $seconds));
    }

    public function forget(string $key): void
    {
        $this->using(fn (Repository $store) => $store->forget($key));
    }
}
