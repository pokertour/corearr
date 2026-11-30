<?php

namespace App\Enums;

/**
 * Availability of a title in Jellyseerr (mediaInfo.status).
 */
enum JellyseerrMediaStatus: int
{
    case Unknown = 1;
    case Pending = 2;
    case Processing = 3;
    case PartiallyAvailable = 4;
    case Available = 5;
    case Deleted = 6;

    public function label(): string
    {
        return __('messages.js_media_status_'.$this->value);
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Available => 'bg-emerald-500 text-white',
            self::PartiallyAvailable => 'bg-teal-500 text-white',
            self::Processing => 'bg-sky-500 text-white',
            self::Pending => 'bg-amber-500 text-white',
            self::Unknown, self::Deleted => 'bg-zinc-600 text-white',
        };
    }

    /**
     * Whether a new request still makes sense for this title.
     */
    public function isRequestable(): bool
    {
        return in_array($this, [self::Unknown, self::Deleted, self::PartiallyAvailable], true);
    }
}
