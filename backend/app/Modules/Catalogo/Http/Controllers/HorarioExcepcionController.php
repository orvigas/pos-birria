<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Http\Resources\HorarioExcepcionResource;
use App\Modules\Catalogo\Models\HorarioExcepcion;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

final readonly class HorarioExcepcionController
{
    public function __construct(
        private AuditContextResolver $contextResolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureCanManage($request);

        $excepciones = HorarioExcepcion::query()
            ->orderBy('fecha')
            ->get();

        return response()->json([
            'data' => HorarioExcepcionResource::collection($excepciones)->resolve($request),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $usuario = $this->ensureCanManage($request);

        /** @var array{fecha: string, tipo: string, hora_inicio?: ?string, hora_fin?: ?string, motivo_interno?: ?string, mensaje_publico?: ?string, activo?: bool} $validated */
        $validated = $request->validate([
            'fecha' => [
                'required',
                'date_format:Y-m-d',
                Rule::unique(HorarioExcepcion::class, 'fecha')->whereNull('eliminado_en'),
            ],
            'tipo' => ['required', 'string', Rule::in([HorarioExcepcion::TIPO_CERRADO, HorarioExcepcion::TIPO_HORARIO_ESPECIAL])],
            'hora_inicio' => ['required_if:tipo,horario_especial', 'nullable', 'date_format:H:i'],
            'hora_fin' => ['required_if:tipo,horario_especial', 'nullable', 'date_format:H:i'],
            'motivo_interno' => ['nullable', 'string', 'max:160'],
            'mensaje_publico' => ['nullable', 'string', 'max:1000'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $esEspecial = $validated['tipo'] === HorarioExcepcion::TIPO_HORARIO_ESPECIAL;

        $excepcion = HorarioExcepcion::query()->create([
            'fecha' => $validated['fecha'],
            'tipo' => $validated['tipo'],
            'hora_inicio' => $esEspecial && isset($validated['hora_inicio']) ? $validated['hora_inicio'].':00' : null,
            'hora_fin' => $esEspecial && isset($validated['hora_fin']) ? $validated['hora_fin'].':00' : null,
            'motivo_interno' => $validated['motivo_interno'] ?? null,
            'mensaje_publico' => $validated['mensaje_publico'] ?? null,
            'activo' => $validated['activo'] ?? true,
        ]);

        $this->logAudit($usuario, 'crear_horario_excepcion', 'excepcion_creada', $excepcion);
        CatalogoCacheVersion::bump();

        return response()->json(['data' => new HorarioExcepcionResource($excepcion)], 201);
    }

    public function update(Request $request, HorarioExcepcion $excepcion): JsonResponse
    {
        $usuario = $this->ensureCanManage($request);

        /** @var array{fecha?: string, tipo?: string, hora_inicio?: ?string, hora_fin?: ?string, motivo_interno?: ?string, mensaje_publico?: ?string, activo?: bool} $validated */
        $validated = $request->validate([
            'fecha' => [
                'sometimes',
                'required',
                'date_format:Y-m-d',
                Rule::unique(HorarioExcepcion::class, 'fecha')->ignore($excepcion->id)->whereNull('eliminado_en'),
            ],
            'tipo' => ['sometimes', 'required', 'string', Rule::in([HorarioExcepcion::TIPO_CERRADO, HorarioExcepcion::TIPO_HORARIO_ESPECIAL])],
            'hora_inicio' => ['nullable', 'date_format:H:i'],
            'hora_fin' => ['nullable', 'date_format:H:i'],
            'motivo_interno' => ['nullable', 'string', 'max:160'],
            'mensaje_publico' => ['nullable', 'string', 'max:1000'],
            'activo' => ['nullable', 'boolean'],
        ]);

        $tipoFinal = $validated['tipo'] ?? $excepcion->tipo;

        $horaInicioFinal = null;
        $horaFinFinal = null;
        if ($tipoFinal === HorarioExcepcion::TIPO_HORARIO_ESPECIAL) {
            $horaInicioFinal = array_key_exists('hora_inicio', $validated)
                ? ($validated['hora_inicio'] !== null ? $validated['hora_inicio'].':00' : null)
                : $excepcion->hora_inicio;
            $horaFinFinal = array_key_exists('hora_fin', $validated)
                ? ($validated['hora_fin'] !== null ? $validated['hora_fin'].':00' : null)
                : $excepcion->hora_fin;

            if ($horaInicioFinal === null || $horaFinFinal === null) {
                throw new DomainProblemException(
                    422,
                    'HORARIO_ESPECIAL_SIN_HORAS',
                    'Los días con horario especial requieren hora_inicio y hora_fin.',
                );
            }
        }

        $excepcion->update([
            'fecha' => $validated['fecha'] ?? $excepcion->fecha->toDateString(),
            'tipo' => $tipoFinal,
            'hora_inicio' => $horaInicioFinal,
            'hora_fin' => $horaFinFinal,
            'motivo_interno' => array_key_exists('motivo_interno', $validated) ? $validated['motivo_interno'] : $excepcion->motivo_interno,
            'mensaje_publico' => array_key_exists('mensaje_publico', $validated) ? $validated['mensaje_publico'] : $excepcion->mensaje_publico,
            'activo' => array_key_exists('activo', $validated) ? (bool) $validated['activo'] : $excepcion->activo,
        ]);

        $this->logAudit($usuario, 'actualizar_horario_excepcion', 'excepcion_actualizada', $excepcion);
        CatalogoCacheVersion::bump();

        return response()->json(['data' => new HorarioExcepcionResource($excepcion->refresh())]);
    }

    public function destroy(Request $request, HorarioExcepcion $excepcion): Response
    {
        $usuario = $this->ensureCanManage($request);

        $excepcion->delete();
        $this->logAudit($usuario, 'eliminar_horario_excepcion', 'excepcion_eliminada', $excepcion);
        CatalogoCacheVersion::bump();

        return response()->noContent();
    }

    private function ensureCanManage(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para gestionar excepciones de horario.');
        }

        return $usuario;
    }

    private function logAudit(Usuario $usuario, string $accion, string $paso, HorarioExcepcion $excepcion): void
    {
        $ctx = $this->contextResolver->resolve();
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuario->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'catalogo',
            'accion' => $accion,
            'paso' => $paso,
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'catalogo.horario_excepciones',
            'entidad_id' => (string) $excepcion->id,
            'payload' => [
                'fecha' => $excepcion->fecha->toDateString(),
                'tipo' => $excepcion->tipo,
                'activo' => $excepcion->activo,
            ],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);
    }
}
