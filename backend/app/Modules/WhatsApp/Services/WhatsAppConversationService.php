<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\ComboGrupo;
use App\Modules\Catalogo\Models\ComboGrupoOpcion;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\HorarioDia;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\MenuProducto;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Models\ProductoSinonimo;
use App\Modules\Catalogo\Services\ResolverMenuVigenteService;
use App\Modules\Catalogo\Services\ServicioEstadoService;
use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Pos\Actions\CrearOrdenAction;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushOrdenNuevaJob;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\OrdenContactoWhatsapp;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Models\WhatsappConversacion;
use App\Modules\WhatsApp\Models\WhatsappMensaje;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use App\Modules\WhatsApp\Services\Nlu\OpenAiCompatibleNluResolver;
use App\Modules\WhatsApp\Services\Nlu\WhatsAppIntentClassifier;
use App\Support\Exceptions\DomainProblemException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Ramsey\Uuid\Uuid;
use Spatie\Permission\Models\Role;

final readonly class WhatsAppConversationService
{
    private const BOT_USER_EMAIL = 'bot-whatsapp@sistema.local';

    private const MAX_TEXT_CHUNK_CHARS = 3800;

    private const LIST_PAGE_SIZE = 9;

    /** @var list<string> */
    private const HANDOFF_HUMAN_KEYWORDS = [
        'humano',
        'persona',
        'asesor',
        'encargado',
        'hablar con alguien',
    ];

    /** @var list<string> */
    private const HANDOFF_COMPLAINT_KEYWORDS = [
        'queja',
        'reclamo',
        'reembolso',
        'factura',
        'cobraron doble',
        'mal servicio',
        'equivocado',
    ];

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
        private QuickOrderParser $quickOrderParser,
        private DeliveryQuoteService $deliveryQuote,
        private ConfiguracionService $configuracion,
        private OptimizarComprobanteImagenService $optimizadorComprobantes,
        private WhatsAppSessionRepository $sessions,
        private WhatsAppHandoffService $handoff,
        private AuditContextResolver $contextResolver,
        private WhatsAppUpsellService $upsell,
        private WhatsAppIntentClassifier $intents,
        private OpenAiCompatibleNluResolver $nluIa,
        private ServicioEstadoService $servicioEstado,
        private CuponService $cuponService,
        private ResolverMenuVigenteService $menuVigente,
    ) {}

    /**
     * @param  ?array{latitude: float, longitude: float, name?: string, address?: string}  $location
     * @param  ?array{id: string, mime_type?: string, filename?: string}  $media
     */
    public function handleIncomingMessage(
        string $from,
        string $wamid,
        string $text,
        ?string $interactiveId,
        string $contactName,
        ?array $location = null,
        ?array $media = null,
    ): void {
        $phoneHash = $this->sessions->phoneHash($from);

        if (RateLimiter::tooManyAttempts("wa:rate:{$phoneHash}", 20)) {
            Log::notice('WhatsApp rate limit exceeded for sender.', ['phone_hash' => substr($phoneHash, 0, 12)]);

            return;
        }
        RateLimiter::hit("wa:rate:{$phoneHash}", 60);

        $this->sessions->withLock($from, function () use ($from, $wamid, $phoneHash, $text, $interactiveId, $contactName, $location, $media): void {
            $this->processLocked($from, $wamid, $phoneHash, trim($text), $interactiveId, trim($contactName), $location, $media);
        });
    }

    /**
     * @param  ?array{latitude: float, longitude: float, name?: string, address?: string}  $location
     * @param  ?array{id: string, mime_type?: string, filename?: string}  $media
     */
    private function processLocked(
        string $from,
        string $wamid,
        string $phoneHash,
        string $text,
        ?string $interactiveId,
        string $contactName,
        ?array $location,
        ?array $media,
    ): void {
        $session = $this->sessions->load($from);
        $lowerText = mb_strtolower($text);
        $normalizedText = $this->normalizeForKeywords($text);

        // Prioridad #0: Si existe una conversación de handoff activa, silenciar el bot (salvo "volver al bot" / "menu bot")
        $activeHandoff = $this->handoff->findActiveByWaId($from);
        if ($activeHandoff !== null) {
            if (in_array($normalizedText, ['volver al bot', 'menu bot'], true)) {
                $this->handoff->resolveConversation($activeHandoff, null, false, 'cliente_volvio_al_bot');
                $session['failed_attempts'] = 0;
                $session['state'] = 'inicio';
                $this->sessions->save($from, $session);
                $this->sendQuickMenuOrWelcome($from, $contactName, $session['cart']);

                return;
            }

            [$msgTipo, $msgBody] = $this->formatIncomingForHandoff($text, $interactiveId, $location, $media);
            $this->handoff->recordIncomingMessage($activeHandoff, $msgBody, $wamid !== '' ? $wamid : null, $msgTipo);

            return;
        }

        // Prioridad #1: si envía foto/PDF en estado esperando_comprobante, procesarlo ANTES de palabras clave ("hola, aquí va mi pago")
        if ($media !== null && $session['state'] === 'esperando_comprobante') {
            $this->handleComprobanteMedia($from, $session, $media);

            return;
        }

        // Disparador prioritario de Handoff: quejas, reclamos o problemas de cobro (prioridad 2 - urgente)
        if ($interactiveId === null && $normalizedText !== '' && $this->matchesKeywordList($normalizedText, self::HANDOFF_COMPLAINT_KEYWORDS)) {
            $this->triggerHandoff(
                $from,
                $wamid,
                $text,
                $interactiveId,
                $contactName,
                $session,
                WhatsappConversacion::MOTIVO_QUEJA_RECLAMO,
            );

            return;
        }

        // Disparador de Handoff: solicitud explícita de hablar con humano (prioridad 1)
        if (
            $interactiveId === 'btn_hablar_humano'
            || ($interactiveId === null && $normalizedText !== '' && $this->matchesKeywordList($normalizedText, self::HANDOFF_HUMAN_KEYWORDS))
        ) {
            $this->triggerHandoff(
                $from,
                $wamid,
                $text !== '' ? $text : 'Solicitud de atención humana',
                $interactiveId,
                $contactName,
                $session,
                WhatsappConversacion::MOTIVO_SOLICITUD_CLIENTE,
            );

            return;
        }

        // Comandos globales en cualquier estado
        if (in_array($lowerText, ['cancelar', 'reiniciar', 'salir'], true) || $interactiveId === 'btn_cancelar_orden') {
            $canceladaFolio = $this->cancelPendingUnpaidOrderIfAny($session);
            $this->sessions->clear($from);
            if ($canceladaFolio !== null) {
                $this->client->sendText(
                    $from,
                    "❌ Tu pedido *{$canceladaFolio}* fue cancelado. Cuando gustes hacer un nuevo pedido escribe *Hola*.",
                );

                return;
            }
            $this->sendQuickMenuOrWelcome($from, $contactName, []);

            return;
        }

        if ($lowerText === 'vaciar' || in_array($interactiveId, ['btn_vaciar', 'btn_vaciar_carrito'], true)) {
            $this->cancelPendingUnpaidOrderIfAny($session);
            $session['cart'] = [];
            $session['pending_combo'] = null;
            $session['delivery_quote'] = null;
            $session['direccion'] = null;
            $session['referencias_domicilio'] = null;
            $session['pending_orden_id'] = null;
            $session['referencia_pago'] = null;
            $session['failed_attempts'] = 0;
            $session['draft_uuid'] = (string) Str::uuid();
            $session['state'] = 'inicio';
            $this->sessions->save($from, $session);
            $this->sendQuickMenuOrWelcome($from, $contactName, []);

            return;
        }

        if ($interactiveId === 'btn_horarios' || in_array($lowerText, ['horario', 'horarios'], true)) {
            $session['failed_attempts'] = 0;
            $this->sessions->save($from, $session);
            $this->client->sendText($from, $this->formatHorariosMessage());

            return;
        }

        if ($lowerText === 'club') {
            $this->handleClubCommand($from, $contactName);

            return;
        }

        if ($lowerText === 'referido') {
            $this->handleReferidoCommand($from, $contactName);

            return;
        }

        if (in_array($lowerText, ['mis cupones', 'cupones'], true)) {
            $this->handleMisCuponesCommand($from);

            return;
        }

        if (in_array($lowerText, ['hola', 'menu', 'menú', 'inicio', 'buenos dias', 'buenas tardes', 'buenas noches'], true)) {
            $session['state'] = 'inicio';
            $session['pending_combo'] = null;
            $session['failed_attempts'] = 0;
            $this->sessions->save($from, $session);
            $this->sendQuickMenuOrWelcome($from, $contactName, $session['cart']);

            return;
        }

        // Botones compartidos entre estados
        if ($interactiveId === 'btn_ver_menu' || $interactiveId === 'btn_agregar_mas' || $interactiveId === 'btn_volver_menu') {
            if (! $this->isWithinOrderWindow()) {
                $this->client->sendText($from, $this->formatUnavailableForOrdersMessage());

                return;
            }
            $session['state'] = 'categoria';
            $session['pending_combo'] = null;
            $this->sessions->save($from, $session);
            $this->sendCategoriesList($from);

            return;
        }

        if ($interactiveId === 'btn_mi_pedido') {
            if ($session['cart'] === []) {
                $this->sendQuickMenuOrWelcome($from, $contactName, []);

                return;
            }
            $this->sendCartActions($from, $session['cart']);

            return;
        }

        if ($interactiveId === 'btn_finalizar') {
            if ($session['cart'] === []) {
                $this->sendQuickMenuOrWelcome($from, $contactName, []);

                return;
            }
            $session['state'] = 'entrega_y_datos';
            $session['entrega'] = null;
            $session['direccion'] = null;
            $session['referencias_domicilio'] = null;
            $session['delivery_quote'] = null;
            if ($this->offerUpsell($from, $session)) {
                return;
            }
            $this->sessions->save($from, $session);
            $this->sendDeliveryChoice($from);

            return;
        }

        // Atajo directo a modalidad de entrega (acepta IDs nuevos y legados)
        if (
            in_array($interactiveId, ['btn_delivery', 'btn_domicilio', 'btn_pickup', 'btn_recoger', 'btn_comer_aqui'], true)
            && $session['cart'] !== []
        ) {
            $this->upsell->responder($session['draft_uuid'], false);
            $session['state'] = 'entrega_y_datos';
            $this->handleEntregaYDatosState($from, $phoneHash, $session, $text, $interactiveId, $contactName, $location);

            return;
        }

        if ($interactiveId === 'btn_otra_ubicacion' && $session['cart'] !== []) {
            if (! $this->areDeliveriesEnabled()) {
                $this->sendDeliveriesDisabledMessage($from);

                return;
            }
            $session['state'] = 'entrega_y_datos';
            $session['entrega'] = 'DOMICILIO';
            $session['referencias_domicilio'] = null;
            $session['delivery_quote'] = null;
            $this->sessions->save($from, $session);
            $this->requestDeliveryLocation($from);

            return;
        }

        // Si envía ubicación GPS teniendo carrito activo, cotizar envío directo (si envíos están activos)
        if ($location !== null && $session['cart'] !== [] && in_array($session['state'], ['entrega_y_datos', 'referencias_domicilio', 'confirmacion', 'producto', 'inicio', 'upsell', 'extras'], true)) {
            if (! $this->areDeliveriesEnabled()) {
                $this->sendDeliveriesDisabledMessage($from);

                return;
            }
            $session['state'] = 'entrega_y_datos';
            $session['entrega'] = 'DOMICILIO';
            $this->handleEntregaYDatosState($from, $phoneHash, $session, $text, $interactiveId, $contactName, $location);

            return;
        }

        if ($interactiveId === null && $text !== '' && $this->handleIntent($from, $session, $text)) {
            return;
        }

        match ($session['state']) {
            'categoria' => $this->handleCategoriaState($from, $wamid, $phoneHash, $session, $text, $interactiveId, $contactName),
            'producto' => $this->handleProductoState($from, $wamid, $phoneHash, $session, $text, $interactiveId, $contactName),
            'combo_opciones' => $this->handleComboOpcionesState($from, $phoneHash, $session, $interactiveId),
            'upsell' => $this->handleUpsellState($from, $session, $text, $interactiveId),
            'extras' => $this->handleExtrasState($from, $wamid, $phoneHash, $session, $text, $interactiveId, $contactName),
            'entrega_y_datos' => $this->handleEntregaYDatosState($from, $phoneHash, $session, $text, $interactiveId, $contactName, $location),
            'referencias_domicilio' => $this->handleReferenciasDomicilioState($from, $session, $text),
            'confirmacion' => $this->handleConfirmacionState($from, $phoneHash, $session, $interactiveId, $contactName),
            'esperando_comprobante' => $this->remindWaitingForComprobante($from, $session),
            default => $this->handleInicioOrQuickOrder($from, $wamid, $phoneHash, $session, $text, $contactName),
        };
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleInicioOrQuickOrder(
        string $from,
        string $wamid,
        string $phoneHash,
        array $session,
        string $text,
        string $contactName,
    ): void {
        if ($text !== '' && $this->tryParseQuickOrder($from, $phoneHash, $session, $text, $wamid, $contactName)) {
            return;
        }

        if ($text !== '') {
            $this->handleUnrecognizedText(
                $from,
                $wamid,
                $text,
                $contactName,
                $session,
                fn () => $this->sendQuickMenuOrWelcome($from, $contactName, $session['cart']),
            );

            return;
        }

        $this->sendQuickMenuOrWelcome($from, $contactName, $session['cart']);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function tryParseQuickOrder(string $from, string $phoneHash, array $session, string $text, string $wamid, string $contactName): bool
    {
        if (! $this->isWithinOrderWindow()) {
            $this->client->sendText($from, $this->formatUnavailableForOrdersMessage());

            return true;
        }

        $numberedCatalog = $this->buildNumberedCatalog();
        if ($numberedCatalog === []) {
            return false;
        }

        $parsed = $this->quickOrderParser->parse(
            $text,
            $numberedCatalog,
            ProductoSinonimo::query()->pluck('producto_id', 'sinonimo')->map(static fn ($id): int => (int) $id)->all(),
        );

        if ($parsed['matched'] === [] || $parsed['unmatched'] !== []) {
            $ia = $this->nluIa->resolver(
                $parsed['matched'] === [] ? $text : implode(', ', $parsed['unmatched']),
                $numberedCatalog,
            );
            if ($ia !== null && $ia['intent'] === 'pedido' && $ia['items'] !== []) {
                array_push($parsed['matched'], ...$this->itemsFromIa($ia['items'], $numberedCatalog));
                $parsed['unmatched'] = [];
            } elseif ($ia !== null && $parsed['matched'] === []) {
                return $this->handleIaIntent($from, $session, $ia['intent'], $text, $wamid, $contactName);
            }
        }

        if ($parsed['matched'] === []) {
            return false;
        }

        $pendingComboToConfigure = null;
        foreach ($parsed['matched'] as $item) {
            if ($item['es_combo']) {
                $producto = Producto::query()
                    ->whereKey($item['producto_id'])
                    ->where('activo', true)
                    ->where('agotado_hoy', false)
                    ->with(['gruposCombo' => static fn ($q) => $q->orderBy('orden_display')->with('opciones')])
                    ->first();

                if ($producto !== null && $producto->gruposCombo->isNotEmpty() && $pendingComboToConfigure === null) {
                    $grupos = [];
                    foreach ($producto->gruposCombo as $g) {
                        $grupos[] = [
                            'grupo_id' => $g->id,
                            'nombre' => $g->nombre,
                            'cantidad_requerida' => $g->cantidad_requerida,
                        ];
                    }
                    $pendingComboToConfigure = [
                        'producto_id' => $producto->id,
                        'menu_id' => $item['menu_id'] > 0 ? $item['menu_id'] : null,
                        'nombre' => $producto->nombre,
                        'precio_mxn' => $item['precio_mxn'],
                        'grupos' => $grupos,
                        'grupo_index' => 0,
                        'opciones_elegidas' => [],
                    ];

                    continue;
                }
            }

            $session['cart'] = $this->addItemToCart($session['cart'], [
                'producto_id' => $item['producto_id'],
                'menu_id' => $item['menu_id'] > 0 ? $item['menu_id'] : null,
                'nombre' => $item['nombre'],
                'precio_mxn' => $item['precio_mxn'],
                'cantidad' => $item['cantidad'],
                'opciones_combo' => [],
                'modificadores' => $item['modificadores'],
                'notas' => $item['notas'],
            ]);
        }

        if ($pendingComboToConfigure !== null) {
            $session['pending_combo'] = $pendingComboToConfigure;
            $session['state'] = 'combo_opciones';
            $this->sessions->save($from, $session);
            $this->sendComboGroupOptionsOrAbort(
                $from,
                $session,
                $pendingComboToConfigure['nombre'],
                $pendingComboToConfigure['grupos'][0]['grupo_id'],
            );

            return true;
        }

        $session['failed_attempts'] = 0;
        $session['state'] = 'producto';
        $this->sessions->save($from, $session);

        $unmatchedNote = $parsed['unmatched'] !== []
            ? "\n⚠️ No reconocí: ".implode(', ', $parsed['unmatched']).".\n"
            : '';
        foreach ($parsed['avisos'] ?? [] as $aviso) {
            $unmatchedNote .= "\n⚠️ {$aviso}.\n";
        }

        $this->sendCartActions($from, $session['cart'], $unmatchedNote);

        return true;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleCategoriaState(
        string $from,
        string $wamid,
        string $phoneHash,
        array $session,
        string $text,
        ?string $interactiveId,
        string $contactName,
    ): void {
        if ($interactiveId !== null && preg_match('/^cat_(\d+)_p_(\d+)$/', $interactiveId, $m) === 1) {
            $catId = (int) $m[1];
            $page = max(1, (int) $m[2]);
            if ($catId > 0) {
                $session['selected_categoria_id'] = $catId;
                $session['state'] = 'producto';
                $session['failed_attempts'] = 0;
                $this->sessions->save($from, $session);
                $this->sendProductsList($from, $catId, $page);

                return;
            }
        }

        if ($interactiveId !== null && str_starts_with($interactiveId, 'cat_')) {
            $catId = (int) substr($interactiveId, 4);
            if ($catId > 0) {
                $session['selected_categoria_id'] = $catId;
                $session['state'] = 'producto';
                $session['failed_attempts'] = 0;
                $this->sessions->save($from, $session);
                $this->sendProductsList($from, $catId, 1);

                return;
            }
        }

        if ($interactiveId === null && $text !== '' && $this->tryParseQuickOrder($from, $phoneHash, $session, $text, $wamid, $contactName)) {
            return;
        }

        if ($interactiveId === null && $text !== '') {
            $this->handleUnrecognizedText(
                $from,
                $wamid,
                $text,
                $contactName,
                $session,
                fn () => $this->sendCategoriesList($from),
            );

            return;
        }

        $this->sendCategoriesList($from);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleProductoState(
        string $from,
        string $wamid,
        string $phoneHash,
        array $session,
        string $text,
        ?string $interactiveId,
        string $contactName,
    ): void {
        if ($interactiveId !== null && str_starts_with($interactiveId, 'cat_')) {
            $this->handleCategoriaState($from, $wamid, $phoneHash, $session, $text, $interactiveId, $contactName);

            return;
        }

        if ($interactiveId !== null && preg_match('/^prod_(\d+)_(\d+)$/', $interactiveId, $m) === 1) {
            $menuId = (int) $m[1];
            $productoId = (int) $m[2];

            $producto = Producto::query()
                ->whereKey($productoId)
                ->where('activo', true)
                ->where('agotado_hoy', false)
                ->where('tipo', '!=', TipoProducto::Especial->value)
                ->with(['gruposCombo' => static fn ($q) => $q->orderBy('orden_display')->with('opciones')])
                ->first();

            if ($producto === null) {
                $this->client->sendText($from, 'Ese producto ya no está disponible hoy. Elige otro del menú.');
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
                $this->sessions->save($from, $session);
                $this->sendComboGroupOptionsOrAbort($from, $session, $producto->nombre, $grupos[0]['grupo_id']);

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
            $extras = $producto->modificadores()->where('activo', true)->orderBy('nombre')->limit(2)->get();
            if ($extras->isNotEmpty()) {
                $session['state'] = 'extras';
                $session['extra_producto_id'] = $producto->id;
                $this->sessions->save($from, $session);
                $this->client->sendButtons($from, "¿Le agregamos algo a tu *{$producto->nombre}*?", [
                    ...$extras->map(static function (Modificador $m): array {
                        $precio = str_replace('.00', '', (string) $m->precio_extra_mxn);
                        $titulo = str_replace(' de ', ' ', $m->nombre)." (+\${$precio})";

                        return ['id' => "btn_mod_{$m->id}", 'title' => mb_substr($titulo, 0, 20)];
                    })->values()->all(),
                    ['id' => 'btn_sin_extras', 'title' => 'Sin extras'],
                ]);

                return;
            }

            $session['state'] = 'producto';
            $this->sessions->save($from, $session);
            $this->sendCartActions($from, $session['cart']);

            return;
        }

        if ($interactiveId === null && $text !== '' && $this->tryParseQuickOrder($from, $phoneHash, $session, $text, $wamid, $contactName)) {
            return;
        }

        if ($interactiveId === null && $text !== '') {
            $catId = is_int($session['selected_categoria_id']) ? $session['selected_categoria_id'] : 0;
            $this->handleUnrecognizedText(
                $from,
                $wamid,
                $text,
                $contactName,
                $session,
                fn () => $catId > 0 ? $this->sendProductsList($from, $catId, 1) : $this->sendCategoriesList($from),
            );

            return;
        }

        $catId = is_int($session['selected_categoria_id']) ? $session['selected_categoria_id'] : 0;
        if ($catId > 0) {
            $this->sendProductsList($from, $catId, 1);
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
            $this->sessions->save($from, $session);
            $this->sendCategoriesList($from);

            return;
        }

        $grupoActual = $pending['grupos'][$pending['grupo_index']] ?? null;
        if ($grupoActual === null) {
            $session['pending_combo'] = null;
            $session['state'] = 'categoria';
            $this->sessions->save($from, $session);
            $this->sendCategoriesList($from);

            return;
        }

        if ($interactiveId !== null && preg_match('/^optpage_(\d+)_(\d+)$/', $interactiveId, $m) === 1) {
            $grupoId = (int) $m[1];
            $page = max(1, (int) $m[2]);
            if ($grupoId === $grupoActual['grupo_id']) {
                $this->sendComboGroupOptionsOrAbort($from, $session, $pending['nombre'], $grupoActual['grupo_id'], $page);

                return;
            }
        }

        if ($interactiveId !== null && preg_match('/^opt_(\d+)_(\d+)$/', $interactiveId, $m) === 1) {
            $grupoId = (int) $m[1];
            $opcionProdId = (int) $m[2];

            if ($grupoId === $grupoActual['grupo_id']) {
                $grupoModel = ComboGrupo::query()->with('opciones')->find($grupoId);
                $opcionModel = $grupoModel?->opciones->firstWhere('id', $opcionProdId);

                if ($opcionModel !== null && $opcionModel->activo && ! $opcionModel->agotado_hoy) {
                    /** @var ComboGrupoOpcion $opPivot */
                    $opPivot = $opcionModel->pivot;
                    if ($opPivot->activo) {
                        $pending['opciones_elegidas'][] = [
                            'grupo_id' => $grupoId,
                            'producto_id' => $opcionModel->id,
                            'nombre' => $opcionModel->nombre,
                            'precio_extra_mxn' => $grupoModel->extraDe($opcionModel),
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
                            $this->sessions->save($from, $session);
                            $this->sendCartActions($from, $session['cart']);

                            return;
                        }

                        $session['pending_combo'] = $pending;
                        $this->sessions->save($from, $session);
                        $nextGroup = $pending['grupos'][$pending['grupo_index']];
                        $this->sendComboGroupOptionsOrAbort($from, $session, $pending['nombre'], $nextGroup['grupo_id']);

                        return;
                    }
                }
            }
        }

        $this->sendComboGroupOptionsOrAbort($from, $session, $pending['nombre'], $grupoActual['grupo_id']);
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  ?array{latitude: float, longitude: float, name?: string, address?: string}  $location
     */
    private function handleEntregaYDatosState(
        string $from,
        string $phoneHash,
        array $session,
        string $text,
        ?string $interactiveId,
        string $contactName,
        ?array $location,
    ): void {
        if (in_array($interactiveId, ['btn_pickup', 'btn_recoger'], true)) {
            $session['entrega'] = 'RECOGER';
            $session['nombre_cliente'] = $contactName !== '' ? $contactName : 'Cliente WhatsApp';
            $session['direccion'] = null;
            $session['referencias_domicilio'] = null;
            $session['delivery_quote'] = null;
            $session['state'] = 'confirmacion';
            $this->sessions->save($from, $session);
            $this->sendOrderConfirmationPrompt($from, $session);

            return;
        }

        if ($interactiveId === 'btn_comer_aqui') {
            $session['entrega'] = 'COMER_AQUI';
            $session['nombre_cliente'] = $contactName !== '' ? $contactName : 'Cliente WhatsApp';
            $session['direccion'] = null;
            $session['referencias_domicilio'] = null;
            $session['delivery_quote'] = null;
            $session['state'] = 'confirmacion';
            $this->sessions->save($from, $session);
            $this->sendOrderConfirmationPrompt($from, $session);

            return;
        }

        if (in_array($interactiveId, ['btn_delivery', 'btn_domicilio'], true)) {
            if (! $this->areDeliveriesEnabled()) {
                $this->sendDeliveriesDisabledMessage($from);

                return;
            }
            $session['entrega'] = 'DOMICILIO';
            $session['nombre_cliente'] = $contactName !== '' ? $contactName : 'Cliente WhatsApp';
            $session['referencias_domicilio'] = null;
            $session['delivery_quote'] = null;
            $this->sessions->save($from, $session);
            $this->requestDeliveryLocation($from);

            return;
        }

        if ($session['entrega'] === 'DOMICILIO' && ($location !== null || $text !== '')) {
            if (! $this->areDeliveriesEnabled()) {
                $this->sendDeliveriesDisabledMessage($from);

                return;
            }

            $quote = $location !== null
                ? $this->deliveryQuote->quoteFromCoordinates(
                    $location['latitude'],
                    $location['longitude'],
                    trim(($location['name'] ?? '').' '.($location['address'] ?? '')) ?: null,
                )
                : $this->deliveryQuote->quoteFromAddress($text);

            if (! $quote['ok']) {
                $ciudad = $this->configuracion->getDeliveryConfig()['ciudad_geocoding'];
                $this->client->sendLocationRequest(
                    $from,
                    "No pude ubicar esa dirección en {$ciudad}. Toca *Enviar ubicación* para compartir tu pin GPS (es más rápido y exacto) o escribe calle, número y colonia.",
                );

                return;
            }

            if (! $quote['within_range']) {
                $maxKm = $this->configuracion->getDeliveryConfig()['max_km'];
                $this->client->sendButtons(
                    $from,
                    sprintf(
                        "📍 Tu ubicación está a *%.1f km* y nuestro rango máximo de envío a domicilio es de *%.0f km*.\n\n¿Deseas recoger tu pedido en el local o probar con otra ubicación?",
                        $quote['distance_km'],
                        $maxKm,
                    ),
                    [
                        ['id' => 'btn_pickup', 'title' => 'Recoger en local'],
                        ['id' => 'btn_otra_ubicacion', 'title' => 'Otra ubicación'],
                        ['id' => 'btn_cancelar_orden', 'title' => 'Cancelar'],
                    ],
                );

                return;
            }

            $session['direccion'] = mb_substr($quote['address'], 0, 220);
            $session['delivery_quote'] = $quote;
            $session['referencias_domicilio'] = null;
            $session['state'] = 'referencias_domicilio';
            $this->sessions->save($from, $session);
            $this->client->sendText(
                $from,
                sprintf(
                    "📍 *Dirección confirmada:* %s (%.1f km · envío \$%s MXN)\n\n🏠 Antes de confirmar, escríbenos *referencias de tu domicilio* (ej. color de fachada, portón, entre calles o número interior):",
                    $session['direccion'],
                    (float) $quote['distance_km'],
                    (string) $quote['fee_mxn'],
                ),
            );

            return;
        }

        $this->sendDeliveryChoice($from);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleReferenciasDomicilioState(string $from, array $session, string $text): void
    {
        $referencias = trim($text);
        if (mb_strlen($referencias) < 5) {
            $this->client->sendText(
                $from,
                '🏠 Por favor escribe un poco más de detalle en tus *referencias de domicilio* (mínimo 5 caracteres, ej. *Casa amarilla portón negro, entre Morelos y Juárez*):',
            );

            return;
        }

        $session['referencias_domicilio'] = mb_substr($referencias, 0, 240);
        $session['state'] = 'confirmacion';
        $this->sessions->save($from, $session);
        $this->sendOrderConfirmationPrompt($from, $session);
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
        if ($terminal === null || ! $this->hasOpenShiftForTerminal($terminal->id) || ! $this->isWithinOrderWindow()) {
            $this->client->sendText($from, $this->formatUnavailableForOrdersMessage());

            return;
        }

        // Revalidación por race condition: si el admin apagó envíos mientras el cliente confirmaba
        if ($session['entrega'] === 'DOMICILIO' && ! $this->areDeliveriesEnabled()) {
            $session['entrega'] = null;
            $session['delivery_quote'] = null;
            $session['referencias_domicilio'] = null;
            $session['state'] = 'entrega_y_datos';
            $this->sessions->save($from, $session);
            $this->sendDeliveriesDisabledMessage($from);

            return;
        }

        $bank = $this->configuracion->getBankAccountConfig();
        if (! $bank['configurada']) {
            Log::warning('WhatsApp prepaid checkout blocked: bank account not configured.');
            $this->client->sendText(
                $from,
                'Por el momento no tenemos configurados los datos de depósito/transferencia para pedidos por WhatsApp. Por favor contáctanos directamente.',
            );

            return;
        }

        $canal = CanalVenta::query()->where('codigo', 'WHATSAPP')->where('activo', true)->first();
        if ($canal === null) {
            Log::error('WhatsApp CanalVenta WHATSAPP not found or inactive.');
            $this->client->sendText($from, 'En este momento no pudimos registrar tu pedido. Intenta más tarde.');

            return;
        }

        /** @var list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}> $cart */
        $cart = $session['cart'];
        if ($cart === []) {
            $this->sessions->clear($from);
            $this->sendQuickMenuOrWelcome($from, $contactName, []);

            return;
        }

        $referencia = is_string($session['referencia_pago'] ?? null) && $session['referencia_pago'] !== ''
            ? $session['referencia_pago']
            : 'MUNECO-'.random_int(1000, 9999);

        $clienteNombre = is_string($session['nombre_cliente']) && $session['nombre_cliente'] !== ''
            ? $session['nombre_cliente']
            : ($contactName !== '' ? $contactName : 'Cliente WhatsApp');

        $ttlMin = max(5, $this->configuracion->getInt('bot.ttl_pendiente_pago_min', 30));
        $orden = $this->createPendingPrepaidOrder(
            $from,
            $phoneHash,
            $session,
            $terminal->id,
            $canal->id,
            $clienteNombre,
            $referencia,
            $ttlMin,
        );

        if ($orden === null) {
            return;
        }

        $session['referencia_pago'] = $referencia;
        $session['nombre_cliente'] = $clienteNombre;
        $session['pending_orden_id'] = $orden->id;
        $session['state'] = 'esperando_comprobante';
        $this->sessions->save($from, $session);

        // NO se dispara PosAlertVersion::bump ni EnviarPushOrdenNuevaJob aquí para evitar falsas alarmas en caja
        $this->sendBankPaymentInstructions($from, $session, $bank, $orden->folio, (string) $orden->total_mxn, $ttlMin);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function createPendingPrepaidOrder(
        string $from,
        string $phoneHash,
        array $session,
        int $terminalId,
        int $canalId,
        string $clienteNombre,
        string $referenciaPago,
        int $ttlMin,
    ): ?Orden {
        $botUser = $this->resolveBotUser();
        Context::add('usuario_id', $botUser->id);

        /** @var list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}> $cart */
        $cart = $session['cart'];

        $itemsPayload = [];
        foreach ($cart as $item) {
            $entry = [
                'producto_id' => $item['producto_id'],
                'menu_id' => $item['menu_id'],
                'cantidad' => $item['cantidad'],
                'modificador_ids' => array_column($item['modificadores'] ?? [], 'id'),
                'notas' => $item['notas'] ?? null,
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

        /** @var ?array{distance_km: float, fee_mxn: string, address: string, maps_url: string, lat?: float, lng?: float} $quote */
        $quote = is_array($session['delivery_quote'] ?? null) ? $session['delivery_quote'] : null;

        if ($session['entrega'] === 'DOMICILIO' && $quote !== null && bccomp((string) $quote['fee_mxn'], '0.00', 2) > 0) {
            $deliveryProduct = $this->resolveDeliveryProduct();
            $itemsPayload[] = [
                'producto_id' => $deliveryProduct->id,
                'cantidad' => 1,
                'nombre_custom' => sprintf('Envío a domicilio (%.1f km)', (float) $quote['distance_km']),
                'precio_unitario_custom_mxn' => (string) $quote['fee_mxn'],
            ];
        }

        $draftUuid = is_string($session['draft_uuid']) && $session['draft_uuid'] !== ''
            ? $session['draft_uuid']
            : (string) Str::uuid();

        $clientUuid = Uuid::uuid5(Uuid::NAMESPACE_URL, "wa-order:{$phoneHash}:{$draftUuid}")->toString();
        $shortPhone = substr($this->client->normalizeOutboundPhone($from), -4);
        $referenciaCliente = mb_substr("WA {$clienteNombre} ({$shortPhone})", 0, 120);

        $tipoEntrega = match ($session['entrega']) {
            'DOMICILIO' => 'DOMICILIO',
            'COMER_AQUI' => 'COMER_AQUI',
            default => 'RECOGER',
        };
        $entregaLabel = match ($tipoEntrega) {
            'DOMICILIO' => 'Envío a domicilio',
            'COMER_AQUI' => 'Comer aquí',
            default => 'Recoger en local',
        };

        $direccionEntrega = is_string($session['direccion'] ?? null) && $session['direccion'] !== ''
            ? $session['direccion']
            : null;
        $referenciasDomicilio = is_string($session['referencias_domicilio'] ?? null) && $session['referencias_domicilio'] !== ''
            ? $session['referencias_domicilio']
            : null;
        $mapsUrl = $quote !== null && $quote['maps_url'] !== '' ? $quote['maps_url'] : null;
        $distanciaKm = $quote !== null ? number_format((float) $quote['distance_km'], 2, '.', '') : null;
        $latitud = ($quote !== null && (float) $quote['lat'] !== 0.0)
            ? number_format((float) $quote['lat'], 7, '.', '')
            : null;
        $longitud = ($quote !== null && (float) $quote['lng'] !== 0.0)
            ? number_format((float) $quote['lng'], 7, '.', '')
            : null;

        $notasParts = ["Canal: WhatsApp ({$entregaLabel})", "Ref pago: {$referenciaPago}"];
        if ($direccionEntrega !== null) {
            $notasParts[] = "Dir: {$direccionEntrega}";
        }
        if ($referenciasDomicilio !== null) {
            $notasParts[] = "Ref domicilio: {$referenciasDomicilio}";
        }
        if ($quote !== null && $mapsUrl !== null) {
            $notasParts[] = sprintf('Dist: %.1f km', (float) $quote['distance_km']);
            $notasParts[] = $mapsUrl;
        }
        $notas = mb_substr(implode(' | ', $notasParts), 0, 500);

        try {
            $result = $this->crearOrden->execute($botUser, $terminalId, [
                'client_uuid' => $clientUuid,
                'canal_venta_id' => $canalId,
                'referencia_cliente' => $referenciaCliente,
                'notas' => $notas,
                'estado_inicial_codigo' => 'PENDIENTE_PAGO',
                'estado_operativo' => Orden::OPERATIVO_PENDIENTE_VALIDACION,
                'expira_en' => now()->addMinutes($ttlMin),
                'items' => $itemsPayload,
            ]);
        } catch (DomainProblemException $e) {
            if ($e->errorCode === 'TURNO_NO_ABIERTO') {
                $this->client->sendText($from, $this->formatClosedShiftMessage());

                return null;
            }
            if ($e->errorCode === 'PRODUCTO_AGOTADO') {
                $this->client->sendText($from, "⚠️ {$e->detail} Escribe *menú* para actualizar tu pedido.");

                return null;
            }
            Log::warning('WhatsApp prepaid order creation error.', ['code' => $e->errorCode, 'detail' => $e->detail]);
            $this->client->sendText($from, 'Hubo un problema al registrar tu pedido. Escribe *menú* para intentar de nuevo.');

            return null;
        }

        $orden = $result['orden'];
        $this->upsell->atribuirOrden($draftUuid, $orden->id);

        OrdenContactoWhatsapp::query()->updateOrCreate(
            ['orden_id' => $orden->id],
            [
                'wa_id' => $this->client->normalizeOutboundPhone($from),
                'nombre_perfil' => mb_substr($clienteNombre, 0, 120),
                'tipo_entrega' => $tipoEntrega,
                'referencia_pago_esperada' => $referenciaPago,
                'direccion_entrega' => $direccionEntrega,
                'referencias_domicilio' => $referenciasDomicilio,
                'maps_url' => $mapsUrl,
                'distancia_km' => $distanciaKm,
                'latitud' => $latitud,
                'longitud' => $longitud,
            ],
        );

        return $orden;
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array{id: string, mime_type?: string, filename?: string}  $media
     */
    private function handleComprobanteMedia(
        string $from,
        array $session,
        array $media,
    ): void {
        $downloaded = $this->client->downloadMedia($media['id']);
        if ($downloaded === null) {
            $this->client->sendText(
                $from,
                '⚠️ No pudimos leer tu comprobante. Por favor envíalo como *imagen (JPG/PNG)* o *PDF* (máximo 8 MB).',
            );

            return;
        }

        // Hash sobre bytes originales para mantener detección exacta de archivos duplicados
        $hashSha256 = hash('sha256', $downloaded['bytes']);
        $archivoFinal = $this->optimizadorComprobantes->optimizar(
            $downloaded['bytes'],
            $downloaded['mime_type'],
            $downloaded['extension'],
        );

        $ruta = sprintf('comprobantes/%s/%s.%s', now()->format('Y/m'), (string) Str::uuid(), $archivoFinal['extension']);
        Storage::disk('local')->put($ruta, $archivoFinal['bytes']);

        $pendingOrdenId = is_int($session['pending_orden_id'] ?? null) ? $session['pending_orden_id'] : null;

        if ($pendingOrdenId !== null) {
            /** @var ?array{orden_id: int, turno_caja_id: int, folio: string, total_mxn: string, referencia_pago: string, ya_tenia_comprobante: bool} $attached */
            $attached = DB::transaction(function () use ($pendingOrdenId, $ruta, $archivoFinal, $hashSha256, $media, $session): ?array {
                /** @var ?Orden $existingOrden */
                $existingOrden = Orden::query()
                    ->whereKey($pendingOrdenId)
                    ->lockForUpdate()
                    ->with(['estado', 'contactoWhatsapp'])
                    ->first();

                if ($existingOrden === null || $existingOrden->estado?->codigo !== 'PENDIENTE_PAGO') {
                    return null;
                }

                $yaTeniaComprobante = $existingOrden->comprobantesPago()->exists();

                OrdenComprobantePago::query()->create([
                    'orden_id' => $existingOrden->id,
                    'disco' => 'local',
                    'ruta' => $ruta,
                    'mime_type' => $archivoFinal['mime_type'],
                    'tamano_bytes' => $archivoFinal['size'],
                    'hash_sha256' => $hashSha256,
                    'wa_media_id' => $media['id'],
                    'estado' => 'pendiente',
                ]);

                $referenciaFallback = (string) ($session['referencia_pago'] ?? $existingOrden->folio);
                $referenciaPago = $existingOrden->contactoWhatsapp !== null
                    ? ($existingOrden->contactoWhatsapp->referencia_pago_esperada ?? $referenciaFallback)
                    : $referenciaFallback;

                return [
                    'orden_id' => $existingOrden->id,
                    'turno_caja_id' => $existingOrden->turno_caja_id,
                    'folio' => $existingOrden->folio,
                    'total_mxn' => (string) $existingOrden->total_mxn,
                    'referencia_pago' => $referenciaPago,
                    'ya_tenia_comprobante' => $yaTeniaComprobante,
                ];
            });

            if ($attached !== null) {
                // Ahora sí se alerta a caja porque ya existe un comprobante real que validar
                PosAlertVersion::bump($attached['turno_caja_id']);
                EnviarPushOrdenNuevaJob::dispatch($attached['orden_id'], 'comprobante')->onQueue('push');

                $mensaje = $attached['ya_tenia_comprobante']
                    ? "📩 *Nuevo comprobante recibido* para tu pedido *{$attached['folio']}*.\n\nNuestro cajero lo está validando en el banco. En cuanto quede confirmado te avisaremos con el tiempo aproximado de preparación."
                    : "📩 *¡Comprobante recibido!*\n\n"
                        ."Folio: *{$attached['folio']}*\n"
                        ."Total: *\${$attached['total_mxn']} MXN*\n"
                        ."Referencia: *{$attached['referencia_pago']}*\n\n"
                        .'Nuestro cajero está validando tu transferencia/depósito en el banco. En cuanto quede confirmado comenzaremos a preparar tu pedido y te enviaremos el tiempo estimado de espera.';

                $this->client->sendText($from, $mensaje);

                return;
            }
        }

        // Orden expirada o cancelada antes de que llegara el comprobante
        Storage::disk('local')->delete($ruta);
        $this->sessions->clear($from);
        $this->client->sendText(
            $from,
            '⏰ Tu pedido anterior expiró o fue cancelado antes de recibir el comprobante. Escribe *Hola* para iniciar un nuevo pedido.',
        );
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function cancelPendingUnpaidOrderIfAny(array $session): ?string
    {
        if (($session['state'] ?? null) !== 'esperando_comprobante') {
            return null;
        }

        $pendingOrdenId = is_int($session['pending_orden_id'] ?? null) ? $session['pending_orden_id'] : null;
        if ($pendingOrdenId === null) {
            return null;
        }

        return DB::transaction(function () use ($pendingOrdenId): ?string {
            /** @var ?Orden $locked */
            $locked = Orden::query()
                ->whereKey($pendingOrdenId)
                ->lockForUpdate()
                ->with(['estado', 'turnoCaja'])
                ->first();

            if ($locked === null || $locked->estado?->codigo !== 'PENDIENTE_PAGO') {
                return null;
            }

            $tieneComprobanteActivo = $locked->comprobantesPago()
                ->whereIn('estado', ['pendiente', 'aprobado'])
                ->exists();
            if ($tieneComprobanteActivo) {
                return null;
            }

            $estadoCancelada = EstadoOrden::query()->where('codigo', 'CANCELADA')->firstOrFail();
            $locked->items()
                ->where('estado', EstadoOrdenItem::Activo)
                ->update(['estado' => EstadoOrdenItem::Cancelado]);

            $locked->update([
                'estado_id' => $estadoCancelada->id,
                'estado_operativo' => Orden::OPERATIVO_CANCELADA,
                'expira_en' => null,
            ]);

            $this->cuponService->liberarPorOrden($locked->id);

            $ctx = $this->contextResolver->resolve();
            AuditLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'usuario_id' => $locked->usuario_id,
                'rol_snapshot' => 'bot_whatsapp',
                'terminal_id' => $locked->turnoCaja->terminal_id,
                'modulo' => 'pos',
                'accion' => 'cancelar_orden_whatsapp_cliente',
                'paso' => 'orden_cancelada',
                'estado' => EstadoAuditLog::Ok,
                'entidad' => 'pos.ordenes',
                'entidad_id' => (string) $locked->id,
                'payload' => [
                    'folio' => $locked->folio,
                    'motivo' => 'cliente_escribio_cancelar',
                ],
                'ip_address' => $ctx['ip_address'],
                'user_agent' => 'whatsapp-bot',
            ]);

            return $locked->folio;
        });
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array{banco: string, titular: string, clabe: string, numero_cuenta: string, numero_tarjeta: string, instrucciones: string, configurada: bool}  $bank
     */
    private function sendBankPaymentInstructions(
        string $from,
        array $session,
        array $bank,
        string $folio,
        string $totalMxn,
        int $ttlMin,
    ): void {
        $referencia = (string) ($session['referencia_pago'] ?? '');

        $lines = [
            "💳 *Pedido registrado ({$folio}) — Pago anticipado requerido*\n",
            "Monto exacto: *\${$totalMxn} MXN*",
            "Concepto / Referencia: *{$referencia}*",
            "⏳ Vigencia del pedido: *{$ttlMin} minutos*\n",
        ];

        if ($bank['banco'] !== '') {
            $lines[] = "🏦 Banco: *{$bank['banco']}*";
        }
        if ($bank['titular'] !== '') {
            $lines[] = "👤 Titular: *{$bank['titular']}*";
        }
        if ($bank['clabe'] !== '') {
            $lines[] = "🔢 CLABE: `{$bank['clabe']}`";
        }
        if ($bank['numero_cuenta'] !== '') {
            $lines[] = "📄 Cuenta: `{$bank['numero_cuenta']}`";
        }
        if ($bank['numero_tarjeta'] !== '') {
            $lines[] = "💳 Tarjeta: `{$bank['numero_tarjeta']}`";
        }

        $lines[] = "\n📎 ".$bank['instrucciones'];
        $lines[] = "\n_(Si no recibimos tu comprobante en {$ttlMin} min se cancelará automáticamente. También puedes escribir *cancelar*.)_";

        $this->client->sendText($from, implode("\n", $lines));
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function remindWaitingForComprobante(string $from, array $session): void
    {
        $referencia = (string) ($session['referencia_pago'] ?? '');
        $this->client->sendText(
            $from,
            "📎 Seguimos esperando la *foto o PDF de tu comprobante de pago* (Ref: *{$referencia}*).\n\nEnvíalo aquí mismo para que caja valide tu transferencia y empecemos a preparar tu pedido, o escribe *cancelar*.",
        );
    }

    /**
     * @param  list<array<string, mixed>>  $cart
     */
    private function sendQuickMenuOrWelcome(string $from, string $contactName, array $cart): void
    {
        $saludo = $contactName !== '' ? "¡Hola, {$contactName}!" : '¡Hola!';
        $negocio = $this->configuracion->getString('negocio.nombre', 'Birriería El Muñeco');

        if (! $this->isWithinOrderWindow()) {
            $this->client->sendButtons(
                $from,
                "{$saludo} Bienvenido a *{$negocio}* 🌮\n\n".$this->formatUnavailableForOrdersMessage(),
                [
                    ['id' => 'btn_horarios', 'title' => 'Horarios'],
                ],
                $negocio,
            );

            return;
        }

        $catalog = $this->buildNumberedCatalog();
        $buttons = [
            ['id' => 'btn_ver_menu', 'title' => 'Elegir por lista'],
            ['id' => 'btn_horarios', 'title' => 'Horarios'],
            ['id' => 'btn_hablar_humano', 'title' => 'Hablar con persona'],
        ];

        if ($catalog === []) {
            $this->client->sendButtons(
                $from,
                "{$saludo} Bienvenido a *{$negocio}* 🌮\n¿En qué te podemos ayudar hoy?",
                $buttons,
                $negocio,
            );

            return;
        }

        /** @var array<string, list<array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool, categoria: string, modificadores: list<array{id: int, nombre: string, precio_extra_mxn: string}>}>> $byCategory */
        $byCategory = [];
        foreach ($catalog as $entry) {
            $byCategory[$entry['categoria']][] = $entry;
        }

        $lines = ["{$saludo} *Menú de hoy — {$negocio}* 🌮"];
        foreach ($byCategory as $catName => $entries) {
            $lines[] = "\n*{$catName}*";
            foreach ($entries as $entry) {
                $lines[] = "{$entry['num']}. {$entry['nombre']} — \${$entry['precio_mxn']}";
            }
        }

        foreach ($this->splitTextChunks($lines, self::MAX_TEXT_CHUNK_CHARS) as $chunk) {
            $this->client->sendText($from, $chunk);
        }

        $cartHint = $cart !== [] ? "\n🛒 Tienes productos en tu carrito." : '';
        $this->client->sendButtons(
            $from,
            "💬 *Pedido rápido:* escribe lo que deseas en un solo mensaje (ej: *3 tacos birria, 1 refresco* o *1x3, 2x1*) o elige una opción:{$cartHint}",
            $buttons,
            $negocio,
            'Escribe tu pedido o usa botones',
        );
    }

    /**
     * @param  list<string>  $lines
     * @return list<string>
     */
    private function splitTextChunks(array $lines, int $maxChars): array
    {
        $chunks = [];
        $current = '';

        foreach ($lines as $line) {
            $candidate = $current === '' ? $line : "{$current}\n{$line}";
            if (mb_strlen($candidate) <= $maxChars) {
                $current = $candidate;

                continue;
            }

            if ($current !== '') {
                $chunks[] = $current;
                $current = '';
            }

            if (mb_strlen($line) <= $maxChars) {
                $current = $line;

                continue;
            }

            $offset = 0;
            $len = mb_strlen($line);
            while ($offset < $len) {
                $chunks[] = mb_substr($line, $offset, $maxChars);
                $offset += $maxChars;
            }
        }

        if ($current !== '') {
            $chunks[] = $current;
        }

        return $chunks;
    }

    private function requestDeliveryLocation(string $from): void
    {
        $cfg = $this->configuracion->getDeliveryConfig();
        $minFee = $cfg['tiers'][0]['fee_mxn'] ?? '20.00';

        $this->client->sendLocationRequest(
            $from,
            sprintf(
                "📍 Toca *Enviar ubicación* para calcular tu tarifa de envío al instante (hasta %.0f km, desde \$%s MXN).\n\nTambién puedes escribir tu calle, número y colonia.",
                $cfg['max_km'],
                $minFee,
            ),
        );
    }

    private function areDeliveriesEnabled(): bool
    {
        return $this->configuracion->getBool('bot.envios_activos', true);
    }

    private function sendDeliveriesDisabledMessage(string $from): void
    {
        $msg = $this->configuracion->getString(
            'bot.mensaje_envios_desactivados',
            'Por el momento no contamos con repartidores disponibles; solo podemos recibir pedidos para recoger en sucursal.',
        );

        $this->client->sendButtons(
            $from,
            "🛵 {$msg}\n\n¿Cómo deseas continuar con tu pedido?",
            [
                ['id' => 'btn_pickup', 'title' => 'Recoger en local'],
                ['id' => 'btn_comer_aqui', 'title' => 'Comer aquí'],
                ['id' => 'btn_cancelar_orden', 'title' => 'Cancelar'],
            ],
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
            'Selecciona una *categoría* o escribe tu pedido directo (ej: *2 tacos birria, 1 refresco*):',
            'Ver categorías',
            [['title' => 'Categorías', 'rows' => $rows]],
            'Menú del día',
        );
    }

    private function sendProductsList(string $from, int $categoriaId, int $page = 1): void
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

        $pageRows = $this->paginateListRows($rows, $page, "cat_{$categoriaId}_p_");

        $this->client->sendList(
            $from,
            'Elige un *producto* para agregarlo a tu pedido:',
            'Elegir producto',
            [['title' => 'Productos', 'rows' => $pageRows]],
        );
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function sendComboGroupOptionsOrAbort(
        string $from,
        array &$session,
        string $comboNombre,
        int $grupoId,
        int $page = 1,
    ): void {
        if ($this->sendComboGroupOptions($from, $comboNombre, $grupoId, $page)) {
            return;
        }

        $session['pending_combo'] = null;
        $session['state'] = 'categoria';
        $this->sessions->save($from, $session);
        $this->client->sendText(
            $from,
            "⚠️ Las opciones de *{$comboNombre}* se encuentran agotadas por hoy. Elige otro producto del menú.",
        );
        $this->sendCategoriesList($from);
    }

    private function sendComboGroupOptions(string $from, string $comboNombre, int $grupoId, int $page = 1): bool
    {
        $grupo = ComboGrupo::query()
            ->with([
                'opciones' => static fn ($q) => $q
                    ->where('catalogo.productos.activo', true)
                    ->where('catalogo.productos.agotado_hoy', false),
            ])
            ->find($grupoId);
        if ($grupo === null) {
            return false;
        }

        $rows = [];
        foreach ($grupo->opciones as $op) {
            /** @var ComboGrupoOpcion $pivot */
            $pivot = $op->pivot;
            if (! $pivot->activo) {
                continue;
            }
            $precioExtra = $grupo->extraDe($op);
            $extra = bccomp($precioExtra, '0.00', 2) > 0
                ? "+\${$precioExtra} MXN"
                : 'Incluido';

            $rows[] = [
                'id' => "opt_{$grupo->id}_{$op->id}",
                'title' => $op->nombre,
                'description' => $extra,
            ];
        }

        if ($rows === []) {
            return false;
        }

        $pageRows = $this->paginateListRows($rows, $page, "optpage_{$grupo->id}_");

        $this->client->sendList(
            $from,
            "Personaliza tu *{$comboNombre}*\nElige *{$grupo->nombre}*:",
            'Elegir opción',
            [['title' => $grupo->nombre, 'rows' => $pageRows]],
        );

        return true;
    }

    /**
     * @param  list<array{id: string, title: string, description?: string}>  $rows
     * @return list<array{id: string, title: string, description?: string}>
     */
    private function paginateListRows(array $rows, int $page, string $idPrefix): array
    {
        if (count($rows) <= 10) {
            return $rows;
        }

        $totalPages = (int) ceil(count($rows) / self::LIST_PAGE_SIZE);
        $currentPage = max(1, min($page, $totalPages));
        $slice = array_slice($rows, ($currentPage - 1) * self::LIST_PAGE_SIZE, self::LIST_PAGE_SIZE);
        $nextPage = $currentPage < $totalPages ? $currentPage + 1 : 1;

        $slice[] = [
            'id' => "{$idPrefix}{$nextPage}",
            'title' => "Ver más (pág. {$nextPage}/{$totalPages})",
            'description' => $currentPage < $totalPages
                ? 'Ver siguientes opciones'
                : 'Volver a la página 1',
        ];

        return $slice;
    }

    /**
     * @param  list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}>  $cart
     */
    private function sendCartActions(string $from, array $cart, string $extraNotice = ''): void
    {
        $summary = $this->formatCartSummary($cart, null);

        $this->client->sendButtons(
            $from,
            "🛒 *Tu pedido:*\n\n{$summary}{$extraNotice}\n¿Deseas finalizar tu pedido o agregar algo más?",
            [
                ['id' => 'btn_finalizar', 'title' => 'Finalizar pedido'],
                ['id' => 'btn_agregar_mas', 'title' => 'Agregar más'],
                ['id' => 'btn_vaciar_carrito', 'title' => 'Vaciar carrito'],
            ],
            null,
            'Pago previo por transferencia/depósito',
        );
    }

    /**
     * Intenciones explícitas que no son un pedido (capa PHP).
     *
     * @param  array<string, mixed>  $session
     */
    private function handleIntent(string $from, array $session, string $text): bool
    {
        // En estos estados el texto libre es un dato (dirección, referencias) o una respuesta
        if (in_array($session['state'], ['entrega_y_datos', 'referencias_domicilio', 'combo_opciones', 'upsell'], true)) {
            return false;
        }

        $intent = $this->intents->classify($text);
        if ($intent === WhatsAppIntentClassifier::ESTATUS) {
            $this->client->sendText($from, $this->formatOrderStatusMessage($from));
        } elseif ($intent === WhatsAppIntentClassifier::HORARIO) {
            $this->client->sendText($from, $this->formatHorariosUbicacionMessage());
        } elseif ($intent === WhatsAppIntentClassifier::QUITAR && $session['cart'] !== []
            && in_array($session['state'], ['inicio', 'categoria', 'producto', 'extras'], true)) {
            $this->removeFromCart($from, $session, $text);
        } else {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleIaIntent(string $from, array $session, string $intent, string $text, string $wamid, string $contactName): bool
    {
        if ($intent === 'estatus_pedido') {
            $this->client->sendText($from, $this->formatOrderStatusMessage($from));
        } elseif ($intent === 'horario_ubicacion') {
            $this->client->sendText($from, $this->formatHorariosUbicacionMessage());
        } elseif ($intent === 'handoff_humano') {
            $this->triggerHandoff($from, $wamid, $text, null, $contactName, $session, WhatsappConversacion::MOTIVO_SOLICITUD_CLIENTE);
        } else {
            return false;
        }

        return true;
    }

    private function formatHorariosUbicacionMessage(): string
    {
        return $this->formatHorariosMessage()."\n\n📍 ".$this->configuracion->getString('negocio.direccion', 'Cuautla, Morelos');
    }

    private function formatOrderStatusMessage(string $from): string
    {
        $orden = Orden::query()
            ->whereHas('contactoWhatsapp', fn ($q) => $q->where('wa_id', $this->client->normalizeOutboundPhone($from)))
            ->where('creado_en', '>=', now()->subDay()->toIso8601String())
            ->with('contactoWhatsapp')
            ->latest('id')
            ->first();

        if ($orden === null) {
            return 'No encuentro pedidos recientes con tu número. Escribe *menú* para hacer uno.';
        }

        $estado = match ($orden->estado_operativo) {
            'en_cocina' => 'En preparación 👨‍🍳',
            'lista' => 'Listo ✅',
            'en_reparto' => 'En camino 🛵',
            'entregada' => 'Entregado',
            'cancelada' => 'Cancelado',
            default => 'Esperando la validación de tu pago',
        };
        $eta = $orden->estado_operativo === 'en_cocina' && $orden->contactoWhatsapp?->tiempo_estimado_min !== null
            ? "\n⏱️ Tiempo estimado: {$orden->contactoWhatsapp->tiempo_estimado_min} min"
            : '';

        return "📦 Pedido *{$orden->folio}*: {$estado}{$eta}";
    }

    /**
     * Sin cantidad explícita se quita la línea completa ("quita el refresco").
     *
     * @param  array<string, mixed>  $session
     */
    private function removeFromCart(string $from, array $session, string $text): void
    {
        $pedido = (string) preg_replace('/^(quita(r|me)?|elimina(r)?|borra(r)?|ya no quiero)\s+((el|la|los|las)\s+)?/', '', Str::lower(Str::ascii(trim($text))));
        $cart = $session['cart'];

        $enCarrito = [];
        foreach ($cart as $num => $item) {
            $enCarrito[] = ['num' => $num + 1, 'producto_id' => $item['producto_id'], 'menu_id' => 0, 'nombre' => $item['nombre'], 'precio_mxn' => $item['precio_mxn'], 'es_combo' => false];
        }
        $parsed = $this->quickOrderParser->parse(
            $pedido,
            $enCarrito,
            ProductoSinonimo::query()->pluck('producto_id', 'sinonimo')->map(static fn ($id): int => (int) $id)->all(),
        );

        if ($parsed['matched'] === []) {
            $this->sendCartActions($from, $cart, "\n⚠️ No encontré eso en tu pedido. Escribe *cancelar* si quieres borrarlo todo.\n");

            return;
        }

        $conCantidad = preg_match('/^(\d+|un|uno|una|dos|tres|cuatro|cinco)\b/', $pedido) === 1;
        foreach ($parsed['matched'] as $quitar) {
            $restan = $conCantidad ? $quitar['cantidad'] : PHP_INT_MAX;
            foreach ($cart as $idx => $item) {
                if ($item['producto_id'] === $quitar['producto_id'] && $restan > 0) {
                    $menos = min($restan, $item['cantidad']);
                    $cart[$idx]['cantidad'] -= $menos;
                    $restan -= $menos;
                }
            }
        }

        $session['cart'] = array_values(array_filter($cart, static fn (array $i): bool => $i['cantidad'] > 0));
        $session['state'] = $session['cart'] === [] ? 'inicio' : 'producto';
        $this->sessions->save($from, $session);

        if ($session['cart'] === []) {
            $this->client->sendText($from, 'Listo, tu pedido quedó vacío. Escribe *menú* para empezar de nuevo.');

            return;
        }
        $this->sendCartActions($from, $session['cart']);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleExtrasState(string $from, string $wamid, string $phoneHash, array $session, string $text, ?string $interactiveId, string $contactName): void
    {
        $productoId = (int) ($session['extra_producto_id'] ?? 0);
        $respuesta = $this->normalizeForKeywords($text);
        $modificadorId = preg_match('/^btn_mod_(\d+)$/', (string) $interactiveId, $m) === 1 ? (int) $m[1] : null;
        $afirma = $interactiveId === null && preg_match('/^(si\b|extra\b)/', $respuesta) === 1 && preg_match('/\bno\b/', $respuesta) !== 1;

        $session['state'] = 'producto';
        $session['extra_producto_id'] = null;

        $producto = Producto::query()->find($productoId);
        $modificador = $producto?->modificadores()
            ->where('activo', true)
            ->when($modificadorId !== null, static fn ($q) => $q->whereKey($modificadorId))
            ->first();

        if (($modificadorId !== null || $afirma) && $modificador !== null) {
            foreach ($session['cart'] as $idx => $item) {
                if ($item['producto_id'] === $productoId && ($item['modificadores'] ?? []) === [] && $item['opciones_combo'] === []) {
                    $session['cart'][$idx]['cantidad']--;
                    $session['cart'] = $this->addItemToCart(
                        array_values(array_filter($session['cart'], static fn (array $i): bool => $i['cantidad'] > 0)),
                        ['cantidad' => 1, 'modificadores' => [['id' => $modificador->id, 'nombre' => $modificador->nombre, 'precio_extra_mxn' => (string) $modificador->precio_extra_mxn]]] + $item,
                    );
                    break;
                }
            }
        } elseif ($interactiveId === null && $text !== '' && preg_match('/^(no|sin extras?)\b/', $respuesta) !== 1) {
            // Siguió pidiendo: se procesa como texto normal
            $this->sessions->save($from, $session);
            $this->handleProductoState($from, $wamid, $phoneHash, $session, $text, null, $contactName);

            return;
        }

        $this->sessions->save($from, $session);
        $this->sendCartActions($from, $session['cart']);
    }

    /**
     * @param  list<array{producto_id: int, cantidad: int, modificador_ids: list<int>, notas: ?string}>  $items
     * @param  list<array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool, categoria: string, modificadores: list<array{id: int, nombre: string, precio_extra_mxn: string}>}>  $catalog
     * @return list<array{producto_id: int, menu_id: int, nombre: string, precio_mxn: string, cantidad: int, es_combo: bool, modificadores: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas: ?string}>
     */
    private function itemsFromIa(array $items, array $catalog): array
    {
        $porId = array_column($catalog, null, 'producto_id');

        return array_map(static function (array $item) use ($porId): array {
            $entry = $porId[$item['producto_id']];

            return [
                'producto_id' => $item['producto_id'],
                'menu_id' => $entry['menu_id'],
                'nombre' => $entry['nombre'],
                'precio_mxn' => $entry['precio_mxn'],
                'cantidad' => $item['cantidad'],
                'es_combo' => $entry['es_combo'],
                'modificadores' => array_values(array_filter($entry['modificadores'], static fn (array $m): bool => in_array($m['id'], $item['modificador_ids'], true))),
                'notas' => $item['notas'],
            ];
        }, $items);
    }

    /**
     * Envía la sugerencia si hay una aplicable y deja la sesión esperando respuesta.
     *
     * @param  array<string, mixed>  $session
     */
    private function offerUpsell(string $from, array $session): bool
    {
        $oferta = $this->upsell->ofrecer($session['draft_uuid'], $session['cart'], $this->buildNumberedCatalog());
        if ($oferta === null) {
            return false;
        }

        $session['state'] = 'upsell';
        $this->sessions->save($from, $session);

        $precio = str_replace('.00', '', number_format((float) $oferta['item']['precio_mxn'], 2, '.', ''));
        $titulo = "Sí, agregar (\${$precio})";
        $this->client->sendButtons($from, $oferta['mensaje'], [
            ['id' => 'btn_upsell_si', 'title' => mb_strlen($titulo) <= 20 ? $titulo : 'Sí, agregar'],
            ['id' => 'btn_upsell_no', 'title' => 'No, continuar'],
        ]);

        return true;
    }

    /**
     * Cualquier respuesta avanza a la modalidad de entrega; solo un "sí" agrega el producto.
     *
     * @param  array<string, mixed>  $session
     */
    private function handleUpsellState(string $from, array $session, string $text, ?string $interactiveId): void
    {
        $respuesta = $this->normalizeForKeywords($text);
        $acepta = $interactiveId === 'btn_upsell_si'
            || ($interactiveId === null && preg_match('/^si\b/', $respuesta) === 1 && preg_match('/\bno\b/', $respuesta) !== 1);
        $productoId = $this->upsell->responder($session['draft_uuid'], $acepta);

        if ($acepta && $productoId !== null) {
            $item = collect($this->buildNumberedCatalog())->firstWhere('producto_id', $productoId);
            if ($item !== null) {
                $session['cart'] = $this->addItemToCart($session['cart'], [
                    'producto_id' => $productoId,
                    'menu_id' => $item['menu_id'] > 0 ? $item['menu_id'] : null,
                    'nombre' => $item['nombre'],
                    'precio_mxn' => $item['precio_mxn'],
                    'cantidad' => 1,
                    'opciones_combo' => [],
                ]);
            } else {
                $this->client->sendText($from, '⚠️ Ese producto se acaba de agotar; continuamos con tu pedido.');
            }
        }

        $session['state'] = 'entrega_y_datos';
        $this->sessions->save($from, $session);
        $this->sendDeliveryChoice($from);
    }

    private function sendDeliveryChoice(string $from): void
    {
        $buttons = $this->areDeliveriesEnabled()
            ? [
                ['id' => 'btn_delivery', 'title' => 'A domicilio'],
                ['id' => 'btn_pickup', 'title' => 'Recoger en local'],
                ['id' => 'btn_comer_aqui', 'title' => 'Comer aquí'],
            ]
            : [
                ['id' => 'btn_pickup', 'title' => 'Recoger en local'],
                ['id' => 'btn_comer_aqui', 'title' => 'Comer aquí'],
            ];

        $this->client->sendButtons(
            $from,
            '¿Cómo deseas recibir tu pedido?',
            $buttons,
        );
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function sendOrderConfirmationPrompt(string $from, array $session): void
    {
        /** @var list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}> $cart */
        $cart = $session['cart'];
        /** @var ?array{distance_km: float, fee_mxn: string, address: string} $quote */
        $quote = is_array($session['delivery_quote'] ?? null) ? $session['delivery_quote'] : null;

        $summary = $this->formatCartSummary($cart, $quote);
        $entrega = match ($session['entrega']) {
            'DOMICILIO' => 'A domicilio',
            'COMER_AQUI' => 'Comer aquí',
            default => 'Recoger en local',
        };
        $dirLine = is_string($session['direccion'] ?? null) && $session['direccion'] !== ''
            ? "\n📍 Destino: {$session['direccion']}"
            : '';
        $refLine = is_string($session['referencias_domicilio'] ?? null) && $session['referencias_domicilio'] !== ''
            ? "\n🏠 Referencias: {$session['referencias_domicilio']}"
            : '';

        $this->client->sendButtons(
            $from,
            "📋 *Resumen de tu pedido:*\n\n{$summary}\n\n🚚 Modalidad: *{$entrega}*{$dirLine}{$refLine}\n💳 *Pago:* Depósito o transferencia previa\n\n¿Continuamos al pago?",
            [
                ['id' => 'btn_confirmar_orden', 'title' => 'Ver datos de pago'],
                ['id' => 'btn_cancelar_orden', 'title' => 'Cancelar'],
            ],
        );
    }

    /**
     * @param  list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}>  $cart
     * @param  ?array{distance_km: float, fee_mxn: string, address: string}  $quote
     */
    private function calculateCartTotal(array $cart, ?array $quote): string
    {
        /** @var numeric-string $total */
        $total = '0.00';

        foreach ($cart as $item) {
            /** @var numeric-string $unitPrice */
            $unitPrice = bcadd($item['precio_mxn'], '0', 2);
            foreach ([...$item['opciones_combo'], ...($item['modificadores'] ?? [])] as $op) {
                $unitPrice = bcadd($unitPrice, bcadd($op['precio_extra_mxn'], '0', 2), 2);
            }
            $total = bcadd($total, bcmul($unitPrice, (string) $item['cantidad'], 2), 2);
        }

        if ($quote !== null && bccomp((string) $quote['fee_mxn'], '0.00', 2) > 0) {
            $total = bcadd($total, bcadd((string) $quote['fee_mxn'], '0', 2), 2);
        }

        return $total;
    }

    /**
     * @param  list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}>  $cart
     * @param  ?array{distance_km: float, fee_mxn: string, address: string}  $quote
     */
    private function formatCartSummary(array $cart, ?array $quote): string
    {
        $lines = [];
        foreach ($cart as $item) {
            /** @var numeric-string $unitPrice */
            $unitPrice = bcadd($item['precio_mxn'], '0', 2);
            $opLabels = [];
            foreach ([...$item['opciones_combo'], ...($item['modificadores'] ?? [])] as $op) {
                $opLabels[] = $op['nombre'];
                $unitPrice = bcadd($unitPrice, bcadd($op['precio_extra_mxn'], '0', 2), 2);
            }
            $lineTotal = bcmul($unitPrice, (string) $item['cantidad'], 2);

            if (($item['notas'] ?? null) !== null) {
                $opLabels[] = $item['notas'];
            }
            $suffix = $opLabels !== [] ? ' ('.implode(', ', $opLabels).')' : '';
            $lines[] = "• {$item['cantidad']}x {$item['nombre']}{$suffix} — \${$lineTotal}";
        }

        if ($quote !== null && bccomp((string) $quote['fee_mxn'], '0.00', 2) > 0) {
            $fee = bcadd((string) $quote['fee_mxn'], '0', 2);
            $lines[] = sprintf('• Envío a domicilio (%.1f km) — $%s', (float) $quote['distance_km'], $fee);
        }

        $total = $this->calculateCartTotal($cart, $quote);
        $lines[] = "\n*Total: \${$total} MXN*";

        return implode("\n", $lines);
    }

    /**
     * @param  list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}>  $cart
     * @param  array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}  $newItem
     * @return list<array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}>
     */
    private function addItemToCart(array $cart, array $newItem): array
    {
        if ($newItem['opciones_combo'] === []) {
            foreach ($cart as $idx => $existing) {
                if ($existing['producto_id'] === $newItem['producto_id'] && $existing['opciones_combo'] === []
                    && array_column($existing['modificadores'] ?? [], 'id') === array_column($newItem['modificadores'] ?? [], 'id')
                    && ($existing['notas'] ?? null) === ($newItem['notas'] ?? null)) {
                    $cart[$idx]['cantidad'] += $newItem['cantidad'];

                    return $cart;
                }
            }
        }

        $cart[] = $newItem;

        return $cart;
    }

    /**
     * @return list<array{num: int, producto_id: int, menu_id: int, nombre: string, precio_mxn: string, es_combo: bool, categoria: string, modificadores: list<array{id: int, nombre: string, precio_extra_mxn: string}>}>
     */
    private function buildNumberedCatalog(): array
    {
        $menus = $this->activeMenusWithProducts();
        $list = [];
        $seen = [];
        $num = 1;

        foreach ($menus as $menu) {
            foreach ($menu->productos as $producto) {
                if (isset($seen[$producto->id])) {
                    continue;
                }
                $seen[$producto->id] = true;
                /** @var MenuProducto $pivot */
                $pivot = $producto->pivot;
                $precio = $pivot->precio_menu_mxn !== null
                    ? (string) $pivot->precio_menu_mxn
                    : (string) $producto->precio_base_mxn;

                $cat = $producto->categorias->first();
                $catName = $cat !== null ? $cat->nombre : 'Otros';

                $list[] = [
                    'num' => $num++,
                    'producto_id' => $producto->id,
                    'menu_id' => $menu->id,
                    'nombre' => $producto->nombre,
                    'precio_mxn' => $precio,
                    'es_combo' => $producto->tipo === TipoProducto::Combo,
                    'categoria' => $catName,
                    'modificadores' => $producto->modificadores->map(static fn (Modificador $m): array => [
                        'id' => $m->id,
                        'nombre' => $m->nombre,
                        'precio_extra_mxn' => (string) $m->precio_extra_mxn,
                    ])->values()->all(),
                ];
            }
        }

        return $list;
    }

    /**
     * @return Collection<int, Menu>
     */
    private function activeMenusWithProducts(): Collection
    {
        $baseQuery = static fn () => Menu::query()
            ->where('activo', true)
            ->orderBy('orden_display')
            ->with([
                'productos' => static fn ($q) => $q
                    ->where('catalogo.productos.activo', true)
                    ->where('catalogo.productos.agotado_hoy', false)
                    ->where('catalogo.productos.tipo', '!=', TipoProducto::Especial->value)
                    ->wherePivot('activo', true)
                    ->orderBy('catalogo.menu_productos.orden_display')
                    ->with(['categorias:id,nombre,orden_display', 'modificadores' => static fn ($m) => $m->where('activo', true)]),
            ]);

        // 1. Override manual activo
        $override = $this->menuVigente->obtenerOverride();
        if ($override !== null) {
            $overrideMenus = $baseQuery()->where('id', $override['menu_id'])->get();
            if ($overrideMenus->isNotEmpty()) {
                return $overrideMenus;
            }
        }

        // 2. Turno abierto con horario asignado
        $openShift = $this->resolveOpenShift();
        if ($openShift !== null && $openShift->horario_id > 0) {
            $shiftMenus = $baseQuery()
                ->whereHas('horarios', static fn ($q) => $q->where('catalogo.horarios.id', $openShift->horario_id))
                ->get();
            if ($shiftMenus->isNotEmpty()) {
                return $shiftMenus;
            }
        }

        // 3. Fallback sin turno abierto (o sin menús vinculados al turno): reloj automático
        $vigentes = $this->menuVigente->menusVigentes();
        if ($vigentes->isNotEmpty()) {
            $loaded = $baseQuery()->whereIn('id', $vigentes->pluck('id')->all())->get();
            if ($loaded->isNotEmpty()) {
                return $loaded;
            }
        }

        return $baseQuery()->get();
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

    private function handleClubCommand(string $from, string $contactName): void
    {
        $resultado = $this->cuponService->emitirCuponClub($from, $contactName !== '' ? $contactName : null);
        $cupon = $resultado['cupon'];
        $campana = $resultado['campana'];

        if ($cupon === null || $campana === null) {
            $this->client->sendText($from, 'Por el momento el *Club Birriero* no tiene promociones de bienvenida activas. Escribe *HOLA* para ver nuestro menú.');

            return;
        }

        $productoNombre = $cupon->productoRegalo->nombre;
        $minSemana = number_format((float) $campana->consumo_minimo_entre_semana_mxn, 2, '.', '');
        $minFin = number_format((float) $campana->consumo_minimo_fin_semana_mxn, 2, '.', '');
        $expira = $cupon->expira_en !== null
            ? $cupon->expira_en->timezone('America/Mexico_City')->format('d/m/Y')
            : 'sin vencimiento';

        if ($resultado['ya_existia']) {
            $estadoTexto = match ($cupon->estado) {
                'emitido' => "disponible hasta el *{$expira}*",
                'reservado' => 'reservado en una orden activa',
                'canjeado' => 'ya canjeado',
                default => $cupon->estado,
            };
            $this->client->sendText(
                $from,
                "🎉 Ya eres parte del *Club Birriero*.\n"
                ."Tu cupón de bienvenida es *{$cupon->codigo}* ({$productoNombre}), {$estadoTexto}.\n"
                ."Consumo mínimo: *\${$minSemana}* lun–vie / *\${$minFin}* sáb–dom.\n"
                .'Muéstralo en caja al pagar. Para invitar amigos escribe *REFERIDO*.',
            );

            return;
        }

        $this->client->sendText(
            $from,
            "🎉 *¡Bienvenido al Club Birriero!*\n"
            ."Cupón: *{$cupon->codigo}*\n"
            ."Regalo: *{$productoNombre}*\n"
            ."Compra mínima: *\${$minSemana}* lun–vie / *\${$minFin}* sáb–dom\n"
            ."Vigencia: hasta el *{$expira}* (1 solo uso).\n"
            .'Muéstralo en caja al pagar. Para ganar más regalos escribe *REFERIDO*.',
        );
    }

    private function handleReferidoCommand(string $from, string $contactName): void
    {
        $cliente = $this->cuponService->obtenerOCrearCodigoReferido($from, $contactName !== '' ? $contactName : null);
        $numeroBot = preg_replace('/\D+/', '', $this->configuracion->getString('bot.telefono_publico', $this->configuracion->getString('negocio.telefono', ''))) ?? '';
        $textoInvitacion = rawurlencode("¡Prueba Birriería El Muñeco! Usa mi código {$cliente->codigo_referido} y pregunta por la promo de referidos:");
        $enlace = $numeroBot !== ''
            ? "https://wa.me/{$numeroBot}?text={$textoInvitacion}"
            : "Código: {$cliente->codigo_referido}";

        $this->client->sendText(
            $from,
            "🤝 *Programa Referidos Birriería El Muñeco*\n"
            ."Tu código personal: *{$cliente->codigo_referido}*\n"
            ."Compártelo con amigos nuevos; cuando hagan su primer pedido con consumo mínimo y lo paguen, ¡ambos ganan!\n"
            ."Reenvía este enlace:\n{$enlace}",
        );
    }

    private function handleMisCuponesCommand(string $from): void
    {
        $cupones = $this->cuponService->listarCuponesCliente($from);
        if ($cupones->isEmpty()) {
            $this->client->sendText(
                $from,
                "Aún no tienes cupones activos.\nEscribe *CLUB* para obtener tu regalo de bienvenida o *REFERIDO* para compartir tu código.",
            );

            return;
        }

        $lineas = ['🎟️ *Tus cupones activos:*'];
        foreach ($cupones as $cupon) {
            $expira = $cupon->expira_en !== null
                ? $cupon->expira_en->timezone('America/Mexico_City')->format('d/m/Y')
                : 'sin venc.';
            $lineas[] = "• *{$cupon->codigo}* — {$cupon->productoRegalo->nombre} ({$cupon->estado}, vence {$expira})";
        }
        $lineas[] = 'Muéstralos en caja al pagar.';

        $this->client->sendText($from, implode("\n", $lineas));
    }

    private function formatHorariosMessage(): string
    {
        $negocio = $this->configuracion->getString('negocio.nombre', 'Birriería El Muñeco');
        $estado = $this->servicioEstado->estadoHoy();
        $avisoHoy = match ($estado['tipo']) {
            'cierre_anticipado' => "⚠️ *Aviso de hoy:* {$estado['mensaje_publico']}\n\n",
            'cerrado' => "🚫 *Hoy sin servicio:* {$estado['mensaje_publico']}\n\n",
            'horario_especial' => "✨ *Horario especial hoy:* {$estado['hora_inicio']} – {$estado['hora_fin']}\n\n",
            default => '',
        };

        $horarios = Horario::query()
            ->where('activo', true)
            ->with('dias')
            ->orderBy('hora_inicio')
            ->get();

        if ($horarios->isEmpty()) {
            return $avisoHoy."🕐 *Horarios de {$negocio}*\nConsulta disponibilidad en sucursal.";
        }

        $lines = [$avisoHoy."🕐 *Horarios de servicio — {$negocio}*\n"];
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

    private function formatUnavailableForOrdersMessage(): string
    {
        $estado = $this->servicioEstado->estadoHoy();
        if ($estado['tipo'] === 'cierre_anticipado' || $estado['tipo'] === 'cerrado') {
            $mensaje = $estado['mensaje_publico'] ?? ServicioEstadoService::MENSAJE_CIERRE_GENERICO;

            return "{$mensaje}\n\n".$this->formatHorariosMessage();
        }

        $openShift = $this->resolveOpenShift();
        if ($openShift === null) {
            return $this->formatClosedShiftMessage();
        }

        $minutosCorte = max(0, $this->configuracion->getInt('bot.minutos_corte_antes_cierre', 20));
        if ($estado['tipo'] === 'horario_especial' && $estado['hora_fin'] !== null) {
            $horaInicio = $estado['hora_inicio'] ?? '';
            $horaFin = $estado['hora_fin'];

            return "⏰ Hoy operamos con horario especial (*{$horaInicio} – {$horaFin}*). La recepción de pedidos por WhatsApp está disponible hasta {$minutosCorte} minutos antes del cierre.\n\n"
                .$this->formatHorariosMessage()
                ."\n\n¡Te esperamos en nuestro próximo horario de servicio!";
        }

        $horarioVigente = $openShift->horario;
        if ($horarioVigente === null) {
            $resuelto = $this->menuVigente->resolver();
            $horarioVigente = $resuelto['horario'];
            if ($horarioVigente === null) {
                $proximo = $resuelto['proximo_horario'];
                $proximoInfo = $proximo !== null
                    ? " Nuestro próximo servicio es *{$proximo->nombre}* (".substr((string) $proximo->hora_inicio, 0, 5).' – '.substr((string) $proximo->hora_fin, 0, 5).').'
                    : '';

                return "⏰ Por el momento estamos fuera de nuestro horario de atención para recibir pedidos por WhatsApp.{$proximoInfo}\n\n"
                    .$this->formatHorariosMessage()
                    ."\n\n¡Te esperamos en nuestro próximo horario de servicio!";
            }
        }

        $horaFin = substr((string) $horarioVigente->hora_fin, 0, 5);
        $cierreInfo = $horaFin !== '' ? " (cierre {$horaFin})" : '';

        return "⏰ Estamos próximos al cierre de turno{$cierreInfo} y cerramos la recepción de pedidos por WhatsApp {$minutosCorte} minutos antes para poder preparar todo a tiempo.\n\n"
            .$this->formatHorariosMessage()
            ."\n\n¡Te esperamos en nuestro próximo horario de servicio!";
    }

    private function resolveTerminal(): ?Terminal
    {
        $codigo = (string) config('whatsapp.terminal_codigo', 'CAJA-01');

        return Terminal::query()->where('codigo', $codigo)->where('activa', true)->first();
    }

    private function resolveOpenShift(): ?TurnoCaja
    {
        $terminal = $this->resolveTerminal();
        if ($terminal === null) {
            return null;
        }

        return TurnoCaja::query()
            ->where('terminal_id', $terminal->id)
            ->where('estado', EstadoTurnoCaja::Abierto)
            ->with('horario')
            ->first();
    }

    private function isWithinOrderWindow(): bool
    {
        $estado = $this->servicioEstado->estadoHoy();
        if ($estado['tipo'] === 'cierre_anticipado' || $estado['tipo'] === 'cerrado') {
            return false;
        }

        $openShift = $this->resolveOpenShift();
        if ($openShift === null) {
            return false;
        }

        $now = CarbonImmutable::now(ServicioEstadoService::TZ);

        // 1. Override manual activo: permitir atender salvo cierre anticipado/cerrado ya validado
        if ($this->menuVigente->obtenerOverride($now) !== null) {
            return true;
        }

        $minutosCorte = max(0, $this->configuracion->getInt('bot.minutos_corte_antes_cierre', 20));

        if (
            $estado['tipo'] === 'horario_especial'
            && $estado['hora_inicio'] !== null
            && $estado['hora_fin'] !== null
        ) {
            $horaInicioStr = $estado['hora_inicio'].':00';
            $horaFinStr = $estado['hora_fin'].':00';
            $inicio = $now->setTimeFromTimeString($horaInicioStr);
            $fin = $now->setTimeFromTimeString($horaFinStr);

            $cruzaMedianoche = $horaFinStr <= $horaInicioStr;
            if ($cruzaMedianoche) {
                if ($now->format('H:i:s') >= $horaInicioStr) {
                    $fin = $fin->addDay();
                } else {
                    $inicio = $inicio->subDay();
                }
            }

            $corte = $fin->subMinutes($minutosCorte);

            return $now->gte($inicio) && $now->lt($corte);
        }

        // 2. Turno abierto con horario asignado → 3. Fallback reloj automático
        $horario = $openShift->horario ?? $this->menuVigente->resolver($now)['horario'];
        if ($horario === null) {
            return false;
        }

        $horaInicioStr = (string) $horario->hora_inicio;
        $horaFinStr = (string) $horario->hora_fin;

        $fin = $now->setTimeFromTimeString($horaFinStr);

        $cruzaMedianoche = $horaFinStr <= $horaInicioStr;
        if ($cruzaMedianoche && $now->format('H:i:s') >= $horaInicioStr) {
            $fin = $fin->addDay();
        }

        $corte = $fin->subMinutes($minutosCorte);

        return $now->lt($corte);
    }

    private function hasOpenShiftForTerminal(int $terminalId): bool
    {
        return TurnoCaja::query()
            ->where('terminal_id', $terminalId)
            ->where('estado', EstadoTurnoCaja::Abierto)
            ->exists();
    }

    private function resolveDeliveryProduct(): Producto
    {
        /** @var ?Producto $product */
        $product = Producto::withTrashed()->where('sku', Producto::SKU_ENVIO_DOMICILIO)->first();

        if ($product === null) {
            return Producto::withoutAuditing(static function (): Producto {
                return Producto::query()->create([
                    'sku' => Producto::SKU_ENVIO_DOMICILIO,
                    'nombre' => 'Envío a domicilio',
                    'descripcion' => 'Tarifa de envío calculada por distancia.',
                    'tipo' => TipoProducto::Especial,
                    'precio_base_mxn' => '0.00',
                    'tasa_iva' => '0.0000',
                    'activo' => true,
                ]);
            });
        }

        if ($product->trashed()) {
            $product->restore();
        }

        return $product;
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function handleUnrecognizedText(
        string $from,
        string $wamid,
        string $text,
        string $contactName,
        array $session,
        callable $fallback,
    ): void {
        $attempts = is_int($session['failed_attempts'] ?? null) ? $session['failed_attempts'] + 1 : 1;
        $session['failed_attempts'] = $attempts;
        $this->sessions->save($from, $session);

        if ($attempts >= 3) {
            $session['failed_attempts'] = 0;
            $this->sessions->save($from, $session);
            $this->triggerHandoff(
                $from,
                $wamid,
                $text,
                null,
                $contactName,
                $session,
                WhatsappConversacion::MOTIVO_NO_ENTENDIDO_REPETIDO,
            );

            return;
        }

        if ($attempts === 2) {
            $this->client->sendButtons(
                $from,
                'No logré entender tu mensaje. Puedes elegir del menú o hablar directamente con una persona de nuestro equipo:',
                [
                    ['id' => 'btn_hablar_humano', 'title' => 'Hablar con persona'],
                    ['id' => 'btn_ver_menu', 'title' => 'Elegir por lista'],
                    ['id' => 'btn_horarios', 'title' => 'Horarios'],
                ],
            );

            return;
        }

        $fallback();
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function triggerHandoff(
        string $from,
        string $wamid,
        string $text,
        ?string $interactiveId,
        string $contactName,
        array $session,
        string $motivo,
    ): void {
        $openShift = $this->resolveOpenShift();
        $pendingOrdenId = is_int($session['pending_orden_id'] ?? null) ? $session['pending_orden_id'] : null;

        $tipo = $interactiveId !== null
            ? WhatsappMensaje::TIPO_INTERACTIVE
            : WhatsappMensaje::TIPO_TEXT;

        $result = $this->handoff->openOrReuseHandoff(
            $from,
            $contactName,
            $motivo,
            $text,
            $wamid !== '' ? $wamid : null,
            $tipo,
            $session,
            $openShift?->id,
            $pendingOrdenId,
        );

        $session['failed_attempts'] = 0;
        $this->sessions->save($from, $session);

        if (! $result['created']) {
            return;
        }

        $negocio = $this->configuracion->getString('negocio.nombre', 'Birriería El Muñeco');
        $mostrarEnlace = $this->configuracion->getBool('bot.handoff_mostrar_enlace_directo', true);
        $enlaceLine = '';
        if ($mostrarEnlace) {
            $telWhatsapp = $this->client->normalizeOutboundPhone(
                $this->configuracion->getString('negocio.telefono_whatsapp', ''),
            );
            if ($telWhatsapp !== '') {
                $enlaceLine = "\n📲 Enlace directo opcional: https://wa.me/{$telWhatsapp}";
            }
        }

        $confirmacion = "👤 Te hemos conectado con una persona del equipo de *{$negocio}*. En un momento te atenderán en este mismo chat.{$enlaceLine}\n\nSi deseas regresar al asistente automático en cualquier momento, escribe *volver al bot*.";

        $this->client->sendText($from, $confirmacion);
        $this->handoff->recordBotMessage($result['conversacion'], $confirmacion);
    }

    private function normalizeForKeywords(string $text): string
    {
        $lower = mb_strtolower(trim($text));
        $noAccents = strtr($lower, [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ü' => 'u',
            'ñ' => 'n',
        ]);

        return trim((string) preg_replace('/\s+/', ' ', $noAccents));
    }

    /**
     * @param  list<string>  $keywords
     */
    private function matchesKeywordList(string $normalizedText, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            if (preg_match('/(?<![a-z0-9])'.preg_quote($kw, '/').'(?![a-z0-9])/u', $normalizedText) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  ?array{latitude: float, longitude: float, name?: string, address?: string}  $location
     * @param  ?array{id: string, mime_type?: string, filename?: string}  $media
     * @return array{0: string, 1: string}
     */
    private function formatIncomingForHandoff(
        string $text,
        ?string $interactiveId,
        ?array $location,
        ?array $media,
    ): array {
        if ($media !== null) {
            $label = $text !== '' ? "[Archivo adjunto] {$text}" : '[Archivo adjunto]';

            return [WhatsappMensaje::TIPO_MEDIA, $label];
        }

        if ($location !== null) {
            $coords = sprintf('[Ubicación] %.6f, %.6f', $location['latitude'], $location['longitude']);
            $extra = trim(($location['name'] ?? '').' '.($location['address'] ?? ''));

            return [WhatsappMensaje::TIPO_LOCATION, $extra !== '' ? "{$coords} ({$extra})" : $coords];
        }

        if ($interactiveId !== null) {
            return [WhatsappMensaje::TIPO_INTERACTIVE, $text !== '' ? $text : "[Botón: {$interactiveId}]"];
        }

        return [WhatsappMensaje::TIPO_TEXT, $text !== '' ? $text : '[Mensaje]'];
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
}
