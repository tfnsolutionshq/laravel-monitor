<?php

namespace TfnSolutions\Monitor\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static bool alert(\TfnSolutions\Monitor\Alert|string $alert, \TfnSolutions\Monitor\Level $level = \TfnSolutions\Monitor\Level::Error, array $fields = [])
 * @method static bool send(\TfnSolutions\Monitor\Alert $alert, bool $force = false)
 * @method static bool shouldNotify()
 *
 * @see \TfnSolutions\Monitor\Monitor
 */
class Monitor extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \TfnSolutions\Monitor\Monitor::class;
    }
}
