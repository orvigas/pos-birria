<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Services\Nlu\OpenAiCompatibleNluResolver;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Probar modelo" en Admin → Configuración: no toca carritos ni el circuit breaker. */
final readonly class BotNluController
{
    public function probar(Request $request, OpenAiCompatibleNluResolver $resolver): JsonResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('configuracion.gestionar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para probar el modelo de IA.');
        }

        /** @var array{modelo: string, texto?: ?string} $datos */
        $datos = $request->validate([
            'modelo' => ['required', 'string', 'max:120', 'regex:/^[@~A-Za-z0-9._:\/\-]+$/'],
            'texto' => ['nullable', 'string', 'max:300'],
        ]);

        $catalog = Producto::query()
            ->where('activo', true)
            ->where('tipo', '!=', TipoProducto::Especial->value)
            ->with(['modificadores' => static fn ($q) => $q->where('activo', true)])
            ->orderBy('nombre')
            ->get()
            ->map(static fn (Producto $p): array => [
                'num' => $p->id,
                'producto_id' => $p->id,
                'menu_id' => 0,
                'nombre' => $p->nombre,
                'precio_mxn' => (string) $p->precio_base_mxn,
                'es_combo' => $p->tipo === TipoProducto::Combo,
                'modificadores' => $p->modificadores->map(static fn (Modificador $m): array => [
                    'id' => $m->id, 'nombre' => $m->nombre, 'precio_extra_mxn' => (string) $m->precio_extra_mxn,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        $texto = $datos['texto'] ?? 'me das dos tacos de birria y un chesco sin hielo';
        $resultado = $resolver->consultar($texto, $catalog, $datos['modelo']);

        $nombres = array_column($catalog, 'nombre', 'producto_id');

        return response()->json(['data' => [
            'ok' => $resultado['ok'],
            'error' => $resultado['error'],
            'latency_ms' => $resultado['latency_ms'],
            'intent' => $resultado['intent'],
            'texto' => $texto,
            'items' => array_map(static fn (array $i): array => [
                'nombre' => $nombres[$i['producto_id']] ?? '',
                'cantidad' => $i['cantidad'],
                'notas' => $i['notas'],
            ], $resultado['items']),
        ]]);
    }
}
