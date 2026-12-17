<?php

namespace TfnSolutions\Monitor\Tests\Feature;

use Illuminate\Support\Facades\Http;
use TfnSolutions\Monitor\Checks\CacheCheck;
use TfnSolutions\Monitor\Checks\DatabaseCheck;
use TfnSolutions\Monitor\Checks\DiskSpaceCheck;
use TfnSolutions\Monitor\Checks\QueueHeartbeatCheck;
use TfnSolutions\Monitor\Checks\SchedulerHeartbeatCheck;
use TfnSolutions\Monitor\Checks\Status;
use TfnSolutions\Monitor\Checks\StorageCheck;
use TfnSolutions\Monitor\Support\Heartbeat;
use TfnSolutions\Monitor\Tests\Fixtures\ToggleCheck;
use TfnSolutions\Monitor\Tests\TestCase;

class HealthChecksTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        ToggleCheck::$status = 'ok';
        config(['monitor.checks' => [ToggleCheck::class => []]]);
    }

    public function test_health_endpoint_hides_details_without_token(): void
    {
        $this->getJson('/monitor/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'checked_at' => now()->toIso8601String()])
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_health_endpoint_shows_details_with_token(): void
    {
        config(['monitor.health.token' => 'secret-token']);

        $this->getJson('/monitor/health?token=wrong')->assertJsonMissingPath('checks');

        $this->getJson('/monitor/health', ['X-Monitor-Token' => 'secret-token'])
            ->assertOk()
            ->assertJsonPath('checks.toggle.status', 'ok')
            ->assertJsonPath('checks.toggle.message', 'All good')
            ->assertJsonPath('environment', 'testing');
    }

    public function test_health_endpoint_returns_503_when_a_check_fails_and_200_on_warning(): void
    {
        ToggleCheck::$status = 'warning';
        $this->getJson('/monitor/health')->assertOk()->assertJsonPath('status', 'warning');

        ToggleCheck::$status = 'failed';
        $this->getJson('/monitor/health')->assertStatus(503)->assertJsonPath('status', 'failed');
    }

    public function test_a_check_that_throws_counts_as_failed(): void
    {
        ToggleCheck::$status = 'throws';

        $this->artisan('monitor:check', ['--no-notify' => true, '--fail-on-error' => true])->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_alerts_only_on_state_changes_and_recovery(): void
    {
        $this->artisan('monitor:check')->assertExitCode(0);
        Http::assertNothingSent(); // ok → ok

        ToggleCheck::$status = 'failed';
        $this->artisan('monitor:check')->assertExitCode(0); // failures are alerted, not exit codes
        $this->artisan('monitor:check')->assertExitCode(0);
        Http::assertSentCount(1); // ok → failed once; still failing inside renotify window: silent
        $this->assertSame('🚨 Health check failed: toggle', $this->cardTitle($this->chatRequests()[0]));
        $this->assertStringContainsString('threadKey=check-toggle', $this->chatRequests()[0]->url());

        $this->travel(61)->minutes();
        $this->artisan('monitor:check');
        Http::assertSentCount(2);
        $this->assertSame('🚨 Still failing: toggle', $this->cardTitle($this->chatRequests()[1]));

        ToggleCheck::$status = 'ok';
        $this->artisan('monitor:check')->assertExitCode(0);
        Http::assertSentCount(3);
        $this->assertSame('✅ Recovered: toggle', $this->cardTitle($this->chatRequests()[2]));

        $this->artisan('monitor:check');
        Http::assertSentCount(3);
    }

    public function test_warning_escalating_to_failure_alerts_again(): void
    {
        ToggleCheck::$status = 'warning';
        $this->artisan('monitor:check');
        ToggleCheck::$status = 'failed';
        $this->artisan('monitor:check');

        Http::assertSentCount(2);
        $this->assertSame('🟠 Health check warning: toggle', $this->cardTitle($this->chatRequests()[0]));
        $this->assertSame('85', $this->cardFields($this->chatRequests()[0])['Used percent']);
        $this->assertSame('🚨 Health check failed: toggle', $this->cardTitle($this->chatRequests()[1]));
    }

    public function test_heartbeat_check_gives_a_grace_period_then_fails(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.driver' => 'database']);
        $check = new QueueHeartbeatCheck;

        $this->assertSame(Status::Ok, $check->run()->status); // first look: grace period starts

        $this->travel(11)->minutes();
        $result = $check->run();
        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringContainsString('queue worker', $result->message);

        $this->app->make(Heartbeat::class)->beat('queue');
        $this->assertSame(Status::Ok, $check->run()->status);

        $this->travel(11)->minutes();
        $this->assertSame(Status::Failed, $check->run()->status);
    }

    public function test_queue_check_passes_on_sync_driver(): void
    {
        config(['queue.default' => 'sync']);
        $this->travel(1)->days();

        $this->assertSame(Status::Ok, (new QueueHeartbeatCheck)->run()->status);
    }

    public function test_scheduler_check_fails_when_cron_stops(): void
    {
        $this->app->make(Heartbeat::class)->beat('scheduler');
        $this->assertSame(Status::Ok, (new SchedulerHeartbeatCheck)->run()->status);

        $this->travel(6)->minutes();
        $this->assertStringContainsString('schedule:run', (new SchedulerHeartbeatCheck)->run()->message);
    }

    public function test_built_in_checks_pass_on_a_healthy_app(): void
    {
        config([
            'database.default' => 'testing',
            'monitor.checks' => [
                DatabaseCheck::class => [],
                CacheCheck::class => [],
                StorageCheck::class => [],
                DiskSpaceCheck::class => ['warn_percent' => 100, 'fail_percent' => 101],
            ],
        ]);

        $results = $this->app->make(\TfnSolutions\Monitor\Checks\Runner::class)->run();

        $this->assertSame(['database', 'cache', 'storage', 'disk_space'], array_keys($results));
        foreach ($results as $result) {
            $this->assertSame(Status::Ok, $result->status, $result->name.': '.$result->message);
        }
    }

    public function test_database_check_fails_for_a_broken_connection(): void
    {
        config(['database.connections.broken' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/db.sqlite']]);

        $result = (new DatabaseCheck(['connections' => ['broken']]))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringContainsString('broken:', $result->message);
    }

    public function test_checks_can_be_disabled_with_false(): void
    {
        config(['monitor.checks' => [ToggleCheck::class => false]]);

        $this->assertSame([], $this->app->make(\TfnSolutions\Monitor\Checks\Runner::class)->run());
    }
}
