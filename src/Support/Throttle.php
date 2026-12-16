<?php

namespace TfnSolutions\Monitor\Support;

use Illuminate\Contracts\Cache\Repository;

class Throttle
{
    public function __construct(private Store $store) {}

    /**
     * Returns null when the key was already sent inside the window (the
     * repeat is counted). Otherwise opens a new window and returns how many
     * repeats were muted during the previous one.
     */
    public function attempt(string $key, int $minutes): ?int
    {
        $lockKey = 'monitor:throttle:'.sha1($key);
        $countKey = $lockKey.':muted';

        return $this->store->using(function (Repository $cache) use ($lockKey, $countKey, $minutes): ?int {
            if ($cache->add($lockKey, now()->getTimestamp(), max(1, $minutes) * 60)) {
                return (int) $cache->pull($countKey, 0);
            }

            // add() then increment(): some stores (database) cannot increment a missing key.
            $cache->add($countKey, 0, 86400);
            $cache->increment($countKey);

            return null;
        });
    }
}
