<?php

namespace App\Http\Controllers;

use App\Models\ServiceSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Streams artwork from Sonarr / Radarr so their API key never reaches the browser.
 *
 * Only the MediaCover endpoint is reachable: the proxy must not become a way to
 * call arbitrary *arr API routes with the stored (admin) API key.
 */
class MediaProxyController extends Controller
{
    public const SERVICES = ['radarr', 'sonarr'];

    private const ALLOWED_QUERY_PARAMETERS = ['lastWrite', 'width', 'height'];

    private const ALLOWED_CONTENT_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif'];

    public function __invoke(Request $request, string $service, string $path): Response
    {
        if (! auth()->check() && ! $request->hasValidSignature()) {
            abort(403);
        }

        $coverPath = $this->normalizeCoverPath($path);

        if ($coverPath === null) {
            abort(404);
        }

        $settings = ServiceSetting::where('service_name', $service)->where('is_active', true)->first();

        if (! $settings?->base_url) {
            abort(404);
        }

        $query = collect($request->query())
            ->only(self::ALLOWED_QUERY_PARAMETERS)
            ->filter(fn ($value) => is_scalar($value))
            ->all();

        try {
            $response = Http::withHeaders(['X-Api-Key' => $settings->api_key])
                ->timeout(15)
                ->withoutRedirecting()
                ->get(rtrim($settings->base_url, '/').'/api/v3/'.$coverPath, $query);
        } catch (Throwable $exception) {
            Log::warning("Media proxy ($service) unreachable: ".$exception->getMessage());
            abort(502);
        }

        $contentType = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));

        if (! $response->successful() || ! in_array($contentType, self::ALLOWED_CONTENT_TYPES, true)) {
            abort($response->status() === 404 ? 404 : 502);
        }

        return response($response->body(), 200, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /**
     * Accepts "MediaCover/12/poster.jpg" (optionally prefixed by "api/v3/" or a URL base) and rejects anything else.
     */
    private function normalizeCoverPath(string $path): ?string
    {
        $path = rawurldecode($path);

        // Arr instances served under a URL base return covers as "/<urlBase>/MediaCover/...".
        if (! preg_match('#(?:^|/)(MediaCover/[A-Za-z0-9_\-/]+\.(?:jpe?g|png|webp|gif|avif))$#i', $path, $matches)) {
            return null;
        }

        $path = $matches[1];

        if (str_contains($path, '..') || str_contains($path, '//')) {
            return null;
        }

        return $path;
    }
}
