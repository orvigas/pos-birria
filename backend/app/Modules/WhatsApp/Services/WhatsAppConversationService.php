<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\ComboGrupoOpcion;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\MenuProducto;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Actions\CrearOrdenAction;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Spatie\Permission\Models\Role;

final readonly class WhatsAppConversationService
{
    private const BOT_USER_EMAIL = 'bot-whatsapp@sistema.local';

    /** @var array<int, string> */
    private const DIAS_SEMANA = [
        1 => 'Lun',
        2 => 'Mar',
        3 => 'Mié',
        4 => 'Jue',
        5 => 'Vie',
        6 => 'Sáb',
        7 => 'Dom',
    ];

    public function __construct(
        private MetaCloudApiClient $client,
        private CrearOrdenAction $crearOrden,
    ) {}

    public function handleIncomingMessage(
        string $from,
        string $wamid,
        string $text,
        ?string $interactiveId,
        string $contactName,
    ): void {
        $phoneHash = $this->phoneHash($from);

        if (RateLimiter::tooManyAttempts("wa:rate:{$phoneHash}", 20)) {
            Log::notice('WhatsApp rate limit exceeded for sender.', ['phone_hash' => substr($phoneHash, 0, 12)]);

            return;
        }
        RateLimiter::hit("wa:rate:{$phoneHash}", 60);

        Cache::lock("wa:lock:{$phoneHash}", 15)->block(10, function () use ($from, $phoneHash, $text, $interactiveId, $contactName): void {
            $this->processLocked($from, $phoneHash, trim($text), $interactiveId, trim($contactName));
        });
    }

    private function processLocked(
        string $from,
        string $phoneHash,
        string $text,
        ?string $interactiveId,
        string $contactName,
    ): void {
        $session = $this->loadSession($phoneHash);
        $lowerText = mb_strtolower($text);

        // Comandos globales en cualquier estado
        if (in_array($lowerText, ['cancelar', 'reiniciar', 'salir'], true) || $interactiveId === 'btn_cancelar_orden') {
            $this->clearSession($phoneHash);
            $this->sendWelcome($from, $contactName, []);

            return;
        }

        if ($interactiveId === 'btn_horarios' || in_array($lowerText, ['horario', 'horarios'], true)) {
            $this->client->sendText($from, $this->formatHorariosMessage());

            return;
        }

        if (in_array($lowerText, ['hola', 'menu', 'menú', 'inicio', 'buenos dias', 'buenas tardes', 'buenas noches'], true)) {
            $session['state'] = 'inicio';
            $session['pending_combo'] = null;
            $this->saveSession($phoneHash, $session);
            $this->sendWelcome($from, $contactName, $session['cart']);

            return;
        }

        // Botones compartidos entre estados
        if ($interactiveId === 'btn_ver_menu' || $interactiveId === 'btn_agregar_mas' || $interactiveId === 'btn_volver_menu') {
            if (! $this->hasOpenShift()) {
                $this->client->sendText($from, $this->formatClosedShiftMessage());

                return;
            }
            $session['state'] = 'categoria';
            $session['pending_combo'] = null;
            $this->saveSession($phoneHash, $session);
            $this->sendCategoriesList($from);

            return;
        }

        if ($interactiveId === 'btn_vaciar') {
            $session['cart'] = [];
            $session['pending_combo'] = null;
            $session['state'] = 'inicio';
            $this->saveSession($phoneHash, $session);
            $this->sendWelcome($from, $contactName, []);

            return;
        }

        if ($interactiveId === 'btn_mi_pedido') {
            if ($session['cart'] === []) {
                $this->sendWelcome($from, $contactName, []);

                return;
            }
            $this->sendCartActions($from, $session['cart']);

            return;
        }

        if ($interactiveId === 'btn_finalizar') {
            if ($session['cart'] === []) {
                $this->sendCategoriesList($from);

                return;
            }
            $session['state'] = 'entrega_y_datos';
            $session['entrega'] = null;
            $session['direccion'] = null;
            $this->saveSession($phoneHash, $session);
            $this->sendDeliveryChoice($from);

            return;
        }

        match ($session['state']) {
            'categoria' => $this->handleCategoriaState($from, $phoneHash, $session, $interactiveId),
            'producto' => $this->handleProductoState($from, $phoneHash, $session, $interactiveId),
            'combo_opciones' => $this->handleComboOpcionesState($from, $phoneHash, $session, $interactiveId),
            'entrega_y_datos' => $this->handleEntregaYDatosState($from, $phoneHash, $session, $text, $interactiveId, $contactName),
            'confirmacion' => $this->handleConfirmacionState($from, $phoneHash, $session, $interactiveId, $contactName),
            default => $this->sendWelcome($from, $contactName, $session['cart']),
        };
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleCategoriaState(string $from, string $phoneHash, array $session, ?string $interactiveId): void
    {
        if ($interactiveId !== null && str_starts_with($interactiveId, 'cat_')) {
            $catId = (int) substr($interactiveId, 4);
            if ($catId > 0) {
                $session['selected_categoria_id'] = $catId;
                $session['state'] = 'producto';
                $this->saveSession($phoneHash, $session);
                $this->sendProductsList($from, $catId);

                return;
            }
        }

        $this->sendCategoriesList($from);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleProductoState(string $from, string $phoneHash, array $session, ?string $interactiveId): void
    {
        if ($interactiveId !== null && str_starts_with($interactiveId, 'cat_')) {
            $this->handleCategoriaState($from, $phoneHash, $session, $interactiveId);

            return;
        }

        if ($interactiveId !== null && preg_match('/^prod_(\d+)_(\d+)$/', $interactiveId, $m) === 1) {
            $menuId = (int) $m[1];
            $productoId = (int) $m[2];

            $producto = Producto::query()
                ->whereKey($productoId)
                ->where('activo', true)
                ->where('tipo', '!=', TipoProducto::Especial->value)
                ->with(['gruposCombo' => static fn ($q) => $q->orderBy('orden_display')->with('opciones')])
                ->first();

            if ($producto === null) {
                $this->client->sendText($from, 'Ese producto ya no está disponible. Elige otro del menú.');
                $this->sendCategoriesList($from);

                return;
            }

            $precioEfectivo = $this->resolveProductPrice($producto, $menuId);

            if ($producto->tipo === TipoProducto::Combo && $producto->gruposCombo->isNotEmpty()) {
                $grupos = [];
                foreach ($producto->gruposCombo as $g) {
                    $grupos[] = [
                        'grupo_id' => $g->id,
                        'nombre' => $g->nombre,
                        'cantidad_requerida' => $g->cantidad_requerida,
                    ];
                }

                $session['pending_combo'] = [
                    'producto_id' => $producto->id,
                    'menu_id' => $menuId > 0 ? $menuId : null,
                    'nombre' => $producto->nombre,
                    'precio_mxn' => $precioEfectivo,
                    'grupos' => $grupos,
                    'grupo_index' => 0,
                    'opciones_elegidas' => [],
                ];
                $session['state'] = 'combo_opciones';
                $this->saveSession($phoneHash, $session);
                $this->sendComboGroupOptions($from, $producto->nombre, $grupos[0]['grupo_id']);

                return;
            }

            $session['cart'] = $this->addItemToCart($session['cart'], [
                'producto_id' => $producto->id,
                'menu_id' => $menuId > 0 ? $menuId : null,
                'nombre' => $producto->nombre,
                'precio_mxn' => $precioEfectivo,
                'cantidad' => 1,
                'opciones_combo' => [],
            ]);
            $session['state'] = 'producto';
            $this->saveSession($phoneHash, $session);
            $this->sendCartActions($from, $session['cart']);

            return;
        }

        $catId = is_int($session['selected_categoria_id']) ? $session['selected_categoria_id'] : 0;
        if ($catId > 0) {
            $this->sendProductsList($from, $catId);
        } else {
            $this->sendCategoriesList($from);
        }
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleComboOpcionesState(string $from, string $phoneHash, array $session, ?string $interactiveId): void
    {
        /** @var ?array{
         *     producto_id: int,
         *     menu_id: ?int,
         *     nombre: string,
         *     precio_mxn: string,
         *     grupos: list<array{grupo_id: int, nombre: string, cantidad_requerida: int}>,
         *     grupo_index: int,
         *     opciones_elegidas: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>
         * } $pending
         */
        $pending = is_array($session['pending_combo']) ? $session['pending_combo'] : null;
        if ($pending === null) {
            $session['state'] = 'categoria';
            $this->saveSession($phoneHash, $session);
            $this->sendCategoriesList($from);

            return;
        }

        $grupoActual = $pending['grupos'][$pending['grupo_index']] ?? null;
        if ($grupoActual === null) {
            $session['pending_combo'] = null;
            $session['state'] = 'categoria';
            $this->saveSession($phoneHash, $session);
            $this->sendCategoriesList($from);

            return;
        }

        if ($interactiveId !== null && preg_match('/^opt_(\d+)_(\d+)$/', $interactiveId, $m) === 1) {
            $grupoId = (int) $m[1];
            $opcionProdId = (int) $m[2];

            if ($grupoId === $grupoActual['grupo_id']) {
                $grupoModel = ComboGrupo::query()->with('opciones')->find($grupoId);
                $opcionModel = $grupoModel?->opciones->firstWhere('id', $opcionProdId);

                if ($opcionModel !== null) {
                    /** @var ComboGrupoOpcion $opPivot */
                    $opPivot = $opcionModel->pivot;
                    if ($opPivot->activo) {
                        $pending['opciones_elegidas'][] = [
                            'grupo_id' => $grupoId,
                            'producto_id' => $opcionModel->id,
                            'nombre' => $opcionModel->nombre,
                            'precio_extra_mxn' => (string) $opPivot->precio_extra_mxn,
                        ];

                        $countInGroup = count(array_filter(
                            $pending['opciones_elegidas'],
                            static fn (array $o): bool => $o['grupo_id'] === $grupoId,
                        ));

                        if ($countInGroup >= $grupoActual['cantidad_requerida']) {
                            $pending['grupo_index']++;
                        }

                        if (! isset($pending['grupos'][$pending['grupo_index']])) {
                            $session['cart'] = $this->addItemToCart($session['cart'], [
                                'producto_id' => $pending['producto_id'],
                                'menu_id' => $pending['menu_id'],
                                'nombre' => $pending['nombre'],
                                'precio_mxn' => $pending['precio_mxn'],
                                'cantidad' => 1,
                                'opciones_combo' => $pending['opciones_elegidas'],
                            ]);
                            $session['pending_combo'] = null;
                            $session['state'] = 'producto';
                            $this->saveSession($phoneHash, $session);
                            $this->sendCartActions($from, $session['cart']);

                            return;
                        }

                        $session['pending_combo'] = $pending;
                        $this->saveSession($phoneHash, $session);
                        $nextGroup = $pending['grupos'][$pending['grupo_index']];
                        $this->sendComboGroupOptions($from, $pending['nombre'], $nextGroup['grupo_id']);

                        return;
                    }
                }
            }
        }

        $this->sendComboGroupOptions($from, $pending['nombre'], $grupoActual['grupo_id']);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleEntregaYDatosState(
        string $from,
        string $phoneHash,
        array $session,
        string $text,
        ?string $interactiveId,
        string $contactName,
    ): void {
        if ($interactiveId === 'btn_recoger') {
            $session['entrega'] = 'RECOGER';
            $session['nombre_cliente'] = $contactName !== '' ? $contactName : 'Cliente WhatsApp';
            $session['direccion'] = null;
            $session['state'] = 'confirmacion';
            $this->saveSession($phoneHash, $session);
            $this->sendOrderConfirmationPrompt($from, $session);

            return;
        }

        if ($interactiveId === 'btn_domicilio') {
            $session['entrega'] = 'DOMICILIO';
            $session['nombre_cliente'] = $contactName !== '' ? $contactName : 'Cliente WhatsApp';
            $this->saveSession($phoneHash, $session);
            $this->client->sendText(
                $from,
                '📍 Por favor escribe tu *dirección completa* (calle, número, colonia y referencias) en un solo mensaje.',
            );

            return;
        }

        if ($session['entrega'] === 'DOMICILIO' && $text !== '') {
            $session['direccion'] = mb_substr($text, 0, 250);
            $session['state'] = 'confirmacion';
            $this->saveSession($phoneHash, $session);
            $this->sendOrderConfirmationPrompt($from, $session);

            return;
        }

        $this->sendDeliveryChoice($from);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleConfirmacionState(
        string $from,
        string $phoneHash,
        array $session,
        ?string $interactiveId,
        string $contactName,
    ): void {
        if ($interactiveId !== 'btn_confirmar_orden') {
            $this->sendOrderConfirmationPrompt($from, $session);

            return;
        }

        $terminal = $this->resolveTerminal();
        if ($terminal === null || ! $this->hasOpenShiftForTerminal($terminal->id)) {
            $this->client->sendText($from, $this->formatClosedShiftMessage());

            return;
        }

        $canal = CanalVenta::query()->where('codigo', 'WHATSAPP')->where('activo', true)->first();
        if ($canal === null) {
            Log::error('WhatsApp CanalVenta WHATSAPP not found or inactive.');
            $this->client->sendText($from, 'En este momento no pudimos registrar tu pedido. Intenta más tarde.');

            return;
        }

        $botUser = $this->resolveBotUser();
        Context::add('usuario_id', $botUser->id);

        /** @var list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}> $cart */
        $cart = $session['cart'];
        $itemsPayload = [];
        foreach ($cart as $item) {
            $entry = [
                'producto_id' => $item['producto_id'],
                'menu_id' => $item['menu_id'],
                'cantidad' => $item['cantidad'],
            ];
            if ($item['opciones_combo'] !== []) {
                $entry['opciones_combo'] = array_map(
                    static fn (array $o): array => [
                        'grupo_id' => $o['grupo_id'],
                        'producto_id' => $o['producto_id'],
                    ],
                    $item['opciones_combo'],
                );
            }
            $itemsPayload[] = $entry;
        }

        $draftUuid = is_string($session['draft_uuid']) && $session['draft_uuid'] !== ''
            ? $session['draft_uuid']
            : (string) Str::uuid();

        $clientUuid = Uuid::uuid5(Uuid::NAMESPACE_URL, "wa-order:{$phoneHash}:{$draftUuid}")->toString();
        $clienteNombre = is_string($session['nombre_cliente']) && $session['nombre_cliente'] !== ''
            ? $session['nombre_cliente']
            : ($contactName !== '' ? $contactName : 'Cliente');
        $shortPhone = substr($this->client->normalizeOutboundPhone($from), -4);
        $referenciaCliente = mb_substr("WA {$clienteNombre} ({$shortPhone})", 0, 120);

        $entregaLabel = $session['entrega'] === 'DOMICILIO' ? 'Envío a domicilio' : 'Recoger en local';
        $notasParts = ["Canal: WhatsApp ({$entregaLabel})"];
        if (is_string($session['direccion']) && $session['direccion'] !== '') {
            $notasParts[] = "Dirección: {$session['direccion']}";
        }
        $notas = mb_substr(implode(' | ', $notasParts), 0, 500);

        try {
            $result = $this->crearOrden->execute($botUser, $terminal->id, [
                'client_uuid' => $clientUuid,
                'canal_venta_id' => $canal->id,
                'referencia_cliente' => $referenciaCliente,
                'notas' => $notas,
                'items' => $itemsPayload,
            ]);
        } catch (DomainProblemException $e) {
            if ($e->errorCode === 'TURNO_NO_ABIERTO') {
                $this->client->sendText($from, $this->formatClosedShiftMessage());

                return;
            }
            Log::warning('WhatsApp order creation domain error.', ['code' => $e->errorCode, 'detail' => $e->detail]);
            $this->client->sendText($from, 'Hubo un problema con los productos de tu pedido. Escribe *menú* para intentar de nuevo.');

            return;
        }

        $orden = $result['orden'];

        if ($result['created']) {
            PosAlertVersion::bump($orden->turno_caja_id);

            EnviarPushOrdenNuevaJob::dispatch($orden->id)->onQueue('push');
        }

        $this->clearSession($phoneHash);

        $this->client->sendText(
            $from,
            "✅ *¡Pedido recibido!*\n\n"
            ."Folio: *{$orden->folio}*\n"
            ."Total: *\${$orden->total_mxn} MXN*\n"
            ."Entrega: *{$entregaLabel}*\n\n"
            .'Nuestro equipo en caja ya lo tiene en pantalla y comenzará a prepararlo. ¡Gracias por elegir Birriería El Muñeco!',
        );
    }

    /**
     * @param  list<array<string, mixed>>  $cart
     */
    private function sendWelcome(string $from, string $contactName, array $cart): void
    {
        $saludo = $contactName !== '' ? "¡Hola, {$contactName}!" : '¡Hola!';
        $buttons = [
            ['id' => 'btn_ver_menu', 'title' => 'Ver Menú'],
            ['id' => 'btn_horarios', 'title' => 'Horarios'],
        ];
        if ($cart !== []) {
            $buttons[] = ['id' => 'btn_mi_pedido', 'title' => 'Mi Pedido'];
        }

        $this->client->sendButtons(
            $from,
            "{$saludo} Bienvenido a *Birriería El Muñeco* 🌮\n¿En qué te podemos ayudar hoy?",
            $buttons,
            'Birriería El Muñeco',
            'Responde usando los botones',
        );
    }

    private function sendCategoriesList(string $from): void
    {
        $menus = $this->activeMenusWithProducts();
        /** @var array<int, array{id: int, nombre: string, count: int}> $categories */
        $categories = [];

        foreach ($menus as $menu) {
            foreach ($menu->productos as $producto) {
                $cat = $producto->categorias->first();
                $catId = $cat !== null ? $cat->id : 0;
                $catName = $cat !== null ? $cat->nombre : 'General';
                if ($catId === 0) {
                    continue;
                }
                if (! isset($categories[$catId])) {
                    $categories[$catId] = ['id' => $catId, 'nombre' => $catName, 'count' => 0];
                }
                $categories[$catId]['count']++;
            }
        }

        if ($categories === []) {
            $this->client->sendText($from, 'Por el momento no hay productos disponibles en el menú.');

            return;
        }

        $rows = [];
        foreach (array_slice(array_values($categories), 0, 10) as $cat) {
            $rows[] = [
                'id' => "cat_{$cat['id']}",
                'title' => $cat['nombre'],
                'description' => "{$cat['count']} producto(s) disponibles",
            ];
        }

        $this->client->sendList(
            $from,
            'Selecciona una *categoría* para ver los platillos disponibles:',
            'Ver categorías',
            [['title' => 'Categorías', 'rows' => $rows]],
            'Menú del día',
        );
    }

    private function sendProductsList(string $from, int $categoriaId): void
    {
        $menus = $this->activeMenusWithProducts();
        $rows = [];
        $seen = [];

        foreach ($menus as $menu) {
            foreach ($menu->productos as $producto) {
                if (isset($seen[$producto->id])) {
                    continue;
                }
                if (! $producto->categorias->contains('id', $categoriaId)) {
                    continue;
                }
                $seen[$producto->id] = true;
                /** @var MenuProducto $pivot */
                $pivot = $producto->pivot;
                $precio = $pivot->precio_menu_mxn !== null
                    ? (string) $pivot->precio_menu_mxn
                    : (string) $producto->precio_base_mxn;

                $desc = "\${$precio} MXN";
                if (is_string($producto->descripcion) && $producto->descripcion !== '') {
                    $desc .= ' · '.$producto->descripcion;
                }

                $rows[] = [
                    'id' => "prod_{$menu->id}_{$producto->id}",
                    'title' => $producto->nombre,
                    'description' => $desc,
                ];
            }
        }

        if ($rows === []) {
            $this->sendCategoriesList($from);

            return;
        }

        $this->client->sendList(
            $from,
            'Elige un *producto* para agregarlo a tu pedido:',
            'Elegir producto',
            [['title' => 'Productos', 'rows' => array_slice($rows, 0, 10)]],
        );
    }

    private function sendComboGroupOptions(string $from, string $comboNombre, int $grupoId): void
    {
        $grupo = ComboGrupo::query()->with('opciones')->find($grupoId);
        if ($grupo === null) {
            return;
        }

        $rows = [];
        foreach ($grupo->opciones as $op) {
            /** @var ComboGrupoOpcion $pivot */
            $pivot = $op->pivot;
            if (! $pivot->activo) {
                continue;
            }
            $extra = bccomp((string) $pivot->precio_extra_mxn, '0.00', 2) > 0
                ? "+\${$pivot->precio_extra_mxn} MXN"
                : 'Incluido';

            $rows[] = [
                'id' => "opt_{$grupo->id}_{$op->id}",
                'title' => $op->nombre,
                'description' => $extra,
            ];
        }

        $this->client->sendList(
            $from,
            "Personaliza tu *{$comboNombre}*\nElige *{$grupo->nombre}*:",
            'Elegir opción',
            [['title' => $grupo->nombre, 'rows' => array_slice($rows, 0, 10)]],
        );
    }

    /**
     * @param  list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}>  $cart
     */
    private function sendCartActions(string $from, array $cart): void
    {
        $summary = $this->formatCartSummary($cart);

        $this->client->sendButtons(
            $from,
            "🛒 *Tu pedido actual:*\n\n{$summary}\n\n¿Deseas agregar algo más o finalizar?",
            [
                ['id' => 'btn_agregar_mas', 'title' => 'Agregar más'],
                ['id' => 'btn_finalizar', 'title' => 'Finalizar pedido'],
                ['id' => 'btn_vaciar', 'title' => 'Vaciar carrito'],
            ],
        );
    }

    private function sendDeliveryChoice(string $from): void
    {
        $this->client->sendButtons(
            $from,
            '¿Cómo deseas recibir tu pedido?',
            [
                ['id' => 'btn_recoger', 'title' => 'Recoger en local'],
                ['id' => 'btn_domicilio', 'title' => 'A domicilio'],
                ['id' => 'btn_volver_menu', 'title' => 'Seguir pidiendo'],
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function sendOrderConfirmationPrompt(string $from, array $session): void
    {
        /** @var list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}> $cart */
        $cart = $session['cart'];
        $summary = $this->formatCartSummary($cart);
        $entrega = $session['entrega'] === 'DOMICILIO' ? 'A domicilio' : 'Recoger en local';
        $dirLine = is_string($session['direccion']) && $session['direccion'] !== ''
            ? "\n📍 Dirección: {$session['direccion']}"
            : '';

        $this->client->sendButtons(
            $from,
            "📋 *Resumen de tu pedido:*\n\n{$summary}\n\n🚚 Entrega: *{$entrega}*{$dirLine}\n\n¿Confirmamos tu orden?",
            [
                ['id' => 'btn_confirmar_orden', 'title' => 'Confirmar pedido'],
                ['id' => 'btn_cancelar_orden', 'title' => 'Cancelar'],
            ],
        );
    }

    /**
     * @param  list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}>  $cart
     */
    private function formatCartSummary(array $cart): string
    {
        $lines = [];
        /** @var numeric-string $total */
        $total = '0.00';

        foreach ($cart as $item) {
            /** @var numeric-string $unitPrice */
            $unitPrice = bcadd($item['precio_mxn'], '0', 2);
            $opLabels = [];
            foreach ($item['opciones_combo'] as $op) {
                $opLabels[] = $op['nombre'];
                $unitPrice = bcadd($unitPrice, bcadd($op['precio_extra_mxn'], '0', 2), 2);
            }
            $lineTotal = bcmul($unitPrice, (string) $item['cantidad'], 2);
            $total = bcadd($total, $lineTotal, 2);

            $suffix = $opLabels !== [] ? ' ('.implode(', ', $opLabels).')' : '';
            $lines[] = "• {$item['cantidad']}x {$item['nombre']}{$suffix} — \${$lineTotal}";
        }

        $lines[] = "\n*Total estimado: \${$total} MXN*";

        return implode("\n", $lines);
    }

    /**
     * @param  list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}>  $cart
     * @param  array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}  $newItem
     * @return list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}>
     */
    private function addItemToCart(array $cart, array $newItem): array
    {
        if ($newItem['opciones_combo'] === []) {
            foreach ($cart as $idx => $existing) {
                if ($existing['producto_id'] === $newItem['producto_id'] && $existing['opciones_combo'] === []) {
                    $cart[$idx]['cantidad'] += $newItem['cantidad'];

                    return $cart;
                }
            }
        }

        $cart[] = $newItem;

        return $cart;
    }

    /**
     * @return Collection<int, Menu>
     */
    private function activeMenusWithProducts(): Collection
    {
        return Menu::query()
            ->where('activo', true)
            ->orderBy('orden_display')
            ->with([
                'productos' => static fn ($q) => $q
                    ->where('catalogo.productos.activo', true)
                    ->where('catalogo.productos.tipo', '!=', TipoProducto::Especial->value)
                    ->wherePivot('activo', true)
                    ->orderBy('catalogo.menu_productos.orden_display')
                    ->with(['categorias:id,nombre,orden_display']),
            ])
            ->get();
    }

    private function resolveProductPrice(Producto $producto, int $menuId): string
    {
        if ($menuId > 0) {
            $menuProd = MenuProducto::query()
                ->where('menu_id', $menuId)
                ->where('producto_id', $producto->id)
                ->first();
            if ($menuProd !== null && $menuProd->precio_menu_mxn !== null) {
                return (string) $menuProd->precio_menu_mxn;
            }
        }

        return (string) $producto->precio_base_mxn;
    }

    private function formatHorariosMessage(): string
    {
        $horarios = Horario::query()
            ->where('activo', true)
            ->with('dias')
            ->orderBy('hora_inicio')
            ->get();

        if ($horarios->isEmpty()) {
            return "🕐 *Horarios de Birriería El Muñeco*\nConsulta disponibilidad en sucursal.";
        }

        $lines = ["🕐 *Horarios de servicio — Birriería El Muñeco*\n"];
        foreach ($horarios as $h) {
            $dias = $h->dias
                ->map(static fn (HorarioDia $d): string => self::DIAS_SEMANA[$d->dia_semana] ?? (string) $d->dia_semana)
                ->values()
                ->all();
            $inicio = substr((string) $h->hora_inicio, 0, 5);
            $fin = substr((string) $h->hora_fin, 0, 5);
            $diasStr = $dias !== [] ? implode(', ', $dias) : 'Todos los días';
            $lines[] = "• *{$h->nombre}*: {$diasStr} ({$inicio} – {$fin})";
        }

        return implode("\n", $lines);
    }

    private function formatClosedShiftMessage(): string
    {
        return "🙏 Por el momento *estamos cerrados* y no podemos tomar pedidos en línea.\n\n"
            .$this->formatHorariosMessage()
            ."\n\n¡Te esperamos en nuestro próximo horario de servicio!";
    }

    private function resolveTerminal(): ?Terminal
    {
        $codigo = (string) config('whatsapp.terminal_codigo', 'CAJA-01');

        return Terminal::query()->where('codigo', $codigo)->where('activa', true)->first();
    }

    private function hasOpenShift(): bool
    {
        $terminal = $this->resolveTerminal();

        return $terminal !== null && $this->hasOpenShiftForTerminal($terminal->id);
    }

    private function hasOpenShiftForTerminal(int $terminalId): bool
    {
        return TurnoCaja::query()
            ->where('terminal_id', $terminalId)
            ->where('estado', EstadoTurnoCaja::Abierto)
            ->exists();
    }

    private function resolveBotUser(): Usuario
    {
        /** @var ?Usuario $user */
        $user = Usuario::withTrashed()->where('email', self::BOT_USER_EMAIL)->first();

        if ($user === null) {
            $user = Usuario::withoutAuditing(static function (): Usuario {
                return Usuario::query()->create([
                    'nombre' => 'Bot WhatsApp',
                    'email' => self::BOT_USER_EMAIL,
                    'password_hash' => Str::random(40),
                    'activo' => true,
                ]);
            });
        } elseif ($user->trashed()) {
            $user->restore();
        }

        if (! $user->can('pos.ordenes.crear')) {
            $role = Role::findByName('cajero', 'sanctum');
            $user->assignRole($role);
        }

        return $user;
    }

    private function phoneHash(string $from): string
    {
        return hash_hmac('sha256', $this->client->normalizeOutboundPhone($from), (string) config('app.key'));
    }

    /**
     * @return array{
     *     state: string,
     *     cart: list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}>,
     *     selected_categoria_id: ?int,
     *     pending_combo: ?array<string, mixed>,
     *     entrega: ?string,
     *     nombre_cliente: ?string,
     *     direccion: ?string,
     *     draft_uuid: string
     * }
     */
    private function loadSession(string $phoneHash): array
    {
        $raw = Cache::get("wa:session:{$phoneHash}");
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['state'], $decoded['cart']) && is_string($decoded['state']) && is_array($decoded['cart'])) {
                /** @var array{
                 *     state: string,
                 *     cart: list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>}>,
                 *     selected_categoria_id: ?int,
                 *     pending_combo: ?array<string, mixed>,
                 *     entrega: ?string,
                 *     nombre_cliente: ?string,
                 *     direccion: ?string,
                 *     draft_uuid: string
                 * } $decoded
                 */
                return $decoded;
            }
        }

        return [
            'state' => 'inicio',
            'cart' => [],
            'selected_categoria_id' => null,
            'pending_combo' => null,
            'entrega' => null,
            'nombre_cliente' => null,
            'direccion' => null,
            'draft_uuid' => (string) Str::uuid(),
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function saveSession(string $phoneHash, array $session): void
    {
        $ttl = (int) config('whatsapp.session_ttl_seconds', 7200);
        Cache::put("wa:session:{$phoneHash}", (string) json_encode($session, JSON_THROW_ON_ERROR), $ttl);
    }

    private function clearSession(string $phoneHash): void
    {
        Cache::forget("wa:session:{$phoneHash}");
    }
}
