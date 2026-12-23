<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ProductoSinonimo;
use Illuminate\Database\Seeder;

/** Sinónimos de uso común. Idempotente: no revive borrados y omite productos inexistentes. */
class SinonimosSeeder extends Seeder
{
    private const SINONIMOS = [
        'Refresco' => ['coca', 'chesco', 'soda'],
        'Quesabirria' => ['quesa'],
        'Consomé (sin carne)' => ['caldo'],
        'Birriamen' => ['ramen'],
        'Birria 1/2 Kilo' => ['medio kilo'],
        'Molote de Chicharrón Prensado' => ['chicharron'],
    ];

    public function run(): void
    {
        foreach (self::SINONIMOS as $nombre => $sinonimos) {
            $productoId = Producto::query()->where('nombre', $nombre)->value('id');
            if ($productoId === null) {
                continue;
            }
            foreach ($sinonimos as $sinonimo) {
                if (! ProductoSinonimo::withTrashed()->where('sinonimo', $sinonimo)->exists()) {
                    ProductoSinonimo::query()->create(['producto_id' => $productoId, 'sinonimo' => $sinonimo]);
                }
            }
        }
    }
}
