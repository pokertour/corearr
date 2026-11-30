<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Models\User;
use App\Notifications\StackAlert;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Broadcasts an alert to every user (CoreArr is a single-household admin tool).
 */
class StackNotifier
{
    public function send(
        NotificationCategory $category,
        string $title,
        string $body,
        ?string $url = null,
        ?string $tag = null,
    ): void {
        try {
            Notification::send(User::all(), new StackAlert($category, $title, $body, $url, tag: $tag));
        } catch (Throwable $exception) {
            Log::warning('CoreArr notification failed: '.$exception->getMessage(), ['category' => $category->value]);
        }
    }

    public function sendTo(User $user, StackAlert $alert): void
    {
        $user->notify($alert);
    }
}
