<?php

declare(strict_types=1);

namespace App\Modules\Pos\Actions;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\ComboGrupoOpcion;
use App\Modules\Catalogo\Models\ComboItem;
use App\Modules\Catalogo\Models\MenuProducto;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Mesa;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenItemComponente;
use App\Modules\Pos\Models\OrdenItemModificador;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Actions\VerificarPinAutorizacionAction;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;

final readonly class CrearOrdenAction
{
    public function __construct(
        private RegistrarPagosOrdenAction $registrarPagos,
        private AuditContextResolver $contextResolver,
        private CuponService $cuponService,
        private VerificarPinAutorizacionAction $verificarPin,
    ) {}

    /**
     * @param  array{
     *     client_uuid: string,
     *     canal_venta_id: int,
     *     mesa_id?: ?int,
     *     referencia_cliente?: ?string,
     *     descuento_mxn?: ?string,
     *     cupon_codigo?: ?string,
     *     notas?: ?string,
     *     pin_autorizacion?: ?string,
     *     estado_inicial_codigo?: 'ABIERTA'|'PENDIENTE_PAGO',
     *     estado_operativo?: string,
     *     expira_en?: DateTimeInterface|string|null,
     *     items: list<array{
     *         producto_id: int,
     *         menu_id?: ?int,
     *         cantidad: int,
     *         nombre_custom?: ?string,
     *         precio_unitario_custom_mxn?: ?string,
     *         modificador_ids?: list<int>,
     *         opciones_combo?: list<array{grupo_id: int, producto_id: int}>,
     *         notas?: ?string
     *     }>,
     *     pagos?: list<array{metodo_pago_id: int, monto_mxn: string, monto_recibido_mxn?: ?string, propina_mxn?: ?string, referencia?: ?string}>
     * }  $data
     * @param  bool  $exigirAutorizacion  Precio libre y descuento manual piden supervisor (ventas capturadas en el POS).
     * @return array{orden: Orden, created: bool}
     */
    public function execute(Usuario $usuario, int $terminalId, array $data, bool $exigirAutorizacion = false): array
    {
        if (! $usuario->can('pos.ordenes.crear')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para crear órdenes.');
        }

        $tienePagos = isset($data['pagos']) && $data['pagos'] !== [];
        if ($tienePagos && ! $usuario->can('pos.ordenes.cobrar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'No tienes permiso para cobrar órdenes.');
        }

        // Idempotencia estricta por client_uuid antes de abrir transacción
        $existente = Orden::query()
            ->where('client_uuid', $data['client_uuid'])
            ->with(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'items.producto:id,sku', 'pagos.metodoPago', 'cancelacion.motivo'])
            ->first();

        if ($existente !== null) {
            return ['orden' => $existente, 'created' => false];
        }

        // Fuera de la transacción: los intentos de PIN deben quedar auditados aunque la orden falle.
        $autorizador = $exigirAutorizacion ? $this->autorizador($usuario, $terminalId, $data) : null;

        return DB::transaction(function () use ($usuario, $terminalId, $data, $tienePagos, $autorizador): array {
            $existenteTx = Orden::query()
                ->where('client_uuid', $data['client_uuid'])
                ->with(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'items.producto:id,sku', 'pagos.metodoPago', 'cancelacion.motivo'])
                ->first();

            if ($existenteTx !== null) {
                return ['orden' => $existenteTx, 'created' => false];
            }

            // FOR SHARE: el cierre (FOR UPDATE) espera a esta orden y la cuenta, o esta orden
            // espera al cierre y ya no encuentra el turno abierto. Debe ser el primer bloqueo.
            $turno = $this->turnoAbierto($terminalId, bloquear: true);

            /** @var ?CanalVenta $canal */
            $canal = CanalVenta::query()->where('activo', true)->find($data['canal_venta_id']);
            if ($canal === null) {
                throw new DomainProblemException(422, 'CANAL_INVALIDO', 'El canal de venta no existe o está inactivo.');
            }

            $mesaId = $data['mesa_id'] ?? null;
            if ($canal->requiere_mesa && $mesaId === null) {
                throw new DomainProblemException(422, 'MESA_REQUERIDA', 'El canal seleccionado requiere asignar una mesa.');
            }
            if ($mesaId !== null && ! Mesa::query()->where('activa', true)->whereKey($mesaId)->exists()) {
                throw new DomainProblemException(422, 'MESA_INVALIDA', 'La mesa seleccionada no existe o está inactiva.');
            }

            $estadoCodigo = $data['estado_inicial_codigo'] ?? 'ABIERTA';
            $estadoInicial = EstadoOrden::query()->where('codigo', $estadoCodigo)->firstOrFail();
            $estadoOperativo = $data['estado_operativo']
                ?? ($estadoCodigo === 'PENDIENTE_PAGO' ? Orden::OPERATIVO_PENDIENTE_VALIDACION : Orden::OPERATIVO_EN_COCINA);

            $orden = Orden::query()->create([
                'client_uuid' => $data['client_uuid'],
                'folio' => 'TMP-'.$data['client_uuid'],
                'turno_caja_id' => $turno->id,
                'usuario_id' => $usuario->id,
                'canal_venta_id' => $canal->id,
                'mesa_id' => $mesaId,
                'referencia_cliente' => $data['referencia_cliente'] ?? null,
                'estado_id' => $estadoInicial->id,
                'estado_operativo' => $estadoOperativo,
                'expira_en' => $data['expira_en'] ?? null,
                'subtotal_mxn' => '0.00',
                'impuestos_mxn' => '0.00',
                'descuento_mxn' => '0.00',
                'total_mxn' => '0.00',
                'notas' => $data['notas'] ?? null,
            ]);

            $folio = sprintf('ORD-%s-%06d', now()->format('Ymd'), $orden->id);

            $productoIds = array_values(array_unique(array_map(static fn (array $i): int => $i['producto_id'], $data['items'])));
            $productos = Producto::query()
                ->whereIn('id', $productoIds)
                ->where('activo', true)
                ->with(['componentesCombo', 'gruposCombo.opciones', 'modificadores:id'])
                ->get()
                ->keyBy('id');

            $allModIds = [];
            foreach ($data['items'] as $it) {
                foreach ($it['modificador_ids'] ?? [] as $mid) {
                    $allModIds[] = $mid;
                }
            }
            $modificadoresMap = $allModIds !== []
                ? Modificador::query()->whereIn('id', array_unique($allModIds))->where('activo', true)->get()->keyBy('id')
                : collect();

            /** @var numeric-string $subtotalOrden */
            $subtotalOrden = '0.00';
            /** @var numeric-string $impuestosOrden */
            $impuestosOrden = '0.00';

            foreach ($data['items'] as $itemData) {
                /** @var ?Producto $producto */
                $producto = $productos->get($itemData['producto_id']);
                if ($producto === null) {
                    throw new DomainProblemException(422, 'PRODUCTO_INVALIDO', 'Producto no encontrado o inactivo.');
                }
                if ($producto->agotado_hoy) {
                    throw new DomainProblemException(
                        409,
                        'PRODUCTO_AGOTADO',
                        "El producto '{$producto->nombre}' se encuentra agotado por hoy.",
                    );
                }

                $cantidad = $itemData['cantidad'];
                $menuId = $itemData['menu_id'] ?? null;

                // 1. Precio base / menú / custom
                if ($producto->tipo === TipoProducto::Especial) {
                    $nombreSnapshot = trim((string) ($itemData['nombre_custom'] ?? ''));
                    if ($nombreSnapshot === '') {
                        throw new DomainProblemException(422, 'CUSTOM_NOMBRE_REQUERIDO', 'Un producto especial requiere descripción.');
                    }
                    if (! isset($itemData['precio_unitario_custom_mxn']) || $itemData['precio_unitario_custom_mxn'] === '') {
                        throw new DomainProblemException(422, 'CUSTOM_PRECIO_REQUERIDO', 'Un producto especial requiere precio unitario.');
                    }
                    /** @var numeric-string $precioBase */
                    $precioBase = bcadd((string) $itemData['precio_unitario_custom_mxn'], '0', 2);
                } else {
                    $nombreSnapshot = $producto->nombre;
                    /** @var numeric-string $precioBase */
                    $precioBase = (string) $producto->precio_base_mxn;

                    if ($menuId !== null) {
                        $menuProd = MenuProducto::query()
                            ->where('menu_id', $menuId)
                            ->where('producto_id', $producto->id)
                            ->where('activo', true)
                            ->first();
                        if ($menuProd !== null && $menuProd->precio_menu_mxn !== null) {
                            /** @var numeric-string $precioBase */
                            $precioBase = (string) $menuProd->precio_menu_mxn;
                        }
                    }
                }

                // 2. Modificadores
                /** @var numeric-string $extrasUnitario */
                $extrasUnitario = '0.00';
                $modSnapshots = [];
                foreach ($itemData['modificador_ids'] ?? [] as $modId) {
                    /** @var ?Modificador $mod */
                    $mod = $modificadoresMap->get($modId);
                    if ($mod === null) {
                        throw new DomainProblemException(422, 'MODIFICADOR_INVALIDO', 'Modificador inválido o inactivo.');
                    }
                    if (! $producto->modificadores->contains('id', $mod->id)) {
                        throw new DomainProblemException(422, 'MODIFICADOR_INVALIDO', "El extra '{$mod->nombre}' no está disponible para '{$producto->nombre}'.");
                    }
                    /** @var numeric-string $precioMod */
                    $precioMod = (string) $mod->precio_extra_mxn;
                    $extrasUnitario = bcadd($extrasUnitario, $precioMod, 2);
                    $modSnapshots[] = [
                        'modificador_id' => $mod->id,
                        'nombre_snapshot' => $mod->nombre,
                        'precio_extra_mxn' => $precioMod,
                    ];
                }

                // 3. Componentes de combo (fijos + grupos elegibles)
                /** @var array<int, array{componente_producto_id: int, nombre_snapshot: string, cantidad: int, precio_extra_total_mxn: numeric-string}> $compSnapshots */
                $compSnapshots = [];
                if ($producto->tipo === TipoProducto::Combo) {
                    foreach ($producto->componentesCombo as $comp) {
                        if ($comp->agotado_hoy) {
                            throw new DomainProblemException(
                                409,
                                'PRODUCTO_AGOTADO',
                                "El componente '{$comp->nombre}' del combo '{$producto->nombre}' se encuentra agotado por hoy.",
                            );
                        }
                        /** @var ComboItem $pivot */
                        $pivot = $comp->pivot;
                        $qty = $pivot->cantidad * $cantidad;
                        $compSnapshots[$comp->id] = [
                            'componente_producto_id' => $comp->id,
                            'nombre_snapshot' => $comp->nombre,
                            'cantidad' => $qty,
                            'precio_extra_total_mxn' => '0.00',
                        ];
                    }

                    $opcionesPorGrupo = [];
                    foreach ($itemData['opciones_combo'] ?? [] as $sel) {
                        $opcionesPorGrupo[$sel['grupo_id']][] = $sel['producto_id'];
                    }

                    foreach ($producto->gruposCombo as $grupo) {
                        $seleccionados = $opcionesPorGrupo[$grupo->id] ?? [];
                        if (count($seleccionados) !== $grupo->cantidad_requerida) {
                            throw new DomainProblemException(
                                422,
                                'COMBO_OPCIONES_INCOMPLETAS',
                                "El grupo '{$grupo->nombre}' requiere exactamente {$grupo->cantidad_requerida} selección(es).",
                            );
                        }

                        $opcionesValidas = $grupo->opciones->keyBy('id');
                        foreach ($seleccionados as $opProdId) {
                            /** @var ?Producto $opProd */
                            $opProd = $opcionesValidas->get($opProdId);
                            if ($opProd === null) {
                                throw new DomainProblemException(
                                    422,
                                    'COMBO_OPCION_INVALIDA',
                                    "Opción inválida para el grupo '{$grupo->nombre}'.",
                                );
                            }
                            /** @var ComboGrupoOpcion $opPivot */
                            $opPivot = $opProd->pivot;
                            if (! $opPivot->activo) {
                                throw new DomainProblemException(422, 'COMBO_OPCION_INACTIVA', 'Opción de combo inactiva.');
                            }
                            if ($opProd->agotado_hoy) {
                                throw new DomainProblemException(
                                    409,
                                    'PRODUCTO_AGOTADO',
                                    "La opción '{$opProd->nombre}' del combo '{$producto->nombre}' se encuentra agotada por hoy.",
                                );
                            }

                            /** @var numeric-string $precioExtraOp */
                            $precioExtraOp = (string) $opPivot->precio_extra_mxn;
                            $extrasUnitario = bcadd($extrasUnitario, $precioExtraOp, 2);
                            /** @var numeric-string $precioExtraLinea */
                            $precioExtraLinea = bcmul($precioExtraOp, (string) $cantidad, 2);

                            if (isset($compSnapshots[$opProd->id])) {
                                $compSnapshots[$opProd->id]['cantidad'] += $cantidad;
                                $compSnapshots[$opProd->id]['precio_extra_total_mxn'] = bcadd(
                                    $compSnapshots[$opProd->id]['precio_extra_total_mxn'],
                                    $precioExtraLinea,
                                    2,
                                );
                            } else {
                                $compSnapshots[$opProd->id] = [
                                    'componente_producto_id' => $opProd->id,
                                    'nombre_snapshot' => $opProd->nombre,
                                    'cantidad' => $cantidad,
                                    'precio_extra_total_mxn' => $precioExtraLinea,
                                ];
                            }
                        }
                    }
                }

                $precioUnitarioFinal = bcadd($precioBase, $extrasUnitario, 2);
                $lineaSubtotal = bcmul($precioUnitarioFinal, (string) $cantidad, 2);
                $subtotalOrden = bcadd($subtotalOrden, $lineaSubtotal, 2);

                // Precio final al cliente: desglose informativo de IVA cuando tasa_iva > 0
                /** @var numeric-string $tasaIva */
                $tasaIva = (string) $producto->tasa_iva;
                if (bccomp($tasaIva, '0.0000', 4) > 0) {
                    $divisor = bcadd('1', $tasaIva, 4);
                    $baseSinIva = bcdiv($lineaSubtotal, $divisor, 2);
                    $impuestosOrden = bcadd($impuestosOrden, bcsub($lineaSubtotal, $baseSinIva, 2), 2);
                }

                $ordenItem = OrdenItem::query()->create([
                    'orden_id' => $orden->id,
                    'producto_id' => $producto->id,
                    'menu_id' => $menuId,
                    'nombre_snapshot' => $nombreSnapshot,
                    'cantidad' => $cantidad,
                    'precio_unitario_mxn' => $precioUnitarioFinal,
                    'tasa_iva_snapshot' => $tasaIva,
                    'estado' => EstadoOrdenItem::Activo,
                    'notas' => $itemData['notas'] ?? null,
                ]);

                foreach ($modSnapshots as $ms) {
                    OrdenItemModificador::query()->create([
                        'orden_item_id' => $ordenItem->id,
                        ...$ms,
                    ]);
                }

                foreach ($compSnapshots as $cs) {
                    OrdenItemComponente::query()->create([
                        'orden_item_id' => $ordenItem->id,
                        ...$cs,
                    ]);
                }
            }

            $cuponCodigo = isset($data['cupon_codigo']) ? trim($data['cupon_codigo']) : '';
            $cuponReservado = null;

            if ($cuponCodigo !== '') {
                $validacionCupon = $this->cuponService->validarParaOrden(
                    codigo: $cuponCodigo,
                    subtotalSinRegalo: (float) $subtotalOrden,
                    bloquear: true,
                );
                $cuponReservado = $validacionCupon['cupon'];
                $productoRegalo = $validacionCupon['producto'];
                /** @var numeric-string $precioRegalo */
                $precioRegalo = bcadd((string) $productoRegalo->precio_base_mxn, '0', 2);
                /** @var numeric-string $tasaIvaRegalo */
                $tasaIvaRegalo = (string) $productoRegalo->tasa_iva;

                $subtotalOrden = bcadd($subtotalOrden, $precioRegalo, 2);
                if (bccomp($tasaIvaRegalo, '0.0000', 4) > 0) {
                    $divisorRegalo = bcadd('1', $tasaIvaRegalo, 4);
                    $baseSinIvaRegalo = bcdiv($precioRegalo, $divisorRegalo, 2);
                    $impuestosOrden = bcadd($impuestosOrden, bcsub($precioRegalo, $baseSinIvaRegalo, 2), 2);
                }

                OrdenItem::query()->create([
                    'orden_id' => $orden->id,
                    'producto_id' => $productoRegalo->id,
                    'menu_id' => null,
                    'nombre_snapshot' => $productoRegalo->nombre.' (Regalo cupón '.$cuponReservado->codigo.')',
                    'cantidad' => 1,
                    'precio_unitario_mxn' => $precioRegalo,
                    'tasa_iva_snapshot' => $tasaIvaRegalo,
                    'estado' => EstadoOrdenItem::Activo,
                    'notas' => 'Cupón '.$cuponReservado->codigo,
                ]);

                // El descuento de cupón siempre se calcula en el servidor.
                $descuento = $precioRegalo;
            } else {
                /** @var numeric-string $descuento */
                $descuento = isset($data['descuento_mxn']) && $data['descuento_mxn'] !== ''
                    ? bcadd((string) $data['descuento_mxn'], '0', 2)
                    : '0.00';
            }

            if (bccomp($descuento, $subtotalOrden, 2) > 0) {
                throw new DomainProblemException(422, 'DESCUENTO_EXCEDE_SUBTOTAL', 'El descuento no puede exceder el subtotal.');
            }

            $totalOrden = bcsub($subtotalOrden, $descuento, 2);

            if ($cuponReservado !== null) {
                $this->cuponService->reservarEnOrden($cuponReservado, $orden->id, (float) $descuento);
            }

            $orden->update([
                'folio' => $folio,
                'subtotal_mxn' => $subtotalOrden,
                'impuestos_mxn' => $impuestosOrden,
                'descuento_mxn' => $descuento,
                'total_mxn' => $totalOrden,
            ]);

            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $usuario->id,
                'rol_snapshot' => $ctx['rol_snapshot'],
                'terminal_id' => $terminalId,
                'modulo' => 'pos',
                'accion' => 'crear_orden',
                'paso' => 'orden_creada',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.ordenes',
                'entidad_id' => (string) $orden->id,
                'payload' => [
                    'folio' => $folio,
                    'client_uuid' => $orden->client_uuid,
                    'total_mxn' => $totalOrden,
                    'items_count' => count($data['items']),
                    ...($autorizador === null ? [] : ['autorizado_por_id' => $autorizador->id]),
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => $ctx['user_agent'],
            ]);

            if ($tienePagos) {
                $orden = $this->registrarPagos->registrarDentroDeTransaccion($usuario, $orden, $data['pagos']);
            } else {
                $orden->load(['estado', 'canalVenta', 'mesa', 'usuario', 'items.componentes', 'items.modificadores', 'pagos.metodoPago', 'cancelacion.motivo']);
            }

            return ['orden' => $orden, 'created' => true];
        });
    }

    private function turnoAbierto(int $terminalId, bool $bloquear = false): TurnoCaja
    {
        /** @var ?TurnoCaja $turno */
        $turno = TurnoCaja::query()
            ->where('terminal_id', $terminalId)
            ->where('estado', EstadoTurnoCaja::Abierto)
            ->when($bloquear, static fn ($q) => $q->sharedLock())
            ->first();

        return $turno ?? throw new DomainProblemException(
            409,
            'TURNO_NO_ABIERTO',
            'Debes abrir un turno de caja en esta terminal antes de registrar órdenes.',
        );
    }

    /**
     * Quién autoriza la orden, o null si no lleva precio libre ni descuento manual.
     *
     * @param  array{
     *     items: list<array{producto_id: int, precio_unitario_custom_mxn?: ?string}>,
     *     descuento_mxn?: ?string,
     *     cupon_codigo?: ?string,
     *     pin_autorizacion?: ?string
     * }  $data
     */
    private function autorizador(Usuario $usuario, int $terminalId, array $data): ?Usuario
    {
        $especialesIds = Producto::query()
            ->whereIn('id', array_column($data['items'], 'producto_id'))
            ->where('tipo', TipoProducto::Especial)
            ->pluck('id')
            ->all();

        foreach ($data['items'] as $item) {
            $precio = (string) ($item['precio_unitario_custom_mxn'] ?? '');
            // El precio ausente lo reporta la validación del ítem (CUSTOM_PRECIO_REQUERIDO).
            if ($precio !== '' && in_array($item['producto_id'], $especialesIds, false) && bccomp($precio, '0', 2) <= 0) {
                throw new DomainProblemException(422, 'CUSTOM_PRECIO_INVALIDO', 'El precio de un producto especial debe ser mayor a cero.');
            }
        }

        $descuentoManual = trim((string) ($data['cupon_codigo'] ?? '')) === ''
            && bccomp((string) ($data['descuento_mxn'] ?? '0'), '0', 2) > 0;

        if ($especialesIds === [] && ! $descuentoManual) {
            return null;
        }

        if ($usuario->can('pos.ordenes.cancelar')) {
            return $usuario;
        }

        $pin = (string) ($data['pin_autorizacion'] ?? '');
        if ($pin === '') {
            throw new DomainProblemException(403, 'PIN_AUTORIZACION_REQUERIDO', 'Se requiere el PIN de un supervisor para vender a precio libre o con descuento.');
        }

        // Sin turno no hay venta posible: no se gasta un intento de PIN.
        $this->turnoAbierto($terminalId);

        $autorizador = $this->verificarPin->execute($usuario, $pin, 'crear_orden');

        if (! $autorizador->can('pos.ordenes.cancelar')) {
            throw new DomainProblemException(403, 'PERMISO_DENEGADO', 'El autorizador no tiene permiso para autorizar esta venta.');
        }

        return $autorizador;
    }
}
