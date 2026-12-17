<?php

declare(strict_types=1);

return [
    'enabled' => (bool) env('WHATSAPP_ENABLED', false),
    'phone_number_id' => (string) env('WHATSAPP_PHONE_NUMBER_ID', ''),
    'access_token' => (string) env('WHATSAPP_ACCESS_TOKEN', ''),
    'app_secret' => (string) env('WHATSAPP_APP_SECRET', ''),
    'verify_token' => (string) env('WHATSAPP_VERIFY_TOKEN', ''),
    'graph_version' => (string) env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
    'terminal_codigo' => (string) env('WHATSAPP_TERMINAL_CODIGO', 'CAJA-01'),
    'session_ttl_seconds' => 7200,
    'seen_ttl_seconds' => 10800,
];
