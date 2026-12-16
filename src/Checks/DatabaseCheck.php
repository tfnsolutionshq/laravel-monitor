<?php

namespace TfnSolutions\Monitor\Checks;

use Illuminate\Support\Facades\DB;
use Throwable;

class DatabaseCheck extends Check
{
    public function run(): Result
    {
        $failures = [];
        $checked = [];

        foreach ((array) $this->option('connections', [null]) as $connection) {
            $name = $connection ?? config('database.default');
            $checked[] = $name;

            try {
                DB::connection($connection)->select('select 1');
            } catch (Throwable $e) {
                $failures[] = "{$name}: ".$e->getMessage();
            }
        }

        return $failures === []
            ? Result::ok('Connected to '.implode(', ', $checked))
            : Result::failed('Database unreachable. '.implode(' | ', $failures));
    }
}
