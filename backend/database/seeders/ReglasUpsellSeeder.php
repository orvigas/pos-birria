<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ReglaUpsell;
use Illuminate\Database\Seeder;

/**
 * Reglas iniciales de venta sugerida. Idempotente: no sobrescribe reglas editadas
 * ni revive las borradas, y omite las que referencien productos inexistentes.
 */
class ReglasUpsellSeeder extends Seeder
{
    public function run(): void
    {
        $producto = static fn (string $nombre): ?int => Producto::query()->where('nombre', $nombre)->value('id');

        $alimentos = Categoria::query()->where('nombre', 'Alimentos')->value('id');
        $agua = $producto('Agua Fresca 1/2 Litro');
        if ($alimentos !== null && $agua !== null) {
            $this->crear(['categoria_origen_id' => $alimentos, 'producto_sugerido_id' => $agua], '🥤 ¿Le sumamos un *Agua Fresca de 1/2 litro* a tu pedido?', 10, []);
        }

        $consome = $producto('Consomé (sin carne)');
        if ($consome === null) {
            return;
        }
        // La orden de 3 ya incluye consomé de cortesía
        $incluyenConsome = array_values(array_filter([$producto('Orden de 3 Quesabirrias')]));
        foreach (['Taco de Birria', 'Quesabirria'] as $origen) {
            $origenId = $producto($origen);
            if ($origenId !== null) {
                $this->crear(['producto_origen_id' => $origenId, 'producto_sugerido_id' => $consome], '🍲 ¿Acompañamos con un *Consomé* calientito?', 20, $incluyenConsome);
            }
        }
    }

    /**
     * @param  array<string, int>  $llave
     * @param  list<int>  $exclusiones
     */
    private function crear(array $llave, string $mensaje, int $prioridad, array $exclusiones): void
    {
        if (ReglaUpsell::withTrashed()->where($llave)->exists()) {
            return;
        }

        ReglaUpsell::query()
            ->create($llave + ['mensaje_corto' => $mensaje, 'prioridad' => $prioridad, 'activo' => true])
            ->exclusiones()
            ->sync($exclusiones);
    }
}
