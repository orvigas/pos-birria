<?php

declare(strict_types=1);

return [
    'subject' => (string) env('VAPID_SUBJECT', 'mailto:admin@birriaelmuneco.com'),
    'public_key' => (string) env('VAPID_PUBLIC_KEY', ''),
    'private_key' => (string) env('VAPID_PRIVATE_KEY', ''),
];
