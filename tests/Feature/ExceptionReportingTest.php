<?php

namespace TfnSolutions\Monitor\Tests\Feature;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use TfnSolutions\Monitor\Tests\TestCase;

class ExceptionReportingTest extends TestCase
{
    private function reportException(\Throwable $e): void
    {
        $this->app->make(ExceptionHandler::class)->report($e);
    }

    private function makeException(): RuntimeException
    {
        return new RuntimeException('Payment gateway timed out'); // same file + line every call
    }

    public function test_reported_exception_is_posted_to_google_chat(): void
    {
        $this->reportException(new RuntimeException('Payment gateway timed out'));

        Http::assertSentCount(1);
        $request = $this->chatRequests()[0];

        $this->assertStringStartsWith(self::WEBHOOK.'&threadKey=exception-', $request->url());
        $this->assertSame('🔴 RuntimeException in Laravel', $this->cardTitle($request));
        $this->assertStringContainsString('Payment gateway timed out', json_encode($request->data()));
        $this->assertSame(RuntimeException::class, $this->cardFields($request)['Exception']);
        $this->assertArrayHasKey('Location', $this->cardFields($request));
        $this->assertStringContainsString('Stack trace', json_encode($request->data()));
    }

    public function test_http_request_context_is_included(): void
    {
        Route::get('/explode', fn () => throw new RuntimeException('kaboom'))->name('explode');

        // PHPUnit runs in the CLI; make the app behave like it is serving a web request.
        $property = new \ReflectionProperty($this->app, 'isRunningInConsole');
        $property->setValue($this->app, false);

        $this->get('/explode?x=1')->assertStatus(500);

        Http::assertSentCount(1);
        $fields = $this->cardFields($this->chatRequests()[0]);
        $this->assertSame('GET http://localhost/explode?x=1', $fields['URL']);
        $this->assertSame('explode', $fields['Route']);
        $this->assertSame('127.0.0.1', $fields['IP']);
        $this->assertArrayNotHasKey('Command', $fields);
    }

    public function test_repeats_are_throttled_and_counted(): void
    {
        $this->reportException($this->makeException());
        $this->reportException($this->makeException());
        $this->reportException($this->makeException());

        Http::assertSentCount(1);

        // Window expires: next alert goes out and mentions the 2 muted repeats.
        $this->travel(11)->minutes();
        $this->reportException($this->makeException());

        Http::assertSentCount(2);
        $this->assertStringContainsString('+2 identical alerts muted', json_encode($this->chatRequests()[1]->data()));
    }

    public function test_different_exceptions_are_not_throttled_together(): void
    {
        $this->reportException(new RuntimeException('a'));
        $this->reportException(new LogicException('b'));

        Http::assertSentCount(2);
    }

    public function test_nothing_is_sent_outside_configured_environments(): void
    {
        config(['monitor.environments' => ['production']]);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Monitor::class);

        $this->reportException(new RuntimeException('local noise'));

        Http::assertNothingSent();
    }

    public function test_nothing_is_sent_when_disabled_or_webhook_missing(): void
    {
        config(['monitor.enabled' => false]);
        $this->reportException(new RuntimeException('x'));

        config(['monitor.enabled' => true, 'monitor.google_chat.webhook_url' => null]);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Notifiers\Notifier::class);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Monitor::class);
        $this->app->forgetInstance(\TfnSolutions\Monitor\Reporters\ExceptionReporter::class);
        $this->reportException(new LogicException('y'));

        Http::assertNothingSent();
    }

    public function test_ignored_and_dont_report_exceptions_are_skipped(): void
    {
        config(['monitor.exceptions.ignore' => [InvalidArgumentException::class]]);

        $this->reportException(new InvalidArgumentException('ignored by config'));
        $this->reportException(new NotFoundHttpException('404s are in Laravel\'s dontReport list'));

        Http::assertNothingSent();
    }

    public function test_google_chat_failure_never_breaks_the_app(): void
    {
        $this->chatRespondsWith(Http::response('nope', 500));
        Log::spy();

        $this->reportException(new RuntimeException('still fine'));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m) => str_contains($m, 'could not be delivered: HTTP 500'));
    }

    public function test_connection_errors_never_break_the_app(): void
    {
        $this->chatRespondsWith(fn () => throw new \Illuminate\Http\Client\ConnectionException('timeout'));
        Log::spy();

        $this->reportException(new RuntimeException('still fine'));

        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($m) => str_contains($m, 'could not be delivered: timeout'));
    }
}
