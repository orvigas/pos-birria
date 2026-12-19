<?php

declare(strict_types=1);

namespace App\Modules\Configuracion\Services;

use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Support\ConfiguracionCacheVersion;
use Illuminate\Support\Facades\Cache;
use Throwable;

final readonly class ConfiguracionService
{
    /**
     * @return array<string, string>
     */
    public function allMap(): array
    {
        $version = ConfiguracionCacheVersion::current();
        $cacheKey = "configuracion:mapa:v{$version}";

        try {
            /** @var array<string, string> $map */
            $map = Cache::remember($cacheKey, now()->addMinutes(15), static function (): array {
                $rows = ConfiguracionParametro::query()
                    ->where('activo', true)
                    ->whereHas('seccion', static fn ($q) => $q->where('activo', true))
                    ->get(['llave', 'valor', 'valor_default']);

                $result = [];
                foreach ($rows as $row) {
                    $result[$row->llave] = $row->valorEfectivo();
                }

                return $result;
            });

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array<string, string>
     */
    public function publicMap(): array
    {
        $version = ConfiguracionCacheVersion::current();
        $cacheKey = "configuracion:publico:v{$version}";

        try {
            /** @var array<string, string> $map */
            $map = Cache::remember($cacheKey, now()->addMinutes(15), static function (): array {
                $rows = ConfiguracionParametro::query()
                    ->where('activo', true)
                    ->where('es_publico', true)
                    ->whereHas('seccion', static fn ($q) => $q->where('activo', true))
                    ->get(['llave', 'valor', 'valor_default']);

                $result = [];
                foreach ($rows as $row) {
                    $result[$row->llave] = $row->valorEfectivo();
                }

                return $result;
            });

            return $map;
        } catch (Throwable) {
            return [];
        }
    }

    public function getString(string $llave, string $default = ''): string
    {
        $map = $this->allMap();
        if (isset($map[$llave]) && $map[$llave] !== '') {
            return $map[$llave];
        }

        return $default;
    }

    public function getBool(string $llave, bool $default = false): bool
    {
        $map = $this->allMap();
        if (! isset($map[$llave]) || $map[$llave] === '') {
            return $default;
        }

        $val = mb_strtolower(trim($map[$llave]));

        return in_array($val, ['1', 'true', 'si', 'sí', 'yes', 'on'], true);
    }

    public function getFloat(string $llave, float $default = 0.0): float
    {
        $map = $this->allMap();
        if (isset($map[$llave]) && is_numeric($map[$llave])) {
            return (float) $map[$llave];
        }

        return $default;
    }

    public function getInt(string $llave, int $default = 0): int
    {
        $map = $this->allMap();
        if (isset($map[$llave]) && is_numeric($map[$llave])) {
            return (int) $map[$llave];
        }

        return $default;
    }

    /**
     * @return array{
     *     origin_lat: float,
     *     origin_lng: float,
     *     origin_address: string,
     *     ciudad_geocoding: string,
     *     max_km: float,
     *     haversine_factor: float,
     *     tiers: list<array{max_km: float, fee_mxn: string}>
     * }
     */
    public function getDeliveryConfig(): array
    {
        $fallbackLat = (float) config('delivery.origin_lat', 18.81823603166285);
        $fallbackLng = (float) config('delivery.origin_lng', -98.96914471124853);
        $fallbackAddress = (string) config('delivery.origin_address', 'Birriería El Muñeco, Cuautla, Morelos');
        $fallbackMaxKm = (float) config('delivery.max_km', 8.0);
        $fallbackFactor = (float) config('delivery.haversine_factor', 1.30);

        return [
            'origin_lat' => $this->getFloat('negocio.latitud', $fallbackLat),
            'origin_lng' => $this->getFloat('negocio.longitud', $fallbackLng),
            'origin_address' => $this->getString('negocio.direccion', $fallbackAddress),
            'ciudad_geocoding' => $this->getString('negocio.ciudad_geocoding', 'Cuautla, Morelos, Mexico'),
            'max_km' => $this->getFloat('envios.max_km', $fallbackMaxKm),
            'haversine_factor' => $this->getFloat('envios.haversine_factor', $fallbackFactor),
            'tiers' => [
                ['max_km' => 2.0, 'fee_mxn' => bcadd($this->getString('envios.tarifa_2km', '20.00'), '0', 2)],
                ['max_km' => 4.0, 'fee_mxn' => bcadd($this->getString('envios.tarifa_4km', '35.00'), '0', 2)],
                ['max_km' => 6.0, 'fee_mxn' => bcadd($this->getString('envios.tarifa_6km', '50.00'), '0', 2)],
                ['max_km' => 8.0, 'fee_mxn' => bcadd($this->getString('envios.tarifa_8km', '70.00'), '0', 2)],
            ],
        ];
    }

    /**
     * @return array{
     *     banco: string,
     *     titular: string,
     *     clabe: string,
     *     numero_cuenta: string,
     *     numero_tarjeta: string,
     *     instrucciones: string,
     *     configurada: bool
     * }
     */
    public function getBankAccountConfig(): array
    {
        $banco = $this->getString('pagos.banco', '');
        $titular = $this->getString('pagos.titular', '');
        $clabe = $this->getString('pagos.clabe', '');
        $cuenta = $this->getString('pagos.numero_cuenta', '');
        $tarjeta = $this->getString('pagos.numero_tarjeta', '');
        $instrucciones = $this->getString(
            'pagos.instrucciones',
            'Envía foto o PDF de tu comprobante aquí mismo para validar tu pago y comenzar a preparar tu pedido.',
        );

        $configurada = $clabe !== '' || $tarjeta !== '' || $cuenta !== '';

        return [
            'banco' => $banco,
            'titular' => $titular,
            'clabe' => $clabe,
            'numero_cuenta' => $cuenta,
            'numero_tarjeta' => $tarjeta,
            'instrucciones' => $instrucciones,
            'configurada' => $configurada,
        ];
    }

    /**
     * @return array{
     *     tiempo_base_min: int,
     *     umbral_items_base: int,
     *     minutos_por_item_extra: int,
     *     rango_holgura_min: int,
     *     tiempo_max_min: int,
     *     minutos_extra_envio: int
     * }
     */
    public function getPrepTimeConfig(): array
    {
        return [
            'tiempo_base_min' => max(5, $this->getInt('preparacion.tiempo_base_min', 15)),
            'umbral_items_base' => max(1, $this->getInt('preparacion.umbral_items_base', 4)),
            'minutos_por_item_extra' => max(0, $this->getInt('preparacion.minutos_por_item_extra', 2)),
            'rango_holgura_min' => max(0, $this->getInt('preparacion.rango_holgura_min', 5)),
            'tiempo_max_min' => max(15, $this->getInt('preparacion.tiempo_max_min', 45)),
            'minutos_extra_envio' => max(0, $this->getInt('preparacion.minutos_extra_envio', 10)),
        ];
    }

    public function invalidateCache(bool $affectsPublic = false): void
    {
        ConfiguracionCacheVersion::bump();
        if ($affectsPublic) {
            CatalogoCacheVersion::bump();
        }
    }
}
