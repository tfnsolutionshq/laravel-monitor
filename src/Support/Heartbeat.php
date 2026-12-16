<?php

namespace TfnSolutions\Monitor\Support;

class Heartbeat
{
    public function __construct(private Store $store) {}

    public function beat(string $name): void
    {
        $this->store->put($this->key($name), now()->getTimestamp());
    }

    public function last(string $name): ?int
    {
        $value = $this->store->get($this->key($name));

        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * When monitoring first looked for this heartbeat. Gives a fresh
     * install time to record its first beat before the check fails.
     */
    public function firstChecked(string $name): int
    {
        $key = $this->key($name).':first_checked';
        $value = $this->store->get($key);

        if (! is_numeric($value)) {
            $value = now()->getTimestamp();
            $this->store->put($key, $value);
        }

        return (int) $value;
    }

    private function key(string $name): string
    {
        return 'monitor:heartbeat:'.$name;
    }
}
