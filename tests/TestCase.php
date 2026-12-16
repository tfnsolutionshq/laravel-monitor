<?php

namespace TfnSolutions\Monitor\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase as Orchestra;
use TfnSolutions\Monitor\MonitorServiceProvider;

abstract class TestCase extends Orchestra
{
    protected const WEBHOOK = 'https://chat.googleapis.com/v1/spaces/TEST/messages?key=k&token=t';

    /** What the fake Google Chat returns; change it with chatRespondsWith(). */
    private mixed $chatResponse = null;

    protected function getPackageProviders($app): array
    {
        return [MonitorServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('monitor.environments', ['testing']);
        $app['config']->set('monitor.cache_store', 'array');
        $app['config']->set('monitor.google_chat.webhook_url', self::WEBHOOK);
        $app['config']->set('monitor.checks', []);
        $app['config']->set('monitor.health.cache_seconds', 0);
        $app['config']->set('app.url', 'https://example.test');
    }

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Http::fake(['chat.googleapis.com/*' => fn () => is_callable($this->chatResponse)
            ? ($this->chatResponse)()
            : ($this->chatResponse ?? Http::response(['name' => 'spaces/TEST/messages/1']))]);
    }

    protected function chatRespondsWith(mixed $response): void
    {
        $this->chatResponse = $response;
    }

    /** @return array<int, Request> */
    protected function chatRequests(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0])->all();
    }

    protected function cardTitle(Request $request): string
    {
        return $request->data()['cardsV2'][0]['card']['header']['title'];
    }

    /** @return array<string, string> */
    protected function cardFields(Request $request): array
    {
        $fields = [];
        foreach ($request->data()['cardsV2'][0]['card']['sections'] as $section) {
            foreach ($section['widgets'] as $widget) {
                if (isset($widget['decoratedText'])) {
                    $fields[$widget['decoratedText']['topLabel']] = $widget['decoratedText']['text'];
                }
            }
        }

        return $fields;
    }
}
