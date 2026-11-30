<?php

namespace App\Jobs;

use App\Enums\NotificationCategory;
use App\Services\MediaStack\ReleaseCalendar;
use App\Services\Notifications\StackNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Morning push for every requested title released today (movie release or new episode).
 */
class SendReleaseDayNotifications implements ShouldQueue
{
    use Queueable;

    public function handle(ReleaseCalendar $calendar, StackNotifier $notifier): void
    {
        $today = now()->timezone(config('app.timezone'));

        collect($calendar->requestedReleasesOn($today))
            // Several episodes of the same show on the same day: one notification.
            ->groupBy(fn (array $event) => $event['type'].'|'.$event['title'])
            ->each(function ($events) use ($notifier, $today) {
                $first = $events->first();
                $key = 'corearr:release-notified:'.md5($today->toDateString().'|'.$first['type'].'|'.$first['title']);

                if (! Cache::add($key, true, now()->addDays(2))) {
                    return;
                }

                $what = $events->count() > 1
                    ? trans_choice('messages.release_day_episodes', $events->count(), ['count' => $events->count()])
                    : $first['subtitle'];

                $body = trim($what.($first['requestedBy'] ? ' · '.__('messages.requested_by_user', ['user' => $first['requestedBy']]) : ''));

                $notifier->send(
                    NotificationCategory::ReleaseDay,
                    __('messages.release_day_title', ['title' => $first['title']]),
                    $body,
                    route('calendar', absolute: false),
                    'release-'.md5($first['title']),
                );
            });
    }
}
