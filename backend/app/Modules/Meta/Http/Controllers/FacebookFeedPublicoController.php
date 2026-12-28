<?php

declare(strict_types=1);

namespace App\Modules\Meta\Http\Controllers;

use App\Modules\Meta\Services\FacebookFeedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final readonly class FacebookFeedPublicoController
{
    public function __construct(
        private FacebookFeedService $feedService,
    ) {}

    public function __invoke(Request $request): JsonResponse|Response
    {
        $limite = max(1, min(12, (int) $request->query('limit', '6')));
        $feed = $this->feedService->obtenerFeed($limite);

        $hash = substr(sha1((string) json_encode($feed, JSON_THROW_ON_ERROR)), 0, 16);
        $etag = "W/\"fb-feed-{$hash}\"";
        $headers = [
            'ETag' => $etag,
            'Cache-Control' => 'public, max-age=120',
            'Vary' => 'Accept',
        ];

        $ifNoneMatch = trim((string) $request->header('If-None-Match', ''));
        if ($ifNoneMatch === $etag || $ifNoneMatch === substr($etag, 2)) {
            return response('', 304)->withHeaders($headers);
        }

        return response()->json(['data' => $feed])->withHeaders($headers);
    }
}
