<?php

namespace TfnSolutions\Monitor\Tests\Fixtures;

use TfnSolutions\Monitor\Checks\Check;
use TfnSolutions\Monitor\Checks\Result;

/** A check whose outcome the test controls through a static property. */
class ToggleCheck extends Check
{
    public static string $status = 'ok';

    public function run(): Result
    {
        return match (static::$status) {
            'warning' => Result::warning('Getting full', ['used_percent' => 85]),
            'failed' => Result::failed('Service down'),
            'throws' => throw new \RuntimeException('boom'),
            default => Result::ok('All good'),
        };
    }
}
