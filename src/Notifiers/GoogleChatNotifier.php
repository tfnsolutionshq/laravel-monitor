<?php

namespace TfnSolutions\Monitor\Notifiers;

use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;
use TfnSolutions\Monitor\Alert;
use TfnSolutions\Monitor\Level;

/**
 * Posts alerts to a Google Chat space through an incoming webhook, as a
 * card with a header, the message, a details section and a stack trace.
 */
class GoogleChatNotifier implements Notifier
{
    /** Google Chat rejects messages over 32,000 bytes; stay well under. */
    private const MAX_TEXT = 3500;

    /**
     * @param  array{webhook_url?: ?string, critical_webhook_url?: ?string, timeout?: int, threaded?: bool}  $config
     */
    public function __construct(
        private Http $http,
        private array $config,
        private string $appName,
        private string $environment,
        private ?string $appUrl = null,
    ) {}

    public function isConfigured(): bool
    {
        return filled($this->config['webhook_url'] ?? null);
    }

    public function send(Alert $alert): bool
    {
        $url = $this->webhookFor($alert);

        if (! $url) {
            return false;
        }

        try {
            $response = $this->http
                ->timeout((int) ($this->config['timeout'] ?? 5))
                ->asJson()
                ->post($this->withThread($url, $alert), $this->payload($alert));

            if ($response->successful()) {
                return true;
            }

            $this->logFailure('HTTP '.$response->status().': '.Str::limit($response->body(), 300));
        } catch (Throwable $e) {
            $this->logFailure($e->getMessage());
        }

        return false;
    }

    /** @return array<string, mixed> */
    public function payload(Alert $alert): array
    {
        $title = $alert->level->icon().' '.$alert->title;
        $subtitle = implode(' · ', array_filter([
            $this->appName,
            Str::upper($this->environment),
            gethostname() ?: null,
        ]));

        $sections = [];

        $intro = [];
        if (filled($alert->message)) {
            $intro[] = ['textParagraph' => ['text' => $this->escape(Str::limit($alert->message, self::MAX_TEXT))]];
        }
        if ($alert->suppressed > 0) {
            $intro[] = ['textParagraph' => ['text' => '<i>+'.$alert->suppressed.' identical '.Str::plural('alert', $alert->suppressed).' muted since the last message.</i>']];
        }
        if ($intro !== []) {
            $sections[] = ['widgets' => $intro];
        }

        $details = [
            ['decoratedText' => ['topLabel' => 'Level', 'text' => $alert->level->label()]],
            ['decoratedText' => ['topLabel' => 'Time', 'text' => now()->toDateTimeString().' '.now()->getTimezone()->getName()]],
        ];
        foreach ($alert->fields as $label => $value) {
            $details[] = ['decoratedText' => [
                'topLabel' => $this->escape($label),
                'text' => $this->escape(Str::limit($value, 500)),
                'wrapText' => true,
            ]];
        }
        $sections[] = [
            'header' => 'Details',
            'collapsible' => count($details) > 6,
            'uncollapsibleWidgetsCount' => min(6, count($details)),
            'widgets' => $details,
        ];

        if (filled($alert->trace)) {
            $sections[] = [
                'header' => 'Stack trace',
                'collapsible' => true,
                'uncollapsibleWidgetsCount' => 0,
                'widgets' => [['textParagraph' => [
                    'text' => '<font color="#5f6368">'.nl2br($this->escape(Str::limit($alert->trace, self::MAX_TEXT))).'</font>',
                ]]],
            ];
        }

        $buttons = [];
        if ($alert->linkUrl) {
            $buttons[] = ['text' => $alert->linkText ?: 'Open', 'onClick' => ['openLink' => ['url' => $alert->linkUrl]]];
        }
        if ($this->appUrl && Str::startsWith($this->appUrl, ['http://', 'https://'])) {
            $buttons[] = ['text' => 'Open app', 'onClick' => ['openLink' => ['url' => $this->appUrl]]];
        }
        if ($buttons !== []) {
            $sections[] = ['widgets' => [['buttonList' => ['buttons' => $buttons]]]];
        }

        return [
            // Plain text drives the push notification preview on phones.
            'text' => Str::limit("{$title} — {$this->appName} (".Str::upper($this->environment).')', 400),
            'cardsV2' => [[
                'cardId' => 'monitor-'.Str::lower(Str::random(8)),
                'card' => [
                    'header' => ['title' => Str::limit($title, 200), 'subtitle' => $subtitle],
                    'sections' => $sections,
                ],
            ]],
        ];
    }

    private function webhookFor(Alert $alert): ?string
    {
        if ($alert->level === Level::Critical && filled($this->config['critical_webhook_url'] ?? null)) {
            return $this->config['critical_webhook_url'];
        }

        return $this->config['webhook_url'] ?? null;
    }

    private function withThread(string $url, Alert $alert): string
    {
        if (! ($this->config['threaded'] ?? true) || ! $alert->threadKey) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query([
            'threadKey' => Str::limit($alert->threadKey, 120, ''),
            'messageReplyOption' => 'REPLY_MESSAGE_FALLBACK_TO_NEW_THREAD',
        ]);
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function logFailure(string $reason): void
    {
        try {
            Log::warning('[monitor] Google Chat alert could not be delivered: '.$reason);
        } catch (Throwable) {
            // Logging is broken too; nothing more we can do.
        }
    }
}
