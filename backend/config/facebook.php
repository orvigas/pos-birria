<?php

declare(strict_types=1);

return [
    'graph_version' => (string) env('META_GRAPH_VERSION', 'v26.0'),
    'page_id' => (string) env('META_FACEBOOK_PAGE_ID', ''),
    'page_token' => (string) env('META_FACEBOOK_PAGE_TOKEN', ''),
    'cache_ttl_sec' => (int) env('META_FACEBOOK_CACHE_TTL', 1200),
    'stale_ttl_sec' => (int) env('META_FACEBOOK_STALE_TTL', 86400),
];
