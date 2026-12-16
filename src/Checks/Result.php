<?php

namespace TfnSolutions\Monitor\Checks;

class Result
{
    public string $name = '';

    public float $durationMs = 0;

    /** @param array<string, mixed> $meta */
    public function __construct(
        public Status $status,
        public string $message = '',
        public array $meta = [],
    ) {}

    /** @param array<string, mixed> $meta */
    public static function ok(string $message = 'OK', array $meta = []): self
    {
        return new self(Status::Ok, $message, $meta);
    }

    /** @param array<string, mixed> $meta */
    public static function warning(string $message, array $meta = []): self
    {
        return new self(Status::Warning, $message, $meta);
    }

    /** @param array<string, mixed> $meta */
    public static function failed(string $message, array $meta = []): self
    {
        return new self(Status::Failed, $message, $meta);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'message' => $this->message,
            'duration_ms' => round($this->durationMs, 1),
            'meta' => $this->meta,
        ];
    }
}
