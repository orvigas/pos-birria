<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class PaginationHelper
{
    public const DEFAULT_PER_PAGE = 25;

    public const MAX_PER_PAGE = 100;

    public static function resolvePerPage(Request $request, int $default = self::DEFAULT_PER_PAGE, int $max = self::MAX_PER_PAGE): int
    {
        $requested = $request->integer('per_page', $default);

        return max(1, min($requested, $max));
    }

    /** @param array<string, ?string> $links */
    public static function appendLinkHeader(JsonResponse $response, array $links): JsonResponse
    {
        $parts = [];
        foreach ($links as $rel => $url) {
            if (is_string($url) && $url !== '') {
                $parts[] = "<{$url}>; rel=\"{$rel}\"";
            }
        }

        if ($parts !== []) {
            $response->headers->set('Link', implode(', ', $parts));
        }

        return $response;
    }
}
