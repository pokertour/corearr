<?php

namespace App\Enums;

/**
 * Approval state of a Jellyseerr request.
 */
enum JellyseerrRequestStatus: int
{
    case Pending = 1;
    case Approved = 2;
    case Declined = 3;
    case Failed = 4;
    case Completed = 5;

    public function label(): string
    {
        return __('messages.js_request_status_'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
            self::Approved => 'bg-sky-500/15 text-sky-600 dark:text-sky-400',
            self::Declined => 'bg-zinc-500/15 text-zinc-500',
            self::Failed => 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
            self::Completed => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
        };
    }
}
