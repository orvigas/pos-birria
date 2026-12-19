<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Recetas\Actions\ProcesarOutboxInventarioAction;
use Illuminate\Console\Command;

final class ProcesarOutboxInventarioCommand extends Command
{
    protected $signature = 'pos:procesar-outbox-inventario {--limit=50 : Máximo de eventos outbox a procesar por ejecución}';

    protected $description = 'Procesa eventos pendientes de pos.outbox_events para descontar o revertir inventario según recetas 5FN.';

    public function handle(ProcesarOutboxInventarioAction $action): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $procesados = $action->execute($limit);

        $this->info("Eventos outbox de inventario procesados: {$procesados}");

        return self::SUCCESS;
    }
}
