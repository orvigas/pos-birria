<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use Illuminate\Console\Command;

class ResetearProductosAgotadosCommand extends Command
{
    protected $signature = 'pos:resetear-agotados';

    protected $description = 'Restablece la bandera agotado_hoy en catalogo.productos al inicio del día operativo.';

    public function handle(): int
    {
        $actualizados = Producto::query()
            ->where('agotado_hoy', true)
            ->update([
                'agotado_hoy' => false,
                'agotado_en' => null,
            ]);

        if ($actualizados > 0) {
            CatalogoCacheVersion::bump();
        }

        $this->info("Restablecidos {$actualizados} producto(s) agotados.");

        return self::SUCCESS;
    }
}
