<?php

namespace App\Enums;

enum RequestStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Completed = 'completed';
    case Archived = 'archived';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('app.statuses.draft'),
            self::Active => __('app.statuses.active'),
            self::Completed => __('app.statuses.completed'),
            self::Archived => __('app.statuses.archived'),
            self::Cancelled => __('app.statuses.cancelled'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'slate',
            self::Active => 'sky',
            self::Completed => 'emerald',
            self::Archived => 'slate',
            self::Cancelled => 'rose',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Draft, self::Active], true);
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
