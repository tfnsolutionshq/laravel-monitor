<?php

namespace TfnSolutions\Monitor\Checks;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class CacheCheck extends Check
{
    public function run(): Result
    {
        $storeName = $this->option('store') ?? config('cache.default');
        $store = Cache::store($storeName);
        $key = 'monitor:cache-check:'.Str::random(8);
        $value = Str::random(16);

        $store->put($key, $value, 60);
        $read = $store->get($key);
        $store->forget($key);

        return $read === $value
            ? Result::ok("Cache store [{$storeName}] is readable and writable")
            : Result::failed("Cache store [{$storeName}] did not return the value it stored");
    }
}
