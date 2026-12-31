<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Tkt058OrdenesOutboxTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $cajero;

    private Terminal $terminal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');
        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        Sanctum::actingAs($this->cajero);
    }

    public function test_listar_y_ver_pendiente_pago_con_dos_items(): void
    {
        $orden = $this->ordenPendientePagoConDosItems();

        $this->getJson('/api/v1/pos/ordenes')->assertOk();
        $this->getJson("/api/v1/pos/ordenes/{$orden->id}")->assertOk();
    }

    public function test_reintento_idempotente_de_pendiente_pago_con_dos_items(): void
    {
        $orden = $this->ordenPendientePagoConDosItems();

        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => $orden->client_uuid,
                'canal_venta_id' => $orden->canal_venta_id,
                'items' => [['producto_id' => $orden->items()->firstOrFail()->producto_id, 'cantidad' => 1]],
            ])->assertOk();
    }

    public function test_rechazar_comprobante_de_pendiente_pago_con_dos_items(): void
    {
        $orden = $this->ordenPendientePagoConDosItems();

        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/rechazar-pago", [
            'motivo_rechazo' => 'Comprobante ilegible',
            'cancelar_orden' => false,
        ])->assertOk();
    }

    public function test_validar_pago_sin_tiempo_estimado_con_dos_items(): void
    {
        Queue::fake([NotificarWhatsAppOrdenJob::class]);
        $orden = $this->ordenPendientePagoConDosItems();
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

        $this->postJson("/api/v1/pos/ordenes/{$orden->id}/validar-pago")->assertOk();
    }

    public function test_pendientes_desempata_por_id(): void
    {
        $this->assertStringEndsWith(
            'order by "creado_en" asc, "id" asc',
            OutboxEvent::query()->pendientes()->toSql(),
        );
    }

    private function ordenPendientePagoConDosItems(): Orden
    {
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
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
            'usuario_id' => $this->cajero->id,
            'canal_venta_id' => CanalVenta::query()->where('codigo', 'WHATSAPP')->firstOrFail()->id,
            'estado_id' => EstadoOrden::query()->where('codigo', 'PENDIENTE_PAGO')->firstOrFail()->id,
            'estado_operativo' => Orden::OPERATIVO_PENDIENTE_VALIDACION,
            'subtotal_mxn' => '70.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '70.00',
        ]);

        foreach (Producto::query()->orderBy('id')->limit(2)->get() as $producto) {
            OrdenItem::query()->create([
                'orden_id' => $orden->id,
                'producto_id' => $producto->id,
                'nombre_snapshot' => $producto->nombre,
                'cantidad' => 1,
                'precio_unitario_mxn' => '35.00',
                'tasa_iva_snapshot' => '0.0000',
            ]);
        }

        return $orden;
    }
}
