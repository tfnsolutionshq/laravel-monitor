<?php

namespace TfnSolutions\Monitor;

enum Level: string
{
    case Resolved = 'resolved';
    case Info = 'info';
    case Warning = 'warning';
    case Error = 'error';
    case Critical = 'critical';

    public function icon(): string
    {
        return match ($this) {
            self::Resolved => '✅',
            self::Info => 'ℹ️',
            self::Warning => '🟠',
            self::Error => '🔴',
            self::Critical => '🚨',
        };
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
