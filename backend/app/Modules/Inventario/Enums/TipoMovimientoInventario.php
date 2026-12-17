<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Enums;

enum TipoMovimientoInventario: string
{
    case EntradaCompra = 'entrada_compra';
    case SalidaVentaPos = 'salida_venta_pos';
    case ReversoCancelacionPos = 'reverso_cancelacion_pos';
    case SalidaMerma = 'salida_merma';
    case Ajuste = 'ajuste';
}
