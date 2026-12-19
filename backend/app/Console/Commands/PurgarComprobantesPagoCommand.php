<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Pos\Models\OrdenComprobantePago;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgarComprobantesPagoCommand extends Command
{
    protected $signature = 'pos:purgar-comprobantes
        {--dias= : Antigüedad mínima en días para eliminar archivos físicos (si se omite, lee pagos.retencion_comprobantes_dias)}
        {--dry-run : Simula la purga sin eliminar archivos}';

    protected $description = 'Purga archivos físicos antiguos de comprobantes de pago ya resueltos en almacenamiento privado y limpia carpetas mensuales vacías.';

    public function handle(ConfiguracionService $configuracion): int
    {
        $diasOption = $this->option('dias');
        if ($diasOption !== null && $diasOption !== '') {
            $dias = max(1, (int) $diasOption);
        } else {
            $diasConfig = $configuracion->getInt('pagos.retencion_comprobantes_dias', 60);
            $dias = max(7, min(365, $diasConfig));
        }

        $dryRun = (bool) $this->option('dry-run');
        $limite = now()->subDays($dias);

        $comprobantes = OrdenComprobantePago::query()
            ->where('creado_en', '<=', $limite)
            ->whereHas('orden.estado', static fn ($q) => $q->where('codigo', '!=', 'PENDIENTE_PAGO'))
            ->get(['id', 'disco', 'ruta', 'tamano_bytes']);

        $purgados = 0;
        $bytesLiberados = 0;
        /** @var array<string, true> $discosAfectados */
        $discosAfectados = [];

        foreach ($comprobantes as $comp) {
            $disk = Storage::disk($comp->disco);
            if (! $disk->exists($comp->ruta)) {
                continue;
            }

            if (! $dryRun) {
                $disk->delete($comp->ruta);
            }

            $discosAfectados[$comp->disco] = true;
            $purgados++;
            $bytesLiberados += $comp->tamano_bytes;
        }

        if (! $dryRun) {
            foreach (array_keys($discosAfectados) as $diskName) {
                $this->limpiarDirectoriosVacios($diskName);
            }
        }

        $kb = number_format($bytesLiberados / 1024, 1);
        $prefix = $dryRun ? '[DRY-RUN] Se purgarían' : 'Purgados';
        $this->info("{$prefix} {$purgados} comprobante(s) anteriores a {$limite->toDateString()} (retención {$dias}d, {$kb} KB).");

        return self::SUCCESS;
    }

    private function limpiarDirectoriosVacios(string $diskName): void
    {
        $disk = Storage::disk($diskName);
        if (! $disk->exists('comprobantes')) {
            return;
        }

        $dirs = $disk->allDirectories('comprobantes');
        // Ordenar de más profundo a más superficial (ej. comprobantes/2026/01 antes de comprobantes/2026)
        usort($dirs, static fn (string $a, string $b): int => substr_count($b, '/') <=> substr_count($a, '/'));

        foreach ($dirs as $dir) {
            if ($disk->files($dir) === [] && $disk->directories($dir) === []) {
                $disk->deleteDirectory($dir);
            }
        }
    }
}
