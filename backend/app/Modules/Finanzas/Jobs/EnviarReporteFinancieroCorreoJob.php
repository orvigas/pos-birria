<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Jobs;

use App\Modules\Finanzas\Actions\GenerarReporteCsvAction;
use App\Modules\Finanzas\Actions\GenerarResumenFinancieroAction;
use App\Modules\Finanzas\Mail\ReporteFinancieroMailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class EnviarReporteFinancieroCorreoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public int $timeout = 30;

    /**
     * @param  list<string>  $tipos
     */
    public function __construct(
        public readonly string $destinatarioEmail,
        public readonly string $destinatarioNombre,
        public readonly string $desde,
        public readonly string $hasta,
        public readonly array $tipos,
    ) {
        $this->onQueue('default');
    }

    public function handle(
        GenerarResumenFinancieroAction $resumenAction,
        GenerarReporteCsvAction $csvAction,
    ): void {
        $resumen = $resumenAction->execute($this->desde, $this->hasta);

        $adjuntos = [];
        foreach ($this->tipos as $tipo) {
            $adjuntos[] = [
                'filename' => $csvAction->filename($tipo, $this->desde, $this->hasta),
                'content' => $csvAction->generarContenido($tipo, $this->desde, $this->hasta, $resumen),
            ];
        }

        Mail::to($this->destinatarioEmail)->send(
            new ReporteFinancieroMailable(
                destinatarioNombre: $this->destinatarioNombre,
                desde: $this->desde,
                hasta: $this->hasta,
                resumen: $resumen,
                tipos: $this->tipos,
                adjuntosCsv: $adjuntos,
            ),
        );
    }
}
