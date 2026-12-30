<?php

declare(strict_types=1);

namespace App\Modules\Pos\Http\Controllers;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Pos\Actions\AbrirTurnoCajaAction;
use App\Modules\Pos\Actions\CalcularResumenTurnoAction;
use App\Modules\Pos\Actions\CerrarTurnoCajaAction;
use App\Modules\Pos\Actions\ObtenerTurnoActivoAction;
use App\Modules\Pos\Actions\RegistrarMovimientoCajaAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Enums\TipoCajaMovimiento;
use App\Modules\Pos\Http\Requests\AbrirTurnoCajaRequest;
use App\Modules\Pos\Http\Requests\CerrarTurnoCajaRequest;
use App\Modules\Pos\Http\Requests\RegistrarMovimientoCajaRequest;
use App\Modules\Pos\Http\Resources\CajaMovimientoResource;
use App\Modules\Pos\Http\Resources\TurnoCajaResource;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use App\Support\Http\PaginationHelper;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final readonly class TurnoCajaController
{
    public function index(Request $request, CalcularResumenTurnoAction $calcularResumen): JsonResponse
    {
        $this->assertCanViewCaja($request);
        $perPage = PaginationHelper::resolvePerPage($request);

        $query = TurnoCaja::query()
            ->with(['terminal', 'horario', 'movimientos'])
            ->orderByDesc('abierto_en')
            ->orderByDesc('id');

        $terminalId = $request->query('terminal_id') ?? $request->header('X-Terminal-ID');
        if (is_string($terminalId) && ctype_digit($terminalId)) {
            $query->where('terminal_id', (int) $terminalId);
        }

        $paginator = $query->paginate($perPage);

        $resumenes = $calcularResumen->executeBatch($paginator->items());
        $items = [];
        foreach ($paginator->items() as $turno) {
            $items[] = (new TurnoCajaResource($turno, $resumenes[$turno->id] ?? $calcularResumen->execute($turno)))->resolve($request);
        }

        $links = [
            'first' => $paginator->url(1),
            'last' => $paginator->url($paginator->lastPage()),
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => $items,
            'links' => $links,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function show(Request $request, TurnoCaja $turno, CalcularResumenTurnoAction $calcularResumen): JsonResponse
    {
        $this->assertCanViewCaja($request);
        $turno->load(['terminal', 'horario', 'usuarioApertura', 'usuarioCierre', 'movimientos']);

        return response()->json([
            'data' => new TurnoCajaResource($turno, $calcularResumen->execute($turno)),
        ]);
    }

    public function activo(
        Request $request,
        ObtenerTurnoActivoAction $obtenerActivo,
        CalcularResumenTurnoAction $calcularResumen,
    ): JsonResponse {
        $this->assertCanViewCaja($request);
        $terminalId = $request->header('X-Terminal-ID') ?? $request->query('terminal_id');

        if (! is_string($terminalId) || ! ctype_digit($terminalId)) {
            throw new DomainProblemException(
                status: 422,
                errorCode: 'TERMINAL_ID_REQUERIDO',
                detail: 'El encabezado X-Terminal-ID (o parámetro terminal_id) numérico es obligatorio.',
            );
        }

        $turno = $obtenerActivo->execute((int) $terminalId);

        if (! $turno instanceof TurnoCaja) {
            return response()->json(['data' => null]);
        }

        return response()->json([
            'data' => new TurnoCajaResource($turno, $calcularResumen->execute($turno)),
        ]);
    }

    public function store(
        AbrirTurnoCajaRequest $request,
        AbrirTurnoCajaAction $action,
        CalcularResumenTurnoAction $calcularResumen,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $turno = $action->execute(
            usuario: $usuario,
            terminalId: $request->integer('terminal_id'),
            horarioId: $request->integer('horario_id'),
            fondoInicialMxn: number_format((float) $request->input('fondo_inicial_mxn'), 2, '.', ''),
            notas: $request->filled('notas') ? (string) $request->string('notas') : null,
            forzarDiaCerrado: $request->boolean('forzar_dia_cerrado'),
        );

        return response()
            ->json(['data' => new TurnoCajaResource($turno, $calcularResumen->execute($turno))], 201)
            ->header('Location', route('api.v1.caja.turnos.show', ['turno' => $turno->id]));
    }

    public function movimientos(Request $request, TurnoCaja $turno): JsonResponse
    {
        $this->assertCanViewCaja($request);
        $perPage = PaginationHelper::resolvePerPage($request);

        $paginator = CajaMovimiento::query()
            ->with('usuario')
            ->where('turno_caja_id', $turno->id)
            ->orderByDesc('id')
            ->cursorPaginate($perPage);

        $links = [
            'prev' => $paginator->previousPageUrl(),
            'next' => $paginator->nextPageUrl(),
        ];

        $response = response()->json([
            'data' => CajaMovimientoResource::collection($paginator->items())->resolve($request),
            'links' => $links,
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
            ],
        ]);

        return PaginationHelper::appendLinkHeader($response, $links);
    }

    public function registrarMovimiento(
        RegistrarMovimientoCajaRequest $request,
        TurnoCaja $turno,
        RegistrarMovimientoCajaAction $action,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $movimiento = $action->execute(
            usuario: $usuario,
            turno: $turno,
            tipo: TipoCajaMovimiento::from((string) $request->string('tipo')),
            concepto: (string) $request->string('concepto'),
            montoMxn: number_format((float) $request->input('monto_mxn'), 2, '.', ''),
            pinAutorizacion: $request->filled('pin_autorizacion') ? (string) $request->string('pin_autorizacion') : null,
            registrarComoGasto: $request->boolean('registrar_como_gasto'),
            gastoCategoriaId: $request->filled('gasto_categoria_id') ? $request->integer('gasto_categoria_id') : null,
            gastoTipoId: $request->filled('gasto_tipo_id') ? $request->integer('gasto_tipo_id') : null,
            periodicidadId: $request->filled('periodicidad_id') ? $request->integer('periodicidad_id') : null,
        );

        return response()
            ->json(['data' => new CajaMovimientoResource($movimiento)], 201)
            ->header('Location', route('api.v1.caja.turnos.movimientos.index', ['turno' => $turno->id]));
    }

    public function cerrar(
        CerrarTurnoCajaRequest $request,
        TurnoCaja $turno,
        CerrarTurnoCajaAction $action,
        CalcularResumenTurnoAction $calcularResumen,
    ): JsonResponse {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $cerrado = $action->execute(
            usuario: $usuario,
            turno: $turno,
            efectivoContadoCierreMxn: number_format((float) $request->input('efectivo_contado_cierre_mxn'), 2, '.', ''),
            notas: $request->filled('notas') ? (string) $request->string('notas') : null,
            cierreAnticipado: $request->boolean('cierre_anticipado'),
            motivoCierreAnticipado: $request->filled('motivo_cierre_anticipado')
                ? (string) $request->string('motivo_cierre_anticipado')
                : null,
            mensajePublico: $request->filled('mensaje_publico')
                ? (string) $request->string('mensaje_publico')
                : null,
        );

        return response()->json([
            'data' => new TurnoCajaResource($cerrado, $calcularResumen->execute($cerrado)),
        ]);
    }

    public function actualizarHorario(
        Request $request,
        TurnoCaja $turno,
        CalcularResumenTurnoAction $calcularResumen,
        AuditContextResolver $auditContext,
    ): JsonResponse {
        /** @var ?Usuario $usuarioAuth */
        $usuarioAuth = $request->user();
        if ($usuarioAuth === null || ! $usuarioAuth->can('catalogo.gestionar')) {
            throw new DomainProblemException(
                status: 403,
                errorCode: 'PERMISO_DENEGADO',
                detail: 'No tienes permiso para corregir el horario del turno.',
            );
        }

        if ($turno->estado !== EstadoTurnoCaja::Abierto) {
            throw new DomainProblemException(
                status: 409,
                errorCode: 'TURNO_NO_ABIERTO',
                detail: 'Solo se puede corregir el horario de un turno abierto.',
            );
        }

        /** @var array{horario_id: int} $validated */
        $validated = $request->validate([
            'horario_id' => [
                'required',
                'integer',
                Rule::exists(Horario::class, 'id')->whereNull('eliminado_en')->where('activo', true),
            ],
        ]);

        $horarioAnteriorId = $turno->horario_id;
        $horarioNuevoId = (int) $validated['horario_id'];

        $turno->update(['horario_id' => $horarioNuevoId]);
        $turno->load(['terminal', 'horario', 'movimientos']);

        /** @var Usuario $usuario */
        $usuario = $request->user();
        $ctx = $auditContext->resolve();
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuario->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $turno->terminal_id,
            'modulo' => 'pos',
            'accion' => 'turno_horario_corregido',
            'paso' => 'horario_correccion',
            'estado' => EstadoAuditLog::Info,
            'entidad' => 'pos.turnos_caja',
            'entidad_id' => (string) $turno->id,
            'valores_anteriores' => ['horario_id' => $horarioAnteriorId],
            'valores_nuevos' => ['horario_id' => $horarioNuevoId],
            'payload' => [
                'turno_caja_id' => $turno->id,
                'horario_anterior_id' => $horarioAnteriorId,
                'horario_nuevo_id' => $horarioNuevoId,
            ],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);

        CatalogoCacheVersion::bump();

        return response()->json([
            'data' => new TurnoCajaResource($turno, $calcularResumen->execute($turno)),
        ]);
    }

    public function catalogosGasto(Request $request): JsonResponse
    {
        /** @var ?Usuario $usuario */
        $usuario = $request->user();
        if ($usuario === null || ! $usuario->hasAnyPermission(['pos.turno.abrir', 'pos.caja.movimientos', 'pos.ordenes.crear', 'finanzas.ver'])) {
            throw new DomainProblemException(
                status: 403,
                errorCode: 'PERMISO_DENEGADO',
                detail: 'No tienes permiso para consultar catálogos de gasto en caja.',
            );
        }

        return response()->json([
            'data' => [
                'gasto_categorias' => GastoCategoria::query()
                    ->orderBy('nombre')
                    ->get()
                    ->map(static fn (GastoCategoria $c): array => [
                        'id' => $c->id,
                        'nombre' => $c->nombre,
                    ])
                    ->values()
                    ->all(),
                'gasto_tipos' => GastoTipo::query()
                    ->orderBy('nombre')
                    ->get()
                    ->map(static fn (GastoTipo $t): array => [
                        'id' => $t->id,
                        'nombre' => $t->nombre,
                    ])
                    ->values()
                    ->all(),
                'periodicidades' => Periodicidad::query()
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (Periodicidad $p): array => [
                        'id' => $p->id,
                        'nombre' => $p->nombre,
                        'dias_equivalentes' => $p->dias_equivalentes,
                    ])
                    ->values()
                    ->all(),
            ],
        ])->header('Cache-Control', 'private, no-cache');
    }

    private function assertCanViewCaja(Request $request): void
    {
        /** @var ?Usuario $usuario */
        $usuario = $request->user();
        if ($usuario === null || ! $usuario->hasAnyPermission(['pos.turno.abrir', 'pos.turno.cerrar', 'pos.caja.movimientos', 'pos.ordenes.crear'])) {
            throw new DomainProblemException(
                status: 403,
                errorCode: 'PERMISO_DENEGADO',
                detail: 'No tienes permiso para consultar la información de caja.',
            );
        }
    }
}
