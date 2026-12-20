<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Services\Notifications\StackNotifier;
use App\Services\Webhooks\ArrWebhookTranslator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ArrWebhookController extends Controller
{
    public const TOKEN_KEY = 'webhooks.token';

    public function __invoke(Request $request, string $service, string $token, ArrWebhookTranslator $translator, StackNotifier $notifier): JsonResponse
    {
        $expectedToken = AppSetting::getValue(self::TOKEN_KEY);

        if ($expectedToken === null || ! hash_equals($expectedToken, $token)) {
            Log::warning("Webhook refused (invalid token) for $service from ".$request->ip(), ['logivelle_stream' => 'security']);
            abort(404);
        }

        $alert = $translator->translate($service, $request->json()->all());

        if ($alert !== null) {
            $notifier->send($alert['category'], $alert['title'], $alert['body'], $alert['url'], $alert['tag']);
        }

        return response()->json(['received' => true]);
    }

    public static function token(): string
    {
        return AppSetting::getOrCreate(self::TOKEN_KEY, fn () => Str::random(48));
    }

    public static function rotateToken(): string
    {
        $token = Str::random(48);
        AppSetting::putValue(self::TOKEN_KEY, $token);

        return $token;
    }
}
