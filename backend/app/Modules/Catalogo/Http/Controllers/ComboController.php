<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Http\Controllers;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ComboController
{
    public function __construct(private AuditContextResolver $contextResolver) {}

    public function index(Request $request): JsonResponse
    {
        $this->usuarioGestor($request);

        $combos = Producto::query()
            ->activos()
            ->where('tipo', TipoProducto::Combo->value)
            ->whereHas('gruposCombo')
            ->with(['gruposCombo' => static fn ($q) => $q->orderBy('orden_display')->with('opciones')])
            ->orderBy('nombre')
            ->get();

        return response()->json(['data' => $combos->map(static fn (Producto $combo): array => [
            'id' => $combo->id,
            'nombre' => $combo->nombre,
            'precio_base_mxn' => $combo->precio_base_mxn,
            'grupos' => $combo->gruposCombo->map(static fn (ComboGrupo $g): array => [
                'id' => $g->id,
                'nombre' => $g->nombre,
                'cantidad_requerida' => $g->cantidad_requerida,
                'precio_incluido_mxn' => $g->precio_incluido_mxn,
                'producto_ids' => $g->opciones->pluck('id')->values()->all(),
            ])->values()->all(),
        ])->values()->all()]);
    }

    public function update(Request $request, ComboGrupo $grupo): JsonResponse
    {
        $usuario = $this->usuarioGestor($request);

        /** @var array{precio_incluido_mxn: string|int|float|null} $validated */
        $validated = $request->validate([
            'precio_incluido_mxn' => ['present', 'nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $anterior = $grupo->precio_incluido_mxn;
        $nuevo = $validated['precio_incluido_mxn'] === null ? null : bcadd((string) $validated['precio_incluido_mxn'], '0', 2);
        $grupo->update(['precio_incluido_mxn' => $nuevo]);
        ComboGrupo::tocarCombos([$grupo->id]);
        CatalogoCacheVersion::bump();

        $ctx = $this->contextResolver->resolve();
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuario->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'catalogo',
            'accion' => 'editar_precio_incluido_combo',
            'paso' => 'guardado',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'catalogo.combo_grupos',
            'entidad_id' => (string) $grupo->id,
            'payload' => ['antes' => $anterior, 'despues' => $nuevo],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);

        return response()->json(['data' => ['id' => $grupo->id, 'precio_incluido_mxn' => $grupo->precio_incluido_mxn]]);
    }

    private function usuarioGestor(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('catalogo.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para gestionar el catálogo.');
        }

        return $usuario;
    }
}
