<?php

namespace TfnSolutions\Monitor\Checks;

use Illuminate\Support\Str;

/**
 * Base class for a health check. Options come from the check's entry in
 * config('monitor.checks'). A check that throws counts as failed.
 *
 *     class PaystackCheck extends Check
 *     {
 *         public function run(): Result
 *         {
 *             return Http::get('https://api.paystack.co')->successful()
 *                 ? Result::ok()
 *                 : Result::failed('Paystack API unreachable');
 *         }
 *     }
 */
abstract class Check
{
    /** @param array<string, mixed> $options */
    public function __construct(protected array $options = []) {}

    abstract public function run(): Result;

    /** Key used in the health endpoint and in alerts, e.g. "database". */
    public function name(): string
    {
        return Str::of(class_basename(static::class))->beforeLast('Check')->snake()->toString() ?: static::class;
    }

    protected function option(string $key, mixed $default = null): mixed
    {
        return $this->options[$key] ?? $default;
    }
}
