<?php

namespace TfnSolutions\Monitor\Tests\Feature;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use RuntimeException;
use TfnSolutions\Monitor\Jobs\QueueHeartbeatJob;
use TfnSolutions\Monitor\Support\Heartbeat;
use TfnSolutions\Monitor\Tests\TestCase;

class QueueAndSchedulerTest extends TestCase
{
    public function test_failed_job_sends_one_critical_alert_and_no_duplicate_exception_alert(): void
    {
        $exception = new RuntimeException('SMTP refused');
        $job = Mockery::mock(Job::class);
        $job->allows([
            'resolveName' => 'App\\Jobs\\SendInvoice',
            'getQueue' => 'emails',
            'attempts' => 3,
            'getJobId' => 'abc-123',
        ]);

        // Order matches Laravel's worker: JobFailed event first, then report().
        event(new JobFailed('redis', $job, $exception));
        $this->app->make(ExceptionHandler::class)->report($exception);

        Http::assertSentCount(1);
        $request = $this->chatRequests()[0];
        $this->assertSame('🚨 Queue job failed: SendInvoice', $this->cardTitle($request));
        $fields = $this->cardFields($request);
        $this->assertSame('redis / emails', $fields['Connection / queue']);
        $this->assertSame('3', $fields['Attempts']);
    }

    public function test_critical_alerts_use_the_critical_webhook_when_set(): void
    {
        config(['monitor.google_chat.critical_webhook_url' => 'https://chat.googleapis.com/v1/spaces/ONCALL/messages?key=k&token=t']);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Notifiers\Notifier::class);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Monitor::class);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Reporters\ExceptionReporter::class);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Reporters\QueueReporter::class);

        $job = Mockery::mock(Job::class);
        $job->allows(['resolveName' => 'App\\Jobs\\X', 'getQueue' => 'default', 'attempts' => 1, 'getJobId' => '1']);
        event(new JobFailed('database', $job, new RuntimeException('x')));

        $this->assertStringContainsString('/spaces/ONCALL/', $this->chatRequests()[0]->url());
    }

    public function test_failed_scheduled_task_sends_one_alert(): void
    {
        $schedule = $this->app->make(Schedule::class);
        $task = $schedule->command('reports:nightly')->daily()->description('Nightly reports');
        $task->exitCode = 1;
        $exception = new RuntimeException('Scheduled command [reports:nightly] failed with exit code [1].');

        event(new ScheduledTaskFailed($task, $exception));
        $this->app->make(ExceptionHandler::class)->report($exception);

        Http::assertSentCount(1);
        $request = $this->chatRequests()[0];
        $this->assertSame('🔴 Scheduled task failed: Nightly reports', $this->cardTitle($request));
        $this->assertSame('0 0 * * *', $this->cardFields($request)['Schedule']);
        $this->assertSame('1', $this->cardFields($request)['Exit code']);
    }

    public function test_package_adds_its_tasks_to_the_scheduler(): void
    {
        $events = collect($this->app->make(Schedule::class)->events());

        $this->assertNotNull($events->first(fn ($e) => $e->description === 'monitor:scheduler-heartbeat' && $e->expression === '* * * * *'));
        $this->assertNotNull($events->first(fn ($e) => $e->description === 'monitor:queue-heartbeat'));
        $this->assertNotNull($events->first(fn ($e) => str_contains((string) $e->command, 'monitor:check') && $e->expression === '*/5 * * * *'));
    }

    public function test_heartbeat_tasks_record_beats_and_dispatch_the_queue_job(): void
    {
        Queue::fake();
        config(['monitor.queue.heartbeat_queue' => 'low']);

        foreach ($this->app->make(Schedule::class)->events() as $event) {
            if (str_starts_with((string) $event->description, 'monitor:')) {
                $event->run($this->app);
            }
        }

        $this->assertNotNull($this->app->make(Heartbeat::class)->last('scheduler'));
        Queue::assertPushedOn('low', QueueHeartbeatJob::class);

        (new QueueHeartbeatJob)->handle($this->app->make(Heartbeat::class));
        $this->assertNotNull($this->app->make(Heartbeat::class)->last('queue'));
    }
}
