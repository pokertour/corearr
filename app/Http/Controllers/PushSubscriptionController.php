<?php

namespace App\Http\Controllers;

use App\Enums\NotificationCategory;
use App\Http\Requests\StorePushSubscriptionRequest;
use App\Notifications\StackAlert;
use App\Services\Notifications\StackNotifier;
use App\Services\Notifications\VapidKeys;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use NotificationChannels\WebPush\PushSubscription;

class PushSubscriptionController extends Controller
{
    public function show(VapidKeys $vapidKeys): JsonResponse
    {
        return response()->json([
            'publicKey' => $vapidKeys->publicKey(),
            'subscriptions' => auth()->user()->pushSubscriptions()->count(),
        ]);
    }

    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        $endpoint = $request->validated('endpoint');

        // An endpoint is unique per browser: never let one account hijack another account's subscription.
        $existing = PushSubscription::findByEndpoint($endpoint);
        if ($existing && ! $existing->subscribable?->is($request->user())) {
            $existing->delete();
        }

        $request->user()->updatePushSubscription(
            $endpoint,
            $request->validated('keys.p256dh'),
            $request->validated('keys.auth'),
            $request->validated('contentEncoding') ?? 'aes128gcm',
        );

        return response()->json(['subscribed' => true], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
        ]);

        $request->user()->deletePushSubscription($validated['endpoint']);

        return response()->json(['subscribed' => false]);
    }

    public function test(StackNotifier $notifier): JsonResponse
    {
        $notifier->sendTo(auth()->user(), new StackAlert(
            NotificationCategory::System,
            __('messages.push_test_title'),
            __('messages.push_test_body'),
            route('dashboard', absolute: false),
        ));

        return response()->json(['sent' => true]);
    }
}
