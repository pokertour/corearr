<?php

namespace App\Enums;

enum PlayMethod: string
{
    case DirectPlay = 'DirectPlay';
    case DirectStream = 'DirectStream';
    case Transcode = 'Transcode';

    public static function fromServer(?string $value): self
    {
        $value = strtolower(str_replace(' ', '', (string) $value));

        return match (true) {
            str_starts_with($value, 'transcode') => self::Transcode,
            str_starts_with($value, 'directstream') => self::DirectStream,
            default => self::DirectPlay,
        };
    }

    public function label(): string
    {
        return __('messages.play_method_'.strtolower($this->value));
    }

    public function color(): string
    {
        return match ($this) {
            self::DirectPlay => 'var(--series-1)',
            self::DirectStream => 'var(--series-2)',
            self::Transcode => 'var(--series-3)',
        };
    }
}
