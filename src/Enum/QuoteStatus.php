<?php

namespace App\Enum;

enum QuoteStatus: string
{
    case New = 'new';
    case InProgress = 'in_progress';
    case Replied = 'replied';
    case Accepted = 'accepted';
    case Declined = 'declined';

    public static function values(): array
    {
        return array_map(static fn (self $status): string => $status->value, self::cases());
    }

    public function allowedTransitions(): array
    {
        return match ($this) {
            self::New => [self::InProgress, self::Declined],
            self::InProgress => [self::Replied, self::Accepted, self::Declined],
            self::Replied => [self::InProgress, self::Accepted, self::Declined],
            self::Accepted, self::Declined => [],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return in_array($target, $this->allowedTransitions(), true);
    }

    public function recordsExchange(): bool
    {
        return in_array($this, [self::Replied, self::Accepted, self::Declined], true);
    }
}
