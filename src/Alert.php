<?php

namespace TfnSolutions\Monitor;

/**
 * One message to send. Build it fluently:
 *
 *     Alert::make('Paystack returned 500', Level::Warning)
 *         ->message('Charge verification failed')
 *         ->field('Reference', $ref)
 *         ->throttle('paystack-500', 15);
 */
class Alert
{
    public ?string $message = null;

    /** @var array<string, string> */
    public array $fields = [];

    public ?string $trace = null;

    public ?string $throttleKey = null;

    public ?int $throttleMinutes = null;

    public ?string $threadKey = null;

    public ?string $linkUrl = null;

    public ?string $linkText = null;

    /** How many identical alerts were muted since this one was last sent. */
    public int $suppressed = 0;

    public function __construct(
        public string $title,
        public Level $level = Level::Error,
    ) {}

    public static function make(string $title, Level $level = Level::Error): self
    {
        return new self($title, $level);
    }

    public function message(?string $message): self
    {
        $this->message = $message;

        return $this;
    }

    public function field(string $label, mixed $value): self
    {
        if ($value !== null && $value !== '') {
            $this->fields[$label] = is_scalar($value) ? (string) $value : json_encode($value, JSON_UNESCAPED_SLASHES);
        }

        return $this;
    }

    /** @param array<string, mixed> $fields */
    public function fields(array $fields): self
    {
        foreach ($fields as $label => $value) {
            $this->field((string) $label, $value);
        }

        return $this;
    }

    public function trace(?string $trace): self
    {
        $this->trace = $trace;

        return $this;
    }

    /**
     * Send this alert at most once per $minutes for the same key. Muted
     * repeats are counted and shown on the next alert that goes out.
     */
    public function throttle(string $key, ?int $minutes = null): self
    {
        $this->throttleKey = $key;
        $this->throttleMinutes = $minutes;

        return $this;
    }

    /** Group alerts with the same key into one Google Chat thread. */
    public function thread(?string $key): self
    {
        $this->threadKey = $key;

        return $this;
    }

    public function link(string $url, string $text = 'Open'): self
    {
        $this->linkUrl = $url;
        $this->linkText = $text;

        return $this;
    }
}
