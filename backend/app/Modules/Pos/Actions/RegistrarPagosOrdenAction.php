<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenPago;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Support\Facades\DB;

final readonly class RegistrarPagosOrdenAction
{
    public function __construct(
        private AuditContextResolver $contextResolver,
        private CuponService $cuponService,
    ) {}

    /**
     * @param  list<array{metodo_pago_id: int, monto_mxn: string, monto_recibido_mxn?: ?string, propina_mxn?: ?string, referencia?: ?string}>  $pagosInput
     */
    public function execute(Usuario $usuario, Orden $orden, array $pagosInput): Orden
    {
        if (! $usuario->can('pos.ordenes.cobrar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para cobrar órdenes.');
        }

        return DB::transaction(fn (): Orden => $this->registrarDentroDeTransaccion($usuario, $orden, $pagosInput));
    }

    /**
     * @param  list<array{metodo_pago_id: int, monto_mxn: string, monto_recibido_mxn?: ?string, propina_mxn?: ?string, referencia?: ?string}>  $pagosInput
     */
    public function registrarDentroDeTransaccion(Usuario $usuario, Orden $orden, array $pagosInput): Orden
    {
        /** @var Orden $lockedOrden */
        $lockedOrden = Orden::query()
            ->with(['estado', 'items.componentes', 'items.modificadores', 'turnoCaja'])
            ->lockForUpdate()
            ->findOrFail($orden->id);

        $estadoActual = $lockedOrden->estado?->codigo;
        if (! in_array($estadoActual, ['ABIERTA', 'EN_COCINA', 'PENDIENTE_PAGO'], true)) {
            throw new DomainProblemException(
                409,
                'ORDEN_NO_COBRABLE',
                'Solo se pueden cobrar órdenes en estado ABIERTA, EN_COCINA o PENDIENTE_PAGO.',
            );
        }

        $metodoIds = array_values(array_unique(array_map(static fn (array $p): int => $p['metodo_pago_id'], $pagosInput)));
        $metodos = MetodoPago::query()
            ->whereIn('id', $metodoIds)
            ->where('activo', true)
            ->get()
            ->keyBy('id');

        /** @var numeric-string $totalPagado */
        $totalPagado = '0.00';
        $filasPago = [];

        foreach ($pagosInput as $pago) {
            /** @var ?MetodoPago $metodo */
            $metodo = $metodos->get($pago['metodo_pago_id']);
            if ($metodo === null) {
                throw new DomainProblemException(422, 'METODO_PAGO_INVALIDO', 'Método de pago inválido o inactivo.');
            }

            $referencia = isset($pago['referencia']) ? trim($pago['referencia']) : null;
            if ($metodo->requiere_referencia && ($referencia === null || $referencia === '')) {
                throw new DomainProblemException(
                    422,
                    'REFERENCIA_REQUERIDA',
                    "El método de pago {$metodo->nombre} requiere una referencia.",
                );
            }

            /** @var numeric-string $monto */
            $monto = bcadd((string) $pago['monto_mxn'], '0', 2);
            if (bccomp($monto, '0.00', 2) <= 0) {
                throw new DomainProblemException(422, 'MONTO_PAGO_INVALIDO', 'El monto del pago debe ser mayor a 0.');
            }

            /** @var numeric-string $recibido */
            $recibido = isset($pago['monto_recibido_mxn']) && $pago['monto_recibido_mxn'] !== ''
                ? bcadd((string) $pago['monto_recibido_mxn'], '0', 2)
                : $monto;

            if (bccomp($recibido, $monto, 2) < 0) {
                throw new DomainProblemException(
                    422,
                    'MONTO_RECIBIDO_INSUFICIENTE',
                    'El monto recibido no puede ser menor al monto aplicado.',
                );
            }

            /** @var numeric-string $propina */
            $propina = isset($pago['propina_mxn']) && $pago['propina_mxn'] !== ''
                ? bcadd((string) $pago['propina_mxn'], '0', 2)
                : '0.00';

            $totalPagado = bcadd($totalPagado, $monto, 2);
            $filasPago[] = [
                'orden_id' => $lockedOrden->id,
                'metodo_pago_id' => $metodo->id,
                'monto_mxn' => $monto,
                'monto_recibido_mxn' => $recibido,
                'propina_mxn' => $propina,
                'referencia' => $referencia !== '' ? $referencia : null,
                'usuario_id' => $usuario->id,
            ];
        }

        /** @var numeric-string $totalOrden */
        $totalOrden = (string) $lockedOrden->total_mxn;
        if (bccomp($totalPagado, $totalOrden, 2) < 0) {
            throw new DomainProblemException(
                422,
                'PAGO_INSUFICIENTE',
                "La suma de pagos ({$totalPagado}) no cubre el total de la orden ({$totalOrden}).",
            );
        }

        if (bccomp($totalPagado, $totalOrden, 2) > 0) {
            throw new DomainProblemException(
                422,
                'MONTO_PAGOS_DESCUADRADO',
                "La suma de pagos ({$totalPagado}) excede el total de la orden ({$totalOrden}). El cambio se registra en el monto recibido.",
            );
        }

        foreach ($filasPago as $fila) {
            OrdenPago::query()->create($fila);
        }

        $estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();
        $lockedOrden->update([
            'estado_id' => $estadoCobrada->id,
            'cobrado_en' => now(),
        ]);

        $this->cuponService->confirmarCanjePorOrden($lockedOrden->id);

        $ctx = $this->contextResolver->resolve();
        $lockedOrden->load(['items.componentes', 'items.modificadores', 'pagos.metodoPago', 'estado', 'canalVenta', 'mesa', 'usuario']);

        OutboxEvent::query()->create([
            'event_type' => 'pos.orden.cobrada',
            'aggregate_id' => $lockedOrden->id,
            'correlation_id' => $ctx['correlation_id'],
            'payload' => [
                'orden_id' => $lockedOrden->id,
                'client_uuid' => $lockedOrden->client_uuid,
                'folio' => $lockedOrden->folio,
                'turno_caja_id' => $lockedOrden->turno_caja_id,
                'canal_venta_codigo' => $lockedOrden->canalVenta?->codigo,
                'total_mxn' => (string) $lockedOrden->total_mxn,
                'items' => $lockedOrden->items->map(static fn ($it): array => [
                    'orden_item_id' => $it->id,
                    'producto_id' => $it->producto_id,
                    'cantidad' => $it->cantidad,
                    'componentes' => $it->componentes->map(static fn ($c): array => [
                        'componente_producto_id' => $c->componente_producto_id,
                        'cantidad' => $c->cantidad,
                    ])->values()->all(),
                    'modificadores' => $it->modificadores->map(static fn ($m): array => [
                        'modificador_id' => $m->modificador_id,
                    ])->values()->all(),
                ])->values()->all(),
            ],
        ]);

        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $usuario->id,
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $lockedOrden->turnoCaja->terminal_id,
            'modulo' => 'pos',
            'accion' => 'cobrar_orden',
            'paso' => 'orden_cobrada',
            'estado' => EstadoAuditLog::Ok,
            'entidad' => 'pos.ordenes',
            'entidad_id' => (string) $lockedOrden->id,
            'payload' => [
                'folio' => $lockedOrden->folio,
                'total_mxn' => (string) $lockedOrden->total_mxn,
                'pagos_count' => count($filasPago),
            ],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);

        PosAlertVersion::bumpCaja($lockedOrden->turno_caja_id);

        if ($lockedOrden->canalVenta?->codigo === 'WHATSAPP') {
            PosAlertVersion::bump($lockedOrden->turno_caja_id);
        }

        return $lockedOrden;
    }
}
