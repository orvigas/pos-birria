<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Repositories;

use App\Modules\WhatsApp\Services\MetaCloudApiClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * @phpstan-type CartComboOption array{grupo_id: int, producto_id: int, nombre: string, precio_extra_mxn: string}
 * @phpstan-type CartItem array{producto_id: int, menu_id: ?int, nombre: string, precio_mxn: string, cantidad: int, opciones_combo: list<CartComboOption>, modificadores?: list<array{id: int, nombre: string, precio_extra_mxn: string}>, notas?: ?string}
 * @phpstan-type WhatsAppSession array{
 *     state: string,
 *     cart: list<CartItem>,
 *     selected_categoria_id: ?int,
 *     pending_combo: ?array<string, mixed>,
 *     entrega: ?string,
 *     nombre_cliente: ?string,
 *     direccion: ?string,
 *     referencias_domicilio: ?string,
 *     delivery_quote: ?array<string, mixed>,
 *     referencia_pago: ?string,
 *     pending_orden_id: ?int,
 *     failed_attempts: int,
 *     draft_uuid: string
 * }
 */
final readonly class WhatsAppSessionRepository
{
    public function __construct(
        private MetaCloudApiClient $client,
    ) {}

    public function phoneHash(string $waId): string
    {
        return hash_hmac('sha256', $this->client->normalizeOutboundPhone($waId), (string) config('app.key'));
    }

    /**
     * @return WhatsAppSession
     */
    public function load(string $waId): array
    {
        $phoneHash = $this->phoneHash($waId);
        $raw = Cache::get($this->sessionKey($phoneHash));

        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && isset($decoded['state'], $decoded['cart']) && is_string($decoded['state']) && is_array($decoded['cart'])) {
                $decoded['selected_categoria_id'] = is_int($decoded['selected_categoria_id'] ?? null) ? $decoded['selected_categoria_id'] : null;
                $decoded['pending_combo'] = is_array($decoded['pending_combo'] ?? null) ? $decoded['pending_combo'] : null;
                $decoded['entrega'] = is_string($decoded['entrega'] ?? null) ? $decoded['entrega'] : null;
                $decoded['nombre_cliente'] = is_string($decoded['nombre_cliente'] ?? null) ? $decoded['nombre_cliente'] : null;
                $decoded['direccion'] = is_string($decoded['direccion'] ?? null) ? $decoded['direccion'] : null;
                $decoded['referencias_domicilio'] = is_string($decoded['referencias_domicilio'] ?? null) ? $decoded['referencias_domicilio'] : null;
                $decoded['delivery_quote'] = is_array($decoded['delivery_quote'] ?? null) ? $decoded['delivery_quote'] : null;
                $decoded['referencia_pago'] = is_string($decoded['referencia_pago'] ?? null) ? $decoded['referencia_pago'] : null;
                $decoded['pending_orden_id'] = is_int($decoded['pending_orden_id'] ?? null) ? $decoded['pending_orden_id'] : null;
                $decoded['failed_attempts'] = is_int($decoded['failed_attempts'] ?? null) ? max(0, $decoded['failed_attempts']) : 0;
                $decoded['draft_uuid'] = is_string($decoded['draft_uuid'] ?? null) && $decoded['draft_uuid'] !== ''
                    ? $decoded['draft_uuid']
                    : (string) Str::uuid();

                /** @var WhatsAppSession $decoded */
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
            'referencias_domicilio' => null,
            'delivery_quote' => null,
            'referencia_pago' => null,
            'pending_orden_id' => null,
            'failed_attempts' => 0,
            'draft_uuid' => (string) Str::uuid(),
        ];
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public function save(string $waId, array $session): void
    {
        $phoneHash = $this->phoneHash($waId);
        $ttl = (int) config('whatsapp.session_ttl_seconds', 7200);
        Cache::put($this->sessionKey($phoneHash), (string) json_encode($session, JSON_THROW_ON_ERROR), $ttl);
    }

    public function clear(string $waId): void
    {
        $phoneHash = $this->phoneHash($waId);
        Cache::forget($this->sessionKey($phoneHash));
    }

    /**
     * Limpia la sesión solo si sigue ligada a esa orden. Va bajo el lock del bot para no borrar un pedido
     * nuevo; si el bot lo retiene, se reporta sin fallar porque el pago o la cancelación ya se confirmaron.
     */
    public function clearSiPerteneceAOrden(string $waId, int $ordenId): void
    {
        try {
            $this->withLock($waId, function () use ($waId, $ordenId): void {
                if ($this->load($waId)['pending_orden_id'] === $ordenId) {
                    $this->clear($waId);
                }
            }, blockSeconds: 3);
        } catch (LockTimeoutException $e) {
            report($e);
        }
    }

    public function resetForResendComprobante(
        string $waId,
        int $ordenId,
        string $referenciaPago,
        string $tipoEntrega = 'RECOGER',
        ?string $nombreCliente = null,
    ): void {
        $this->save($waId, [
            'state' => 'esperando_comprobante',
            'cart' => [],
            'selected_categoria_id' => null,
            'pending_combo' => null,
            'entrega' => $tipoEntrega,
            'nombre_cliente' => $nombreCliente,
            'direccion' => null,
            'referencias_domicilio' => null,
            'delivery_quote' => null,
            'referencia_pago' => $referenciaPago,
            'pending_orden_id' => $ordenId,
            'failed_attempts' => 0,
            'draft_uuid' => (string) Str::uuid(),
        ]);
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public function withLock(string $waId, callable $callback, int $seconds = 15, int $blockSeconds = 10): mixed
    {
        $phoneHash = $this->phoneHash($waId);

        /** @var TReturn */
        return Cache::lock("wa:lock:{$phoneHash}", $seconds)->block($blockSeconds, $callback);
    }

    private function sessionKey(string $phoneHash): string
    {
        return "wa:session:{$phoneHash}";
    }
}
