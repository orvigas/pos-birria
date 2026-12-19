<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Pos\Models\OrdenComprobantePago;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgarComprobantesPagoCommand extends Command
{
    protected $signature = 'pos:purgar-comprobantes
        {--dias=90 : Antigüedad mínima en días para eliminar archivos físicos}
        {--dry-run : Simula la purga sin eliminar archivos}';

    protected $description = 'Purga archivos físicos antiguos de comprobantes de pago ya resueltos en almacenamiento privado.';

    public function handle(): int
    {
        $dias = max(1, (int) $this->option('dias'));
        $dryRun = (bool) $this->option('dry-run');
        $limite = now()->subDays($dias);

        $comprobantes = OrdenComprobantePago::query()
            ->where('creado_en', '<=', $limite)
            ->whereHas('orden.estado', static fn ($q) => $q->where('codigo', '!=', 'PENDIENTE_PAGO'))
            ->get(['id', 'disco', 'ruta', 'tamano_bytes']);

        $purgados = 0;
        $bytesLiberados = 0;

        foreach ($comprobantes as $comp) {
            $disk = Storage::disk($comp->disco);
            if (! $disk->exists($comp->ruta)) {
                continue;
            }

            if (! $dryRun) {
                $disk->delete($comp->ruta);
            }

            $purgados++;
            $bytesLiberados += $comp->tamano_bytes;
        }

        $kb = number_format($bytesLiberados / 1024, 1);
        $prefix = $dryRun ? '[DRY-RUN] Se purgarían' : 'Purgados';
        $this->info("{$prefix} {$purgados} comprobante(s) anteriores a {$limite->toDateString()} ({$kb} KB).");

        return self::SUCCESS;
    }
}
