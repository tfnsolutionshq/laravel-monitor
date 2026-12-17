<?php

namespace TfnSolutions\Monitor\Console;

use Illuminate\Console\Command;
use TfnSolutions\Monitor\Checks\Runner;
use TfnSolutions\Monitor\Checks\Status;

class CheckCommand extends Command
{
    protected $signature = 'monitor:check
        {--no-notify : Print results only; do not send alerts}
        {--fail-on-error : Exit with code 1 when a check fails (for CI or scripts)}';

    protected $description = 'Run the monitor health checks and alert Google Chat on state changes';

    public function handle(Runner $runner): int
    {
        $results = $runner->run();

        $this->table(['Check', 'Status', 'Message', 'ms'], collect($results)->map(fn ($r) => [
            $r->name,
            match ($r->status) {
                Status::Ok => '<info>ok</info>',
                Status::Warning => '<comment>warning</comment>',
                Status::Failed => '<error>failed</error>',
            },
            $r->message,
            round($r->durationMs),
        ])->values()->all());

        if (! $this->option('no-notify')) {
            $sent = $runner->notifyChanges($results);

            if ($sent > 0) {
                $this->line("Sent {$sent} alert(s) to Google Chat.");
            }
        }

        // Exit 0 by default: failures are already alerted above, and a non-zero
        // exit would make the scheduler send a duplicate "task failed" alert.
        return $this->option('fail-on-error') && Runner::overall($results) === Status::Failed
            ? self::FAILURE
            : self::SUCCESS;
    }
}
