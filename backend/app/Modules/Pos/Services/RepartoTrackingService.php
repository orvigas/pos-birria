<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenReparto;
use App\Modules\Pos\Models\RepartidorEstado;
use App\Modules\Pos\Models\RepartoUbicacion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

final readonly class RepartoTrackingService
{
    public function __construct(
        private ConfiguracionService $configuracion,
        private AsignarRepartidorService $asignarRepartidor,
    ) {}

    public function obtenerMiEstado(Usuario $usuario): RepartidorEstado
    {
        /** @var RepartidorEstado $row */
        $row = RepartidorEstado::query()->firstOrCreate(
            ['usuario_id' => $usuario->id],
            [
                'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
                'disponible_desde' => now(),
                'tracking_token' => (string) Str::uuid(),
                'actualizado_en' => now(),
            ],
        );

        return $row;
    }

    public function cambiarEstado(Usuario $usuario, string $nuevoEstado): RepartidorEstado
    {
        $permitidos = [
            RepartidorEstado::ESTADO_DISPONIBLE,
            RepartidorEstado::ESTADO_EN_PAUSA,
            RepartidorEstado::ESTADO_FUERA_TURNO,
        ];

        if (! in_array($nuevoEstado, $permitidos, true)) {
            throw new DomainProblemException(422, 'ESTADO_REPARTIDOR_INVALIDO', 'Estado de repartidor inválido.');
        }

        if ($this->asignarRepartidor->contarActivas($usuario->id) > 0) {
            throw new DomainProblemException(
                409,
                'REPARTO_EN_RUTA_ACTIVO',
                'No puedes cambiar tu estado manualmente mientras tienes un pedido en ruta.',
            );
        }

        $actual = RepartidorEstado::query()->find($usuario->id);
        $now = now();

        if ($actual === null) {
            return RepartidorEstado::query()->create([
                'usuario_id' => $usuario->id,
                'estado' => $nuevoEstado,
                'disponible_desde' => $nuevoEstado === RepartidorEstado::ESTADO_DISPONIBLE ? $now : null,
                'tracking_token' => (string) Str::uuid(),
                'actualizado_en' => $now,
            ]);
        }

        $disponibleDesde = $actual->disponible_desde;
        if ($nuevoEstado === RepartidorEstado::ESTADO_DISPONIBLE && $actual->estado !== RepartidorEstado::ESTADO_DISPONIBLE) {
            $disponibleDesde = $now;
        }

        $actual->update([
            'estado' => $nuevoEstado,
            'disponible_desde' => $disponibleDesde,
            'actualizado_en' => $now,
        ]);

        return $actual->refresh();
    }

    public function regenerarTokenTracking(Usuario $usuario): RepartidorEstado
    {
        $actual = $this->obtenerMiEstado($usuario);
        $actual->update([
            'tracking_token' => (string) Str::uuid(),
            'actualizado_en' => now(),
        ]);

        return $actual->refresh();
    }

    /**
     * @return array{latitud: float, longitud: float, precision_m: ?float, velocidad_mps: ?float, actualizado_en: string, orden_id: ?int}
     */
    public function registrarUbicacion(
        Usuario $usuario,
        float $latitud,
        float $longitud,
        ?float $precisionM = null,
        ?float $velocidadMps = null,
    ): array {
        /** @var ?OrdenReparto $activa */
        $activa = OrdenReparto::query()
            ->where('repartidor_usuario_id', $usuario->id)
            ->whereNotNull('tomado_en')
            ->whereNull('entregado_en')
            ->orderByDesc('tomado_en')
            ->first();

        $ahora = now();
        $payload = [
            'latitud' => round($latitud, 7),
            'longitud' => round($longitud, 7),
            'precision_m' => $precisionM !== null ? round($precisionM, 2) : null,
            'velocidad_mps' => $velocidadMps !== null ? round($velocidadMps, 2) : null,
            'actualizado_en' => $ahora->toIso8601String(),
            'orden_id' => $activa?->orden_id,
        ];

        Cache::put("reparto:ubicacion:{$usuario->id}", $payload, 300);

        RepartoUbicacion::query()->create([
            'orden_id' => $activa?->orden_id,
            'repartidor_usuario_id' => $usuario->id,
            'latitud' => number_format($payload['latitud'], 7, '.', ''),
            'longitud' => number_format($payload['longitud'], 7, '.', ''),
            'precision_m' => $payload['precision_m'] !== null ? number_format($payload['precision_m'], 2, '.', '') : null,
            'velocidad_mps' => $payload['velocidad_mps'] !== null ? number_format($payload['velocidad_mps'], 2, '.', '') : null,
            'registrado_en' => $ahora,
        ]);

        return $payload;
    }

    /**
     * @return array{latitud: float, longitud: float, precision_m: ?float, velocidad_mps: ?float, actualizado_en: string, orden_id: ?int}
     */
    public function registrarDesdeOsmand(
        string $token,
        float $latitud,
        float $longitud,
        ?float $velocidadMps = null,
        ?float $precisionM = null,
    ): array {
        if (! Str::isUuid($token)) {
            throw new DomainProblemException(403, 'TRACKING_TOKEN_INVALIDO', 'Token de rastreo inválido.');
        }

        /** @var ?RepartidorEstado $estado */
        $estado = RepartidorEstado::query()
            ->with('usuario')
            ->where('tracking_token', $token)
            ->first();

        if ($estado === null || $estado->usuario === null || ! $estado->usuario->activo) {
            throw new DomainProblemException(403, 'TRACKING_TOKEN_INVALIDO', 'Token de rastreo inválido o inactivo.');
        }

        return $this->registrarUbicacion($estado->usuario, $latitud, $longitud, $precisionM, $velocidadMps);
    }

    /**
     * @return array<string, mixed>
     */
    public function obtenerRastreoPublico(string $rutaToken): array
    {
        if (! Str::isUuid($rutaToken)) {
            throw new DomainProblemException(404, 'RASTREO_NO_ENCONTRADO', 'Enlace de rastreo inválido.');
        }

        /** @var ?OrdenReparto $reparto */
        $reparto = OrdenReparto::query()
            ->with(['orden.contactoWhatsapp', 'repartidor'])
            ->where('ruta_token', $rutaToken)
            ->first();

        if ($reparto === null || $reparto->orden === null) {
            throw new DomainProblemException(404, 'RASTREO_NO_ENCONTRADO', 'Enlace de rastreo no encontrado.');
        }

        $orden = $reparto->orden;
        if ($orden->estado_operativo !== Orden::OPERATIVO_EN_REPARTO || $reparto->entregado_en !== null) {
            throw new DomainProblemException(410, 'RASTREO_FINALIZADO', 'Este pedido ya fue entregado o cancelado.');
        }

        $ubicacionActual = null;
        if ($reparto->repartidor_usuario_id !== null) {
            $cached = Cache::get("reparto:ubicacion:{$reparto->repartidor_usuario_id}");
            if (is_array($cached) && isset($cached['latitud'], $cached['longitud'], $cached['actualizado_en'])) {
                $ubicacionActual = [
                    'latitud' => (float) $cached['latitud'],
                    'longitud' => (float) $cached['longitud'],
                    'actualizado_en' => (string) $cached['actualizado_en'],
                ];
            } else {
                /** @var ?RepartoUbicacion $ultimaDb */
                $ultimaDb = RepartoUbicacion::query()
                    ->where('repartidor_usuario_id', $reparto->repartidor_usuario_id)
                    ->orderByDesc('registrado_en')
                    ->first();

                if ($ultimaDb !== null) {
                    $ubicacionActual = [
                        'latitud' => (float) $ultimaDb->latitud,
                        'longitud' => (float) $ultimaDb->longitud,
                        'actualizado_en' => $ultimaDb->registrado_en->toIso8601String(),
                    ];
                }
            }
        }

        $cfg = $this->configuracion->getDeliveryConfig();
        $contacto = $orden->contactoWhatsapp;

        return [
            'folio' => $orden->folio,
            'estado_operativo' => $orden->estado_operativo,
            'eta_min_minutos' => $reparto->eta_min_minutos,
            'eta_max_minutos' => $reparto->eta_max_minutos,
            'eta_estimada_en' => $reparto->eta_estimada_en?->setTimezone('America/Mexico_City')->toIso8601String(),
            'repartidor_nombre' => $reparto->repartidor?->nombre,
            'ubicacion_actual' => $ubicacionActual,
            'destino' => [
                'latitud' => $contacto?->latitud !== null ? (float) $contacto->latitud : null,
                'longitud' => $contacto?->longitud !== null ? (float) $contacto->longitud : null,
            ],
            'origen' => [
                'latitud' => $cfg['origin_lat'],
                'longitud' => $cfg['origin_lng'],
                'nombre' => $this->configuracion->getString('negocio.nombre', 'Birriería El Muñeco'),
            ],
        ];
    }
}
