<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Http\Controllers;

use App\Modules\Finanzas\Actions\GenerarResumenFinancieroAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ReporteFinancieroController
{
    public function resumen(Request $request, GenerarResumenFinancieroAction $action): JsonResponse
    {
        $this->ensureCanView($request);
        [$desde, $hasta] = $this->resolvePeriodo($request);

        $data = $action->execute($desde, $hasta);

        return response()->json([
            'data' => $data,
            'links' => [
                'self' => route('api.v1.finanzas.reportes.resumen', ['desde' => $desde, 'hasta' => $hasta]),
                'mermas' => route('api.v1.finanzas.mermas.index', ['desde' => $desde, 'hasta' => $hasta]),
                'gastos' => route('api.v1.finanzas.gastos.index', ['desde' => $desde, 'hasta' => $hasta]),
                'exportar_resumen_csv' => route('api.v1.finanzas.reportes.exportar-csv', ['desde' => $desde, 'hasta' => $hasta, 'tipo' => 'resumen']),
                'exportar_ventas_csv' => route('api.v1.finanzas.reportes.exportar-csv', ['desde' => $desde, 'hasta' => $hasta, 'tipo' => 'ventas']),
                'exportar_gastos_csv' => route('api.v1.finanzas.reportes.exportar-csv', ['desde' => $desde, 'hasta' => $hasta, 'tipo' => 'gastos']),
                'exportar_mermas_csv' => route('api.v1.finanzas.reportes.exportar-csv', ['desde' => $desde, 'hasta' => $hasta, 'tipo' => 'mermas']),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function exportarCsv(Request $request, GenerarResumenFinancieroAction $action): StreamedResponse
    {
        $this->ensureCanView($request);
        [$desde, $hasta] = $this->resolvePeriodo($request);

        $tipo = (string) $request->query('tipo', 'resumen');
        if (! in_array($tipo, ['resumen', 'ventas', 'gastos', 'mermas'], true)) {
            throw new DomainProblemException(422, 'TIPO_EXPORTACION_INVALIDO', 'Tipo CSV inválido. Usa resumen, ventas, gastos o mermas.');
        }

        $filename = "birrieria-{$tipo}-{$desde}-a-{$hasta}.csv";

        return response()->streamDownload(function () use ($tipo, $desde, $hasta, $action): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            // BOM UTF-8 para compatibilidad directa con Excel
            fwrite($out, "\xEF\xBB\xBF");

            $inicio = "{$desde} 00:00:00";
            $fin = "{$hasta} 23:59:59.999999";

            if ($tipo === 'resumen') {
                $resumen = $action->execute($desde, $hasta);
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
            } elseif ($tipo === 'ventas') {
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
            } elseif ($tipo === 'gastos') {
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
            } else {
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

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** @return array{0: string, 1: string} */
    private function resolvePeriodo(Request $request): array
    {
        $desde = trim((string) $request->query('desde', now()->startOfMonth()->toDateString()));
        $hasta = trim((string) $request->query('hasta', now()->toDateString()));

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            throw new DomainProblemException(422, 'PERIODO_INVALIDO', 'Las fechas desde y hasta deben usar formato YYYY-MM-DD.');
        }

        if ($desde > $hasta) {
            throw new DomainProblemException(422, 'PERIODO_INVALIDO', 'La fecha inicial no puede ser mayor que la fecha final.');
        }

        return [$desde, $hasta];
    }

    private function safeCsvCell(string $value): string
    {
        if ($value !== '' && strpbrk($value[0], "=+-@\t\r") !== false) {
            return "'".$value;
        }

        return $value;
    }

    private function ensureCanView(Request $request): void
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('finanzas.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar reportes financieros.');
        }
    }
}
