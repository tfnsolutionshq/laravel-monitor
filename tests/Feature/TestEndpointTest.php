<?php

namespace TfnSolutions\Monitor\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use TfnSolutions\Monitor\Tests\TestCase;

class TestEndpointTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('monitor.health.token', 'health-token');
    }

    public function test_sends_a_test_alert_with_a_valid_token(): void
    {
        $this->getJson('/monitor/test?token=health-token')
            ->assertOk()
            ->assertJson([
                'sent' => true,
                'type' => 'message',
                'environment' => 'testing',
                'alerts_active_in_this_environment' => true,
            ]);

        Http::assertSentCount(1);
        $request = $this->chatRequests()[0];
        $this->assertSame('ℹ️ Monitoring is connected', $this->cardTitle($request));
        $this->assertSame('the test endpoint (IP 127.0.0.1)', $this->cardFields($request)['Triggered by']);
    }

    public function test_accepts_header_bearer_and_post(): void
    {
        $this->postJson('/monitor/test', [], ['X-Monitor-Token' => 'health-token'])->assertOk();
        $this->travel(31)->seconds();
        $this->postJson('/monitor/test', ['type' => 'exception'], ['Authorization' => 'Bearer health-token'])
            ->assertOk()
            ->assertJsonPath('type', 'exception');

        Http::assertSentCount(2);
        $this->assertSame('🔴 Test exception from Laravel', $this->cardTitle($this->chatRequests()[1]));
    }

    public function test_exception_type_via_query_string(): void
    {
        $this->get('/monitor/test?token=health-token&type=exception')->assertOk();

        $this->assertSame('🔴 Test exception from Laravel', $this->cardTitle($this->chatRequests()[0]));
    }

    public function test_rejects_a_wrong_or_missing_token(): void
    {
        $this->getJson('/monitor/test')->assertForbidden()->assertJsonPath('sent', false);
        $this->getJson('/monitor/test?token=nope')->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_returns_404_when_no_token_is_configured(): void
    {
        config(['monitor.health.token' => null, 'monitor.test_endpoint.token' => null]);

        $this->getJson('/monitor/test?token=')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_dedicated_test_token_overrides_the_health_token(): void
    {
        config(['monitor.test_endpoint.token' => 'test-only']);

        $this->getJson('/monitor/test?token=health-token')->assertForbidden();
        $this->getJson('/monitor/test?token=test-only')->assertOk();
    }

    public function test_is_rate_limited_to_one_alert_per_30_seconds(): void
    {
        $this->getJson('/monitor/test?token=health-token')->assertOk();
        $this->getJson('/monitor/test?token=health-token')
            ->assertStatus(429)
            ->assertHeader('Retry-After', '30');

        $this->travel(31)->seconds();
        $this->getJson('/monitor/test?token=health-token')->assertOk();

        Http::assertSentCount(2);
    }

    public function test_works_outside_alert_environments(): void
    {
        config(['monitor.environments' => ['production']]);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Monitor::class);

        $this->getJson('/monitor/test?token=health-token')
            ->assertOk()
            ->assertJsonPath('alerts_active_in_this_environment', false);

        Http::assertSentCount(1);
    }

    public function test_reports_a_rejected_webhook(): void
    {
        $this->chatRespondsWith(Http::response(['error' => 'bad token'], 400));

        $this->getJson('/monitor/test?token=health-token')->assertStatus(502)->assertJsonPath('sent', false);
    }

    public function test_reports_a_missing_webhook(): void
    {
        config(['monitor.google_chat.webhook_url' => null]);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Notifiers\Notifier::class);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Monitor::class);

        $this->getJson('/monitor/test?token=health-token')
            ->assertStatus(500)
            ->assertJsonPath('message', 'MONITOR_GOOGLE_CHAT_WEBHOOK is not set on this server. Add it to .env, then run php artisan config:clear.');
        Http::assertNothingSent();
    }

    public function test_route_is_registered_by_default(): void
    {
        $this->assertTrue(app('router')->has('monitor.test'));
    }

    protected function disableTestEndpoint($app): void
    {
        $app['config']->set('monitor.test_endpoint.enabled', false);
    }

    #[DefineEnvironment('disableTestEndpoint')]
    public function test_route_can_be_disabled(): void
    {
        $this->assertFalse(app('router')->has('monitor.test'));
        $this->getJson('/monitor/test?token=health-token')->assertNotFound();
    }

    public function test_health_endpoint_also_accepts_bearer_token(): void
    {
        $this->getJson('/monitor/health', ['Authorization' => 'Bearer health-token'])->assertJsonStructure(['checks']);
    }
}
