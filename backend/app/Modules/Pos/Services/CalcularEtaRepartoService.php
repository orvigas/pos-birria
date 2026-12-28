<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenReparto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

final readonly class CalcularEtaRepartoService
{
    public function __construct(
        private ConfiguracionService $configuracion,
    ) {}

    /**
     * @return array{
     *     eta_min: int,
     *     eta_max: int,
     *     eta_estimada_en: Carbon,
     *     distancia_km: ?string
     * }
     */
    public function calcular(Orden $orden, ?int $repartidorUsuarioId = null, ?Carbon $ahora = null): array
    {
        $ahoraMx = ($ahora !== null ? $ahora->copy() : now('America/Mexico_City'))
            ->setTimezone('America/Mexico_City');

        $velocidadKmh = max(5.0, $this->configuracion->getFloat('reparto.velocidad_promedio_kmh', 22.0));
        $defaultMin = max(1, $this->configuracion->getInt('reparto.tiempo_traslado_default_min', 12));
        $bufferMin = max(0, $this->configuracion->getInt('reparto.buffer_operativo_min', 4));
        $holguraMin = max(1, $this->configuracion->getInt('reparto.holgura_rango_min', 6));
        $minPorParada = max(0, $this->configuracion->getInt('reparto.min_por_parada_adicional', 6));
        $factorPico = max(1.0, $this->configuracion->getFloat('reparto.factor_hora_pico', 1.15));

        $contacto = $orden->contactoWhatsapp;
        $durationSec = null;

        if ($contacto !== null && $contacto->latitud !== null && $contacto->longitud !== null) {
            $cfg = $this->configuracion->getDeliveryConfig();
            $cacheKey = sprintf(
                'wa:dist:%.4f,%.4f:%.4f,%.4f',
                $cfg['origin_lat'],
                $cfg['origin_lng'],
                (float) $contacto->latitud,
                (float) $contacto->longitud,
            );

            $cached = Cache::get($cacheKey);
            if (is_string($cached)) {
                $decoded = json_decode($cached, true);
                if (is_array($decoded) && isset($decoded['duration_sec']) && is_numeric($decoded['duration_sec'])) {
                    $durationSec = (float) $decoded['duration_sec'];
                }
            }
        }

        if ($durationSec !== null && $durationSec > 0.0) {
            $baseMin = $durationSec / 60.0;
        } elseif ($contacto !== null && $contacto->distancia_km !== null && (float) $contacto->distancia_km > 0.0) {
            $baseMin = (((float) $contacto->distancia_km) / $velocidadKmh) * 60.0;
        } else {
            $baseMin = (float) $defaultMin;
        }

        $hora = $ahoraMx->hour;
        $factor = ($hora >= 13 && $hora < 16) ? $factorPico : 1.0;

        $paradasPrevias = 0;
        if ($repartidorUsuarioId !== null) {
            $paradasPrevias = OrdenReparto::query()
                ->where('repartidor_usuario_id', $repartidorUsuarioId)
                ->where('orden_id', '!=', $orden->id)
                ->whereNotNull('tomado_en')
                ->whereNull('entregado_en')
                ->count();
        }

        $etaMin = (int) ceil(($baseMin * $factor) + ($paradasPrevias * $minPorParada) + $bufferMin);
        $etaMax = $etaMin + $holguraMin;
        $etaEstimadaEn = $ahoraMx->copy()->addMinutes((int) ceil(($etaMin + $etaMax) / 2));

        return [
            'eta_min' => $etaMin,
            'eta_max' => $etaMax,
            'eta_estimada_en' => $etaEstimadaEn,
            'distancia_km' => $contacto?->distancia_km !== null ? (string) $contacto->distancia_km : null,
        ];
    }
}
