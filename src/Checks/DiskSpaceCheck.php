<?php

namespace TfnSolutions\Monitor\Checks;

class DiskSpaceCheck extends Check
{
    public function run(): Result
    {
        $path = $this->option('path') ?? base_path();
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if (! $total || $free === false) {
            return Result::warning("Could not read disk usage for {$path}");
        }

        $usedPercent = (int) round(($total - $free) / $total * 100);
        $meta = [
            'used_percent' => $usedPercent,
            'free_gb' => round($free / 1024 ** 3, 1),
            'total_gb' => round($total / 1024 ** 3, 1),
        ];
        $message = "Disk {$usedPercent}% full ({$meta['free_gb']} GB free of {$meta['total_gb']} GB)";

        return match (true) {
            $usedPercent >= (int) $this->option('fail_percent', 90) => Result::failed($message, $meta),
            $usedPercent >= (int) $this->option('warn_percent', 80) => Result::warning($message, $meta),
            default => Result::ok($message, $meta),
        };
    }
}
