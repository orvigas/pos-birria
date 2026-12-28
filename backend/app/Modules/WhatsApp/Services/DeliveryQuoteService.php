<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

use App\Modules\Configuracion\Services\ConfiguracionService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class DeliveryQuoteService
{
    private const CACHE_TTL_SECONDS = 604800; // 7 días

    public function __construct(
        private ConfiguracionService $configuracion,
    ) {}

    /**
     * @return array{
     *     ok: bool,
     *     within_range: bool,
     *     distance_km: float,
     *     fee_mxn: string,
     *     lat: float,
     *     lng: float,
     *     address: string,
     *     maps_url: string,
     *     source: string,
     *     duration_sec: ?int
     * }
     */
    public function quoteFromCoordinates(float $lat, float $lng, ?string $addressLabel = null): array
    {
        $cfg = $this->configuracion->getDeliveryConfig();
        $originLat = $cfg['origin_lat'];
        $originLng = $cfg['origin_lng'];
        $maxKm = $cfg['max_km'];

        $cacheKey = sprintf('wa:dist:%.4f,%.4f:%.4f,%.4f', $originLat, $originLng, $lat, $lng);
        $cached = Cache::get($cacheKey);

        $distanceKm = null;
        $source = 'haversine';
        $durationSec = null;

        if (is_string($cached)) {
            $decoded = json_decode($cached, true);
            if (is_array($decoded) && isset($decoded['km'], $decoded['source']) && is_numeric($decoded['km']) && is_string($decoded['source'])) {
                $distanceKm = (float) $decoded['km'];
                $source = $decoded['source'];
                if (isset($decoded['duration_sec']) && is_numeric($decoded['duration_sec'])) {
                    $durationSec = (int) round((float) $decoded['duration_sec']);
                }
            }
        }

        if ($distanceKm === null) {
            $orsSummary = $this->fetchOrsDrivingSummary($originLat, $originLng, $lat, $lng);
            if ($orsSummary !== null) {
                $distanceKm = $orsSummary['km'];
                $durationSec = $orsSummary['duration_sec'];
                $source = 'ors';
            } else {
                $factor = $cfg['haversine_factor'];
                $distanceKm = round($this->haversineKm($originLat, $originLng, $lat, $lng) * $factor, 2);
                $source = 'haversine';
            }

            $cachePayload = ['km' => $distanceKm, 'source' => $source];
            if ($durationSec !== null) {
                $cachePayload['duration_sec'] = $durationSec;
            }

            Cache::put(
                $cacheKey,
                (string) json_encode($cachePayload, JSON_THROW_ON_ERROR),
                self::CACHE_TTL_SECONDS,
            );
        }

        $withinRange = $distanceKm <= $maxKm;
        $feeMxn = $withinRange ? $this->resolveTierFee($distanceKm, $cfg['tiers']) : '0.00';
        $mapsUrl = sprintf('https://maps.google.com/?q=%.6f,%.6f', $lat, $lng);

        return [
            'ok' => true,
            'within_range' => $withinRange,
            'distance_km' => $distanceKm,
            'fee_mxn' => $feeMxn,
            'lat' => $lat,
            'lng' => $lng,
            'address' => $addressLabel !== null && trim($addressLabel) !== '' ? trim($addressLabel) : 'Ubicación GPS',
            'maps_url' => $mapsUrl,
            'source' => $source,
            'duration_sec' => $durationSec,
        ];
    }

    /**
     * @return array{
     *     ok: bool,
     *     within_range: bool,
     *     distance_km: float,
     *     fee_mxn: string,
     *     lat: float,
     *     lng: float,
     *     address: string,
     *     maps_url: string,
     *     source: string,
     *     duration_sec: ?int
     * }
     */
    public function quoteFromAddress(string $addressText): array
    {
        $clean = trim($addressText);
        if ($clean === '') {
            return $this->emptyFailure();
        }

        $cfg = $this->configuracion->getDeliveryConfig();
        $originLat = $cfg['origin_lat'];
        $originLng = $cfg['origin_lng'];
        $ciudad = $cfg['ciudad_geocoding'];

        $cacheKey = 'wa:geo:'.sha1(mb_strtolower($ciudad.'|'.$clean));
        $coords = null;
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            $decoded = json_decode($cached, true);
            if (is_array($decoded) && isset($decoded['lat'], $decoded['lng']) && is_numeric($decoded['lat']) && is_numeric($decoded['lng'])) {
                $coords = ['lat' => (float) $decoded['lat'], 'lng' => (float) $decoded['lng']];
            }
        }

        if ($coords === null) {
            $firstCityWord = mb_strtolower(trim(explode(',', $ciudad)[0]));
            $queryWithCity = $firstCityWord !== '' && str_contains(mb_strtolower($clean), $firstCityWord)
                ? $clean
                : "{$clean}, {$ciudad}";

            $coords = $this->geocodeViaOrs($queryWithCity, $originLat, $originLng)
                ?? $this->geocodeViaPhoton($queryWithCity, $originLat, $originLng)
                ?? $this->geocodeViaNominatim($queryWithCity, $originLat, $originLng);

            if ($coords !== null) {
                // Descartar falsos positivos fuera de la región (> 25 km en línea recta)
                if ($this->haversineKm($originLat, $originLng, $coords['lat'], $coords['lng']) > 25.0) {
                    $coords = null;
                } else {
                    Cache::put($cacheKey, (string) json_encode($coords, JSON_THROW_ON_ERROR), self::CACHE_TTL_SECONDS);
                }
            }
        }

        if ($coords === null) {
            return $this->emptyFailure();
        }

        return $this->quoteFromCoordinates($coords['lat'], $coords['lng'], $clean);
    }

    /**
     * @param  ?list<array{max_km: float, fee_mxn: string}>  $overrideTiers
     */
    public function resolveTierFee(float $distanceKm, ?array $overrideTiers = null): string
    {
        $tiers = $overrideTiers ?? $this->configuracion->getDeliveryConfig()['tiers'];

        foreach ($tiers as $tier) {
            if ($distanceKm <= (float) $tier['max_km']) {
                return bcadd((string) $tier['fee_mxn'], '0', 2);
            }
        }

        $last = end($tiers);

        return is_array($last) ? bcadd((string) $last['fee_mxn'], '0', 2) : '70.00';
    }

    public function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earthRadiusKm = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * (sin($dLng / 2) ** 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return $earthRadiusKm * $c;
    }

    /**
     * @return ?array{km: float, duration_sec: ?int}
     */
    private function fetchOrsDrivingSummary(float $oLat, float $oLng, float $dLat, float $dLng): ?array
    {
        $apiKey = (string) config('delivery.ors_api_key', '');
        if ($apiKey === '') {
            return null;
        }

        try {
            $resp = Http::withHeaders(['Authorization' => $apiKey])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(4)
                ->post('https://api.openrouteservice.org/v2/directions/driving-car/json', [
                    'coordinates' => [
                        [$oLng, $oLat],
                        [$dLng, $dLat],
                    ],
                ]);

            if (! $resp->successful()) {
                return null;
            }

            $meters = $resp->json('routes.0.summary.distance');
            if (! is_numeric($meters)) {
                return null;
            }

            $duration = $resp->json('routes.0.summary.duration');
            $durationSec = is_numeric($duration) ? (int) round((float) $duration) : null;

            return [
                'km' => round(((float) $meters) / 1000.0, 2),
                'duration_sec' => $durationSec,
            ];
        } catch (Throwable $e) {
            Log::info('ORS routing unavailable; falling back to Haversine.', ['reason' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * @return ?array{lat: float, lng: float}
     */
    private function geocodeViaOrs(string $query, float $originLat, float $originLng): ?array
    {
        $apiKey = (string) config('delivery.ors_api_key', '');
        if ($apiKey === '') {
            return null;
        }

        try {
            $resp = Http::acceptJson()
                ->connectTimeout(3)
                ->timeout(4)
                ->get('https://api.openrouteservice.org/geocode/search', [
                    'api_key' => $apiKey,
                    'text' => $query,
                    'boundary.country' => 'MX',
                    'boundary.circle.lat' => $originLat,
                    'boundary.circle.lon' => $originLng,
                    'boundary.circle.radius' => 15,
                    'size' => 1,
                ]);

            if (! $resp->successful()) {
                return null;
            }

            $coords = $resp->json('features.0.geometry.coordinates');
            if (is_array($coords) && count($coords) >= 2 && is_numeric($coords[0]) && is_numeric($coords[1])) {
                return ['lat' => (float) $coords[1], 'lng' => (float) $coords[0]];
            }
        } catch (Throwable) {
            // Fallback a Photon
        }

        return null;
    }

    /**
     * @return ?array{lat: float, lng: float}
     */
    private function geocodeViaPhoton(string $query, float $originLat, float $originLng): ?array
    {
        try {
            $resp = Http::withHeaders(['User-Agent' => 'PosBirriaElMuneco/1.0'])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(4)
                ->get('https://photon.komoot.io/api/', [
                    'q' => $query,
                    'lat' => $originLat,
                    'lon' => $originLng,
                    'limit' => 1,
                ]);

            if (! $resp->successful()) {
                return null;
            }

            $coords = $resp->json('features.0.geometry.coordinates');
            if (is_array($coords) && count($coords) >= 2 && is_numeric($coords[0]) && is_numeric($coords[1])) {
                return ['lat' => (float) $coords[1], 'lng' => (float) $coords[0]];
            }
        } catch (Throwable) {
            // Fallback a Nominatim
        }

        return null;
    }

    /**
     * @return ?array{lat: float, lng: float}
     */
    private function geocodeViaNominatim(string $query, float $originLat, float $originLng): ?array
    {
        try {
            $viewbox = sprintf(
                '%.4f,%.4f,%.4f,%.4f',
                $originLng - 0.15,
                $originLat + 0.15,
                $originLng + 0.15,
                $originLat - 0.15,
            );
            $resp = Http::withHeaders(['User-Agent' => 'PosBirriaElMuneco/1.0 (+https://birriaelmuneco.com)'])
                ->acceptJson()
                ->connectTimeout(3)
                ->timeout(4)
                ->get('https://nominatim.openstreetmap.org/search', [
                    'q' => $query,
                    'format' => 'json',
                    'countrycodes' => 'mx',
                    'viewbox' => $viewbox,
                    'bounded' => 1,
                    'limit' => 1,
                ]);

            if (! $resp->successful()) {
                return null;
            }

            $lat = $resp->json('0.lat');
            $lon = $resp->json('0.lon');
            if (is_numeric($lat) && is_numeric($lon)) {
                return ['lat' => (float) $lat, 'lng' => (float) $lon];
            }
        } catch (Throwable) {
            // Sin geocodificación disponible
        }

        return null;
    }

    /**
     * @return array{
     *     ok: bool,
     *     within_range: bool,
     *     distance_km: float,
     *     fee_mxn: string,
     *     lat: float,
     *     lng: float,
     *     address: string,
     *     maps_url: string,
     *     source: string,
     *     duration_sec: ?int
     * }
     */
    private function emptyFailure(): array
    {
        return [
            'ok' => false,
            'within_range' => false,
            'distance_km' => 0.0,
            'fee_mxn' => '0.00',
            'lat' => 0.0,
            'lng' => 0.0,
            'address' => '',
            'maps_url' => '',
            'source' => 'none',
            'duration_sec' => null,
        ];
    }
}
