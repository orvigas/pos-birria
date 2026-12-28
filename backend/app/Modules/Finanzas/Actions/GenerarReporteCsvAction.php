<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Actions;

use App\Support\Exceptions\DomainProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final readonly class GenerarReporteCsvAction
{
    /** @var list<string> */
    public const array TIPOS_VALIDOS = ['resumen', 'ventas', 'gastos', 'mermas'];

    public function __construct(
        private GenerarResumenFinancieroAction $resumenAction,
    ) {}

    public function filename(string $tipo, string $desde, string $hasta): string
    {
        $this->assertTipoValido($tipo);

        return "birrieria-{$tipo}-{$desde}-a-{$hasta}.csv";
    }

    /**
     * @param  ?array<string, mixed>  $resumenPrecalculado
     */
    public function generarContenido(
        string $tipo,
        string $desde,
        string $hasta,
        ?array $resumenPrecalculado = null,
    ): string {
        $this->assertTipoValido($tipo);

        $stream = fopen('php://temp', 'w+b');
        if ($stream === false) {
            return '';
        }

        $this->escribirEnStream($stream, $tipo, $desde, $hasta, $resumenPrecalculado);
        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        return is_string($content) ? $content : '';
    }

    /**
     * @param  resource  $out
     * @param  ?array<string, mixed>  $resumenPrecalculado
     */
    public function escribirEnStream(
        $out,
        string $tipo,
        string $desde,
        string $hasta,
        ?array $resumenPrecalculado = null,
    ): void {
        $this->assertTipoValido($tipo);

        // BOM UTF-8 para compatibilidad directa con Excel
        fwrite($out, "\xEF\xBB\xBF");

        $inicio = CarbonImmutable::createFromFormat('!Y-m-d', $desde, 'America/Mexico_City')
            ->startOfDay()
            ->format('Y-m-d H:i:sP');
        $fin = CarbonImmutable::createFromFormat('!Y-m-d', $hasta, 'America/Mexico_City')
            ->endOfDay()
            ->format('Y-m-d H:i:sP');

        if ($tipo === 'resumen') {
            $resumen = $resumenPrecalculado ?? $this->resumenAction->execute($desde, $hasta);
            /** @var array<string, int|string> $pnl */
            $pnl = $resumen['pnl'];
            fputcsv($out, ['Concepto', 'Valor']);
            fputcsv($out, ['Periodo', "{$desde} a {$hasta}"]);
            fputcsv($out, ['Ordenes cobradas', (string) $pnl['ordenes_cobradas']]);
            fputcsv($out, ['Ticket promedio MXN', (string) $pnl['ticket_promedio_mxn']]);
            fputcsv($out, ['Ventas totales MXN', (string) $pnl['ventas_totales_mxn']]);
            fputcsv($out, ['Costo insumos MXN', (string) $pnl['costo_insumos_mxn']]);
            fputcsv($out, ['Utilidad bruta MXN', (string) $pnl['utilidad_bruta_mxn']]);
            fputcsv($out, ['Mermas MXN', (string) $pnl['mermas_mxn']]);
            fputcsv($out, ['Gastos fijos MXN', (string) $pnl['gastos_fijos_mxn']]);
            fputcsv($out, ['Gastos variables MXN', (string) $pnl['gastos_variables_mxn']]);
            fputcsv($out, ['Gastos totales MXN', (string) $pnl['gastos_totales_mxn']]);
            fputcsv($out, ['Utilidad neta MXN', (string) $pnl['utilidad_neta_mxn']]);
            fputcsv($out, ['Margen neto %', (string) $pnl['margen_neto_porcentaje']]);

            return;
        }

        if ($tipo === 'ventas') {
            fputcsv($out, ['Folio', 'Fecha cobro', 'Canal', 'Cliente', 'Subtotal MXN', 'Impuestos MXN', 'Descuento MXN', 'Total MXN']);
            $rows = DB::table('pos.ordenes as o')
                ->join('pos.estados_orden as eo', 'eo.id', '=', 'o.estado_id')
                ->join('pos.canales_venta as cv', 'cv.id', '=', 'o.canal_venta_id')
                ->where('eo.codigo', 'COBRADA')
                ->whereBetween('o.cobrado_en', [$inicio, $fin])
                ->orderBy('o.cobrado_en')
                ->select(['o.folio', 'o.cobrado_en', 'cv.nombre as canal', 'o.referencia_cliente', 'o.subtotal_mxn', 'o.impuestos_mxn', 'o.descuento_mxn', 'o.total_mxn'])
                ->get();

            foreach ($rows as $r) {
                fputcsv($out, [
                    $this->safeCsvCell((string) $r->folio),
                    (string) $r->cobrado_en,
                    $this->safeCsvCell((string) $r->canal),
                    $this->safeCsvCell((string) ($r->referencia_cliente ?? '')),
                    (string) $r->subtotal_mxn,
                    (string) $r->impuestos_mxn,
                    (string) $r->descuento_mxn,
                    (string) $r->total_mxn,
                ]);
            }

            return;
        }

        if ($tipo === 'gastos') {
            fputcsv($out, ['Fecha', 'Concepto', 'Categoria', 'Tipo', 'Periodicidad', 'Metodo pago', 'Monto MXN', 'Notas']);
            $rows = DB::table('finanzas.gastos as g')
                ->join('finanzas.gasto_categorias as gc', 'gc.id', '=', 'g.categoria_id')
                ->join('finanzas.gasto_tipos as gt', 'gt.id', '=', 'g.tipo_gasto_id')
                ->join('finanzas.periodicidades as per', 'per.id', '=', 'g.periodicidad_id')
                ->join('pos.metodos_pago as mp', 'mp.id', '=', 'g.metodo_pago_id')
                ->whereNull('g.eliminado_en')
                ->whereBetween('g.fecha', [$desde, $hasta])
                ->orderBy('g.fecha')
                ->select(['g.fecha', 'g.concepto', 'gc.nombre as categoria', 'gt.nombre as tipo', 'per.nombre as periodicidad', 'mp.nombre as metodo', 'g.monto_mxn', 'g.notas'])
                ->get();

            foreach ($rows as $r) {
                fputcsv($out, [
                    (string) $r->fecha,
                    $this->safeCsvCell((string) $r->concepto),
                    $this->safeCsvCell((string) $r->categoria),
                    $this->safeCsvCell((string) $r->tipo),
                    $this->safeCsvCell((string) $r->periodicidad),
                    $this->safeCsvCell((string) $r->metodo),
                    (string) $r->monto_mxn,
                    $this->safeCsvCell((string) ($r->notas ?? '')),
                ]);
            }

            return;
        }

        fputcsv($out, ['Fecha', 'Motivo', 'Costo total MXN', 'Notas']);
        $rows = DB::table('finanzas.mermas as m')
            ->join('finanzas.merma_motivos as mm', 'mm.id', '=', 'm.motivo_id')
            ->whereBetween('m.creado_en', [$inicio, $fin])
            ->orderBy('m.creado_en')
            ->select(['m.creado_en', 'mm.nombre as motivo', 'm.costo_total_mxn', 'm.notas'])
            ->get();

        foreach ($rows as $r) {
            fputcsv($out, [
                (string) $r->creado_en,
                $this->safeCsvCell((string) $r->motivo),
                (string) $r->costo_total_mxn,
                $this->safeCsvCell((string) ($r->notas ?? '')),
            ]);
        }
    }

    public function safeCsvCell(string $value): string
    {
        if ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
            return "'".$value;
        }

        return $value;
    }

    private function assertTipoValido(string $tipo): void
    {
        if (! in_array($tipo, self::TIPOS_VALIDOS, true)) {
            throw new DomainProblemException(422, 'TIPO_EXPORTACION_INVALIDO', 'Tipo CSV inválido. Usa resumen, ventas, gastos o mermas.');
        }
    }
}
