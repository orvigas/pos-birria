<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Models\Orden;
use Database\Seeders\CatalogoBaseSeeder;

final readonly class TiempoEsperaService
{
    public function __construct(
        private ConfiguracionService $configuracion,
    ) {}

    /**
     * @return array{min_minutos: int, max_minutos: int}
     */
    public function calcularParaOrden(Orden $orden): array
    {
        $cfg = $this->configuracion->getPrepTimeConfig();
        $esDomicilio = $orden->contactoWhatsapp?->tipo_entrega === 'DOMICILIO';

        $unidades = 0;
        foreach ($orden->items as $item) {
            if ($item->estado !== EstadoOrdenItem::Activo) {
                continue;
            }
            // Excluir concepto de envío del conteo de piezas de cocina
            if (str_starts_with(mb_strtolower($item->nombre_snapshot), 'envío a domicilio')
                || $item->producto?->sku === CatalogoBaseSeeder::SKU_ENVIO_DOMICILIO) {
                continue;
            }
            $unidades += $item->cantidad;
        }

        $extras = max(0, $unidades - $cfg['umbral_items_base']) * $cfg['minutos_por_item_extra'];
        $envioExtra = $esDomicilio ? $cfg['minutos_extra_envio'] : 0;

        $min = min($cfg['tiempo_max_min'], $cfg['tiempo_base_min'] + $extras + $envioExtra);
        $max = $min + $cfg['rango_holgura_min'];

        return [
            'min_minutos' => $min,
            'max_minutos' => $max,
        ];
    }

    /**
     * @return array{min_minutos: int, max_minutos: int}
     */
    public function rangoDesdeMinutos(int $minMinutos): array
    {
        $cfg = $this->configuracion->getPrepTimeConfig();
        $min = max(5, min(120, $minMinutos));

        return [
            'min_minutos' => $min,
            'max_minutos' => $min + $cfg['rango_holgura_min'],
        ];
    }
}
