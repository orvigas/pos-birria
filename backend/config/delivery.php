<?php

declare(strict_types=1);

return [
    'origin_lat' => (float) env('DELIVERY_ORIGIN_LAT', 18.81823603166285),
    'origin_lng' => (float) env('DELIVERY_ORIGIN_LNG', -98.96914471124853),
    'origin_address' => (string) env('DELIVERY_ORIGIN_ADDRESS', 'Birriería El Muñeco, Cuautla, Morelos'),
    'max_km' => (float) env('DELIVERY_MAX_KM', 8.0),
    'haversine_factor' => (float) env('DELIVERY_HAVERSINE_FACTOR', 1.30),
    'ors_api_key' => (string) env('DELIVERY_ORS_API_KEY', ''),
    'tracking_base_url' => (string) env('DELIVERY_TRACKING_BASE_URL', 'https://birriaelmuneco.com'),
    'tiers' => [
        ['max_km' => 2.0, 'fee_mxn' => (string) env('DELIVERY_FEE_2KM', '20.00')],
        ['max_km' => 4.0, 'fee_mxn' => (string) env('DELIVERY_FEE_4KM', '35.00')],
        ['max_km' => 6.0, 'fee_mxn' => (string) env('DELIVERY_FEE_6KM', '50.00')],
        ['max_km' => 8.0, 'fee_mxn' => (string) env('DELIVERY_FEE_8KM', '70.00')],
    ],
];
