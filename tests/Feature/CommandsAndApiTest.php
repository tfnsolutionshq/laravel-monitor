<?php

namespace TfnSolutions\Monitor\Tests\Feature;

use Illuminate\Support\Facades\Http;
use TfnSolutions\Monitor\Alert;
use TfnSolutions\Monitor\Facades\Monitor;
use TfnSolutions\Monitor\Level;
use TfnSolutions\Monitor\Tests\TestCase;

class CommandsAndApiTest extends TestCase
{
    public function test_facade_sends_custom_alerts(): void
    {
        $this->assertTrue(Monitor::alert('Paystack webhook signature mismatch', Level::Warning, ['IP' => '1.2.3.4']));

        $request = $this->chatRequests()[0];
        $this->assertSame('🟠 Paystack webhook signature mismatch', $this->cardTitle($request));
        $this->assertSame('1.2.3.4', $this->cardFields($request)['IP']);
        $this->assertSame(self::WEBHOOK, $request->url()); // no thread unless asked
    }

    public function test_alert_builder_supports_throttle_thread_and_link(): void
    {
        $alert = fn () => Alert::make('Low DOI credits', Level::Warning)
            ->message('Only 5 credits left')
            ->throttle('doi-credits', 60)
            ->thread('doi')
            ->link('https://example.test/admin/doi', 'Top up');

        $this->assertTrue(Monitor::send($alert()));
        $this->assertFalse(Monitor::send($alert()));

        Http::assertSentCount(1);
        $request = $this->chatRequests()[0];
        $this->assertStringContainsString('threadKey=doi', $request->url());
        $this->assertStringContainsString('Top up', json_encode($request->data()));
        $this->assertStringContainsString('Open app', json_encode($request->data()));
    }

    public function test_user_text_is_html_escaped(): void
    {
        Monitor::alert(Alert::make('x')->message('<script>alert(1)</script>'));

        $json = json_encode($this->chatRequests()[0]->data());
        $this->assertStringNotContainsString('<script>', $json);
        $this->assertStringContainsString('&lt;script&gt;', $json);
    }

    public function test_monitor_test_command_sends_even_outside_alert_environments(): void
    {
        config(['monitor.environments' => ['production']]);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Monitor::class);

        $this->artisan('monitor:test')
            ->expectsOutputToContain('Test alert sent')
            ->expectsOutputToContain('real alerts are OFF in this environment')
            ->assertExitCode(0);

        $this->assertSame('ℹ️ Monitoring is connected', $this->cardTitle($this->chatRequests()[0]));
    }

    public function test_monitor_test_exception_option(): void
    {
        $this->artisan('monitor:test', ['--exception' => true])->assertExitCode(0);

        $this->assertSame('🔴 Test exception from Laravel', $this->cardTitle($this->chatRequests()[0]));
    }

    public function test_monitor_test_reports_a_rejected_webhook(): void
    {
        $this->chatRespondsWith(Http::response(['error' => 'bad token'], 400));

        $this->artisan('monitor:test')->expectsOutputToContain('rejected')->assertExitCode(1);
    }

    public function test_monitor_test_without_webhook(): void
    {
        config(['monitor.google_chat.webhook_url' => null]);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Notifiers\Notifier::class);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Monitor::class);

        $this->artisan('monitor:test')->expectsOutputToContain('MONITOR_GOOGLE_CHAT_WEBHOOK is not set')->assertExitCode(1);
        Http::assertNothingSent();
    }

    public function test_install_adds_env_keys_once(): void
    {
        $dir = sys_get_temp_dir().'/monitor-install-'.uniqid();
        mkdir($dir);
        file_put_contents("{$dir}/.env", "APP_NAME=Demo\n");
        file_put_contents("{$dir}/.env.example", "APP_NAME=Demo\n");
        $this->app->setBasePath($dir);

        $this->artisan('monitor:install', ['--webhook' => 'https://chat.googleapis.com/x'])->assertExitCode(0);
        $this->artisan('monitor:install')->assertExitCode(0);

        $env = file_get_contents("{$dir}/.env");
        $example = file_get_contents("{$dir}/.env.example");

        $this->assertSame(1, substr_count($env, 'MONITOR_GOOGLE_CHAT_WEBHOOK='));
        $this->assertStringContainsString('MONITOR_GOOGLE_CHAT_WEBHOOK=https://chat.googleapis.com/x', $env);
        $this->assertMatchesRegularExpression('/^MONITOR_HEALTH_TOKEN=\w{40}$/m', $env);
        $this->assertStringContainsString("MONITOR_GOOGLE_CHAT_WEBHOOK=\nMONITOR_HEALTH_TOKEN=\n", $example);

        array_map('unlink', ["{$dir}/.env", "{$dir}/.env.example"]);
        rmdir($dir);
    }
}
