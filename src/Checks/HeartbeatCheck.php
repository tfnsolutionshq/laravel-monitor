<?php

namespace TfnSolutions\Monitor\Checks;

use TfnSolutions\Monitor\Support\Heartbeat;

abstract class HeartbeatCheck extends Check
{
    abstract protected function heartbeatName(): string;

    abstract protected function maxAgeMinutes(): int;

    abstract protected function deadMessage(): string;

    public function run(): Result
    {
        $heartbeat = app(Heartbeat::class);
        $maxAge = $this->maxAgeMinutes() * 60;
        $last = $heartbeat->last($this->heartbeatName());

        if ($last === null) {
            $waiting = now()->getTimestamp() - $heartbeat->firstChecked($this->heartbeatName());

            return $waiting > $maxAge
                ? Result::failed('No heartbeat recorded in '.intdiv($waiting, 60).' minutes. '.$this->deadMessage())
                : Result::ok('Waiting for the first heartbeat');
        }

        $age = now()->getTimestamp() - $last;
        $meta = ['last_beat_at' => date(DATE_ATOM, $last), 'age_seconds' => $age];

        return $age > $maxAge
            ? Result::failed('Last heartbeat was '.intdiv($age, 60).' minutes ago. '.$this->deadMessage(), $meta)
            : Result::ok("Last heartbeat {$age}s ago", $meta);
    }
}
