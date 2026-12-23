<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Http\Controllers;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Finanzas\Actions\GenerarReporteCsvAction;
use App\Modules\Finanzas\Actions\GenerarResumenFinancieroAction;
use App\Modules\Finanzas\Jobs\EnviarReporteFinancieroCorreoJob;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

final readonly class ReporteFinancieroController
{
    private const int MAX_DIAS_REPORTE_CORREO = 366;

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
                'enviar_correo' => route('api.v1.finanzas.reportes.enviar-correo'),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    public function exportarCsv(Request $request, GenerarReporteCsvAction $csvAction): StreamedResponse
    {
        $this->ensureCanView($request);
        [$desde, $hasta] = $this->resolvePeriodo($request);

        $tipo = (string) $request->query('tipo', 'resumen');
        $filename = $csvAction->filename($tipo, $desde, $hasta);

        return response()->streamDownload(function () use ($tipo, $desde, $hasta, $csvAction): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            $csvAction->escribirEnStream($out, $tipo, $desde, $hasta);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function enviarCorreo(Request $request, AuditContextResolver $contextResolver): JsonResponse
    {
        $usuario = $this->ensureCanView($request);

        /** @var array{desde: string, hasta: string, tipos: list<string>} $validated */
        $validated = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'],
            'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'tipos' => ['required', 'array', 'min:1', 'max:4'],
            'tipos.*' => ['required', 'string', 'in:resumen,ventas,gastos,mermas'],
        ]);

        $desde = $validated['desde'];
        $hasta = $validated['hasta'];

        $dias = (int) Carbon::createFromFormat('!Y-m-d', $desde)->diffInDays(
            Carbon::createFromFormat('!Y-m-d', $hasta),
        );
        if ($dias > self::MAX_DIAS_REPORTE_CORREO) {
            throw new DomainProblemException(
                422,
                'RANGO_MAXIMO_EXCEDIDO',
                'El periodo máximo para enviar reportes por correo es de 366 días.',
            );
        }

        // Seguridad: destinatario estrictamente inmutable desde el usuario autenticado.
        $destinatario = mb_strtolower(trim((string) $usuario->email));
        if ($destinatario === '' || filter_var($destinatario, FILTER_VALIDATE_EMAIL) === false) {
            throw new DomainProblemException(
                422,
                'USUARIO_SIN_CORREO',
                'Tu cuenta de usuario no tiene un correo electrónico válido configurado.',
            );
        }

        /** @var list<string> $tipos */
        $tipos = array_values(array_unique($validated['tipos']));

        EnviarReporteFinancieroCorreoJob::dispatch(
            destinatarioEmail: $destinatario,
            destinatarioNombre: (string) $usuario->nombre,
            desde: $desde,
            hasta: $hasta,
            tipos: $tipos,
        );

        $ctx = $contextResolver->resolve();
        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuario->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => 'finanzas',
            'accion' => 'reporte_enviado_correo',
            'paso' => 'encolado',
            'estado' => EstadoAuditLog::Ok,
            'payload' => [
                'destinatario' => $destinatario,
                'desde' => $desde,
                'hasta' => $hasta,
                'tipos' => $tipos,
            ],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);

        return response()->json([
            'data' => [
                'encolado' => true,
                'destinatario' => $destinatario,
                'desde' => $desde,
                'hasta' => $hasta,
                'tipos' => $tipos,
            ],
        ], 202)->header('Cache-Control', 'no-store');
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

    private function ensureCanView(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('finanzas.ver')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para consultar reportes financieros.');
        }

        return $usuario;
    }
}
