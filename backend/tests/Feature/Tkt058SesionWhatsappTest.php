<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\OrdenContactoWhatsapp;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class Tkt058SesionWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private const WA_ID = '527351110058';

    private WhatsAppSessionRepository $sessions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Cache::flush();
        Queue::fake([NotificarWhatsAppOrdenJob::class]);

        $this->sessions = app(WhatsAppSessionRepository::class);
    }

    public function test_aprobar_pago_limpia_la_sesion(): void
    {
        [$orden, $cajero] = $this->ordenWhatsappPendiente();
        $this->sembrarSesion($orden->id);

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/validar-pago")->assertOk();

        $this->assertNotSame('esperando_comprobante', $this->sessions->load(self::WA_ID)['state']);
    }

    public function test_fallo_al_limpiar_la_sesion_no_impide_notificar_el_pago(): void
    {
        [$orden, $cajero] = $this->ordenWhatsappPendiente();
        Exceptions::fake();
        $cache = Mockery::mock(Cache::getFacadeRoot());
        $cache->shouldReceive('lock')->andThrow(new RuntimeException('Cache caída'));
        Cache::swap($cache);

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/validar-pago")->assertServerError();

        Exceptions::assertReported(static fn (RuntimeException $e): bool => $e->getMessage() === 'Cache caída');
        Queue::assertPushed(NotificarWhatsAppOrdenJob::class);
    }

    public function test_cancelar_orden_whatsapp_limpia_la_sesion(): void
    {
        [$orden, $cajero] = $this->ordenWhatsappPendiente();
        $this->sembrarSesion($orden->id);

        $this->cancelar($orden, $cajero);

        $this->assertNotSame('esperando_comprobante', $this->sessions->load(self::WA_ID)['state']);
    }

    public function test_cancelar_el_ultimo_item_de_orden_whatsapp_limpia_la_sesion(): void
    {
        [$orden, $cajero] = $this->ordenWhatsappPendiente();
        $orden->update(['estado_id' => EstadoOrden::query()->where('codigo', 'ABIERTA')->firstOrFail()->id]);
        $item = OrdenItem::query()->create([
            'orden_id' => $orden->id,
            'producto_id' => Producto::query()->firstOrFail()->id,
            'nombre_snapshot' => 'Consomé',
            'cantidad' => 1,
            'precio_unitario_mxn' => '70.00',
            'tasa_iva_snapshot' => '0.0000',
            'estado' => EstadoOrdenItem::Activo,
        ]);
        $this->sembrarSesion($orden->id);
        $gerente = Usuario::factory()->conPin('8899')->create();
        $gerente->assignRole('gerente');

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/items/{$item->id}/cancelacion", [
            'motivo_id' => MotivoCancelacion::query()->where('activo', true)->firstOrFail()->id,
            'pin_autorizacion' => '8899',
        ])->assertOk();

        $this->assertNotSame('esperando_comprobante', $this->sessions->load(self::WA_ID)['state']);
    }

    public function test_conserva_sesion_de_otro_pedido(): void
    {
        [$orden, $cajero] = $this->ordenWhatsappPendiente();
        [$otra] = $this->ordenWhatsappPendiente($orden->turnoCaja, $cajero);
        $this->sembrarSesion($otra->id);

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/validar-pago")->assertOk();
        $this->assertSame($otra->id, $this->sessions->load(self::WA_ID)['pending_orden_id']);

        [$tercera] = $this->ordenWhatsappPendiente($orden->turnoCaja, $cajero);
        $this->cancelar($tercera, $cajero);
        $this->assertSame($otra->id, $this->sessions->load(self::WA_ID)['pending_orden_id']);
    }

    public function test_rechazar_y_cancelar_conserva_sesion_de_otro_pedido(): void
    {
        [$orden, $cajero] = $this->ordenWhatsappPendiente();
        [$otra] = $this->ordenWhatsappPendiente($orden->turnoCaja, $cajero);
        $this->sembrarSesion($otra->id);

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/rechazar-pago", [
            'motivo_rechazo' => 'Comprobante inválido',
            'cancelar_orden' => true,
        ])->assertOk();

        $this->assertSame($otra->id, $this->sessions->load(self::WA_ID)['pending_orden_id']);
    }

    public function test_sesion_bloqueada_por_el_bot_no_hace_fallar_la_limpieza(): void
    {
        Exceptions::fake();
        $this->sembrarSesion(58);
        $lock = Cache::lock('wa:lock:'.$this->sessions->phoneHash(self::WA_ID), 30);
        $this->assertTrue($lock->get());

        $this->sessions->clearSiPerteneceAOrden(self::WA_ID, 58);

        $this->assertSame(58, $this->sessions->load(self::WA_ID)['pending_orden_id']);
        Exceptions::assertReported(LockTimeoutException::class);
        $lock->release();
    }

    private function sembrarSesion(int $ordenId): void
    {
        $this->sessions->resetForResendComprobante(self::WA_ID, $ordenId, 'REF-058');
    }

    private function cancelar(Orden $orden, Usuario $cajero): void
    {
        $gerente = Usuario::factory()->conPin('8899')->create();
        $gerente->assignRole('gerente');

        Sanctum::actingAs($cajero);
        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/cancelacion", [
            'motivo_id' => MotivoCancelacion::query()->where('activo', true)->firstOrFail()->id,
            'pin_autorizacion' => '8899',
        ])->assertOk();
    }

    /**
     * @return array{0: Orden, 1: Usuario}
     */
    private function ordenWhatsappPendiente(?TurnoCaja $turno = null, ?Usuario $cajero = null): array
    {
        if ($cajero === null) {
            $cajero = Usuario::factory()->create();
            $cajero->assignRole('cajero');
        }

        $turno ??= TurnoCaja::query()->create([
            'terminal_id' => Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail()->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => Horario::query()->create([
                'nombre' => 'Turno 058',
                'hora_inicio' => '00:00:00',
                'hora_fin' => '23:59:59',
                'activo' => true,
            ])->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'T058-'.Str::random(6),
            'turno_caja_id' => $turno->id,
            'usuario_id' => $cajero->id,
            'canal_venta_id' => CanalVenta::query()->where('codigo', 'WHATSAPP')->firstOrFail()->id,
            'estado_id' => EstadoOrden::query()->where('codigo', 'PENDIENTE_PAGO')->firstOrFail()->id,
            'estado_operativo' => Orden::OPERATIVO_PENDIENTE_VALIDACION,
            'subtotal_mxn' => '70.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '70.00',
        ]);

        OrdenContactoWhatsapp::query()->create([
            'orden_id' => $orden->id,
            'wa_id' => self::WA_ID,
            'tipo_entrega' => 'RECOGER',
            'referencia_pago_esperada' => 'REF-058',
        ]);

        OrdenComprobantePago::query()->create([
            'orden_id' => $orden->id,
            'disco' => 'local',
            'ruta' => 'comprobantes/t058.png',
            'mime_type' => 'image/png',
            'tamano_bytes' => 10,
            'hash_sha256' => hash('sha256', (string) $orden->id),
            'wa_media_id' => 'media-'.$orden->id,
            'estado' => 'pendiente',
        ]);

        return [$orden, $cajero];
    }
}
