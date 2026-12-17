<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use Illuminate\Database\Seeder;

class CatalogoBaseSeeder extends Seeder
{
    public const SKU_PEDIDO_ESPECIAL = 'SYS-CUSTOM';

    public const SKU_ENVIO_DOMICILIO = 'SYS-DELIVERY';

    /** @var list<array{nombre: string, orden_display: int}> */
    public const CATEGORIAS_BASE = [
        ['nombre' => 'Alimentos', 'orden_display' => 1],
        ['nombre' => 'Bebidas', 'orden_display' => 2],
        ['nombre' => 'Promociones', 'orden_display' => 3],
        ['nombre' => 'Extras', 'orden_display' => 4],
    ];

    public function run(): void
    {
        Producto::withoutAuditing(static function (): void {
            $categorias = [];
            foreach (self::CATEGORIAS_BASE as $cat) {
                $categoria = Categoria::withTrashed()->updateOrCreate(
                    ['nombre' => $cat['nombre']],
                    ['orden_display' => $cat['orden_display'], 'activo' => true],
                );
                if ($categoria->trashed()) {
                    $categoria->restore();
                }
                $categorias[$cat['nombre']] = $categoria;
            }

            $pedidoEspecial = Producto::withTrashed()->updateOrCreate(
                ['sku' => self::SKU_PEDIDO_ESPECIAL],
                [
                    'nombre' => 'Pedido Especial',
                    'descripcion' => 'Producto de sistema para cobro de pedidos fuera de menú o stock.',
                    'tipo' => TipoProducto::Especial,
                    'precio_base_mxn' => '0.00',
                    'tasa_iva' => '0.0000',
                    'activo' => true,
                ],
            );
            if ($pedidoEspecial->trashed()) {
                $pedidoEspecial->restore();
            }

            $pedidoEspecial->categorias()->syncWithoutDetaching([$categorias['Extras']->id]);

            $envioDomicilio = Producto::withTrashed()->updateOrCreate(
                ['sku' => self::SKU_ENVIO_DOMICILIO],
                [
                    'nombre' => 'Envío a domicilio',
                    'descripcion' => 'Tarifa de envío calculada por distancia (Cuautla, Morelos).',
                    'tipo' => TipoProducto::Especial,
                    'precio_base_mxn' => '0.00',
                    'tasa_iva' => '0.0000',
                    'activo' => true,
                ],
            );
            if ($envioDomicilio->trashed()) {
                $envioDomicilio->restore();
            }

            $envioDomicilio->categorias()->syncWithoutDetaching([$categorias['Extras']->id]);
        });
    }
}
