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
    // IA opcional del bot: API compatible con OpenAI. La URL y la llave nunca se editan desde Admin.
    'nlu_base_url' => (string) env('NLU_BASE_URL', 'https://openrouter.ai/api/v1') ?: 'https://openrouter.ai/api/v1',
    'nlu_api_key' => (string) env('NLU_API_KEY', ''),
    'session_ttl_seconds' => 7200,
    'seen_ttl_seconds' => 10800,
];
