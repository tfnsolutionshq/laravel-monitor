<?php

namespace TfnSolutions\Monitor\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use TfnSolutions\Monitor\Support\Heartbeat;
use TfnSolutions\Monitor\Support\Store;
use TfnSolutions\Monitor\Tests\TestCase;

class CacheStoreTest extends TestCase
{
    private function freshStore(): void
    {
        $this->app->forgetInstance(Store::class);
        $this->app->forgetInstance(Heartbeat::class);
    }

    public function test_defaults_to_the_apps_cache_store(): void
    {
        config(['monitor.cache_store' => null, 'cache.default' => 'array']);
        $this->freshStore();

        $this->app->make(Heartbeat::class)->beat('queue');

        $this->assertNotNull(Cache::store('array')->get('monitor:heartbeat:queue'));
    }

    public function test_falls_back_to_file_store_when_the_main_store_is_down(): void
    {
        config([
            'database.connections.down' => ['driver' => 'sqlite', 'database' => '/nonexistent/dir/db.sqlite'],
            'cache.stores.broken' => ['driver' => 'database', 'connection' => 'down', 'table' => 'cache'],
            'cache.default' => 'broken',
            'monitor.cache_store' => null,
        ]);
        $this->freshStore();

        $this->app->make(Heartbeat::class)->beat('scheduler');

        $this->assertNotNull(Cache::store('file')->get('monitor:heartbeat:scheduler'));
        Cache::store('file')->forget('monitor:heartbeat:scheduler');
    }

    public function test_explicit_store_is_respected(): void
    {
        config(['monitor.cache_store' => 'array', 'cache.default' => 'file']);
        $this->freshStore();

        $this->app->make(Heartbeat::class)->beat('queue');

        $this->assertNotNull(Cache::store('array')->get('monitor:heartbeat:queue'));
        $this->assertNull(Cache::store('file')->get('monitor:heartbeat:queue'));
    }

    public function test_scheduled_monitor_check_exits_zero_even_when_a_check_fails(): void
    {
        config(['monitor.checks' => [\TfnSolutions\Monitor\Tests\Fixtures\ToggleCheck::class => []]]);
        \TfnSolutions\Monitor\Tests\Fixtures\ToggleCheck::$status = 'failed';

        $this->artisan('monitor:check')->assertExitCode(0);
        $this->artisan('monitor:check', ['--no-notify' => true, '--fail-on-error' => true])->assertExitCode(1);

        \TfnSolutions\Monitor\Tests\Fixtures\ToggleCheck::$status = 'ok';
    }
}
