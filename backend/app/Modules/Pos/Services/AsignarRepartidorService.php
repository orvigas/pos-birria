<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Models\OrdenReparto;
use App\Modules\Pos\Models\RepartidorEstado;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Support\Facades\Cache;

final readonly class AsignarRepartidorService
{
    public function __construct(
        private ConfiguracionService $configuracion,
    ) {}

    public function sugerirEquitativo(?int $turnoCajaId = null): ?Usuario
    {
        $candidatos = $this->listarConMetricas($turnoCajaId);
        $elegibles = array_values(array_filter(
            $candidatos,
            static fn (array $item): bool => $item['elegible'],
        ));

        if ($elegibles === []) {
            return null;
        }

        return $elegibles[0]['usuario'];
    }

    public function contarActivas(int $usuarioId): int
    {
        return OrdenReparto::query()
            ->where('repartidor_usuario_id', $usuarioId)
            ->whereNotNull('tomado_en')
            ->whereNull('entregado_en')
            ->count();
    }

    /**
     * @return list<array{
     *     usuario: Usuario,
     *     id: int,
     *     nombre: string,
     *     estado: string,
     *     activas: int,
     *     entregas_turno: int,
     *     disponible_desde: ?string,
     *     elegible: bool,
     *     ubicacion: ?array{latitud: float, longitud: float, actualizado_en: string}
     * }>
     */
    public function listarConMetricas(?int $turnoCajaId = null): array
    {
        $maxActivas = max(1, $this->configuracion->getInt('reparto.max_ordenes_activas', 1));

        $usuarios = Usuario::query()
            ->activos()
            ->permission('pos.reparto.ver')
            ->where(static function ($q): void {
                $q->whereHas('roles', static fn ($rq) => $rq->where('name', 'repartidor'))
                    ->orWhereIn('id', RepartidorEstado::query()->select('usuario_id'));
            })
            ->get();

        $estados = RepartidorEstado::query()
            ->whereIn('usuario_id', $usuarios->pluck('id'))
            ->get()
            ->keyBy('usuario_id');

        $activasPorUsuario = OrdenReparto::query()
            ->selectRaw('repartidor_usuario_id, COUNT(*) as total')
            ->whereIn('repartidor_usuario_id', $usuarios->pluck('id'))
            ->whereNotNull('tomado_en')
            ->whereNull('entregado_en')
            ->groupBy('repartidor_usuario_id')
            ->pluck('total', 'repartidor_usuario_id');

        $entregasTurnoQuery = OrdenReparto::query()
            ->selectRaw('pos.orden_repartos.repartidor_usuario_id, COUNT(*) as total')
            ->join('pos.ordenes', 'pos.ordenes.id', '=', 'pos.orden_repartos.orden_id')
            ->whereIn('pos.orden_repartos.repartidor_usuario_id', $usuarios->pluck('id'))
            ->whereNotNull('pos.orden_repartos.entregado_en');

        if ($turnoCajaId !== null) {
            $entregasTurnoQuery->where('pos.ordenes.turno_caja_id', $turnoCajaId);
        } else {
            $inicioDia = now('America/Mexico_City')->startOfDay()->toIso8601String();
            $finDia = now('America/Mexico_City')->endOfDay()->toIso8601String();
            $entregasTurnoQuery->whereBetween('pos.orden_repartos.entregado_en', [$inicioDia, $finDia]);
        }

        $entregasTurnoPorUsuario = $entregasTurnoQuery
            ->groupBy('pos.orden_repartos.repartidor_usuario_id')
            ->pluck('total', 'repartidor_usuario_id');

        $rows = [];
        foreach ($usuarios as $usuario) {
            $estadoRow = $estados->get($usuario->id);
            $estado = $estadoRow instanceof RepartidorEstado ? $estadoRow->estado : RepartidorEstado::ESTADO_DISPONIBLE;
            $activas = (int) ($activasPorUsuario->get($usuario->id) ?? 0);
            $entregasTurno = (int) ($entregasTurnoPorUsuario->get($usuario->id) ?? 0);
            $disponibleDesde = ($estadoRow instanceof RepartidorEstado ? $estadoRow->disponible_desde : null) ?? $usuario->creado_en ?? now();

            $elegible = $estado === RepartidorEstado::ESTADO_DISPONIBLE
                && $activas < $maxActivas;

            $cachedLoc = Cache::get("reparto:ubicacion:{$usuario->id}");
            $ubicacion = is_array($cachedLoc)
                && isset($cachedLoc['latitud'], $cachedLoc['longitud'], $cachedLoc['actualizado_en'])
                ? [
                    'latitud' => (float) $cachedLoc['latitud'],
                    'longitud' => (float) $cachedLoc['longitud'],
                    'actualizado_en' => (string) $cachedLoc['actualizado_en'],
                ]
                : null;

            $rows[] = [
                'usuario' => $usuario,
                'id' => $usuario->id,
                'nombre' => $usuario->nombre,
                'estado' => $estado,
                'activas' => $activas,
                'entregas_turno' => $entregasTurno,
                'disponible_desde' => $disponibleDesde->toIso8601String(),
                'disponible_ts' => $disponibleDesde->getTimestamp(),
                'elegible' => $elegible,
                'ubicacion' => $ubicacion,
            ];
        }

        usort($rows, static function (array $a, array $b): int {
            if ($a['elegible'] !== $b['elegible']) {
                return $a['elegible'] ? -1 : 1;
            }
            if ($a['activas'] !== $b['activas']) {
                return $a['activas'] <=> $b['activas'];
            }
            if ($a['entregas_turno'] !== $b['entregas_turno']) {
                return $a['entregas_turno'] <=> $b['entregas_turno'];
            }
            if ($a['disponible_ts'] !== $b['disponible_ts']) {
                return $a['disponible_ts'] <=> $b['disponible_ts'];
            }

            return $a['id'] <=> $b['id'];
        });

        return array_map(static function (array $row): array {
            unset($row['disponible_ts']);

            return $row;
        }, $rows);
    }
}
