<?php

namespace TfnSolutions\Monitor\Checks;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class StorageCheck extends Check
{
    public function run(): Result
    {
        $failures = [];
        $checked = [];

        foreach ((array) $this->option('disks', [null]) as $disk) {
            $name = $disk ?? config('filesystems.default');
            $checked[] = $name;
            $path = '.monitor-health-check-'.Str::random(8);

            try {
                $filesystem = Storage::disk($disk);
                $filesystem->put($path, 'ok');
                $ok = $filesystem->get($path) === 'ok';
                $filesystem->delete($path);

                if (! $ok) {
                    $failures[] = "{$name}: file read back did not match";
                }
            } catch (Throwable $e) {
                $failures[] = "{$name}: ".$e->getMessage();
            }
        }

        return $failures === []
            ? Result::ok('Disks writable: '.implode(', ', $checked))
            : Result::failed('Storage not writable. '.implode(' | ', $failures));
    }
}
