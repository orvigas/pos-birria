<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\Mesa;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\MotivoCancelacion;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OutboxEvent;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\BirriaCatalogoSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\MesasDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrdenesApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $cajero;

    private Usuario $gerente;

    private Terminal $terminal;

    private TurnoCaja $turno;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->seed(BirriaCatalogoSeeder::class);
        $this->seed(MesasDemoSeeder::class);

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $horario = Horario::query()->firstOrFail();

        $this->cajero = Usuario::factory()->create(['activo' => true]);
        $this->cajero->assignRole('cajero');

        $this->gerente = Usuario::factory()->create([
            'activo' => true,
            'pin_hash' => Hash::make('4321'),
        ]);
        $this->gerente->assignRole('gerente');

        $this->turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);
    }

    public function test_catalogos_pos_devuelve_weak_etag_y_304(): void
    {
        $first = $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/pos/catalogos');

        $first->assertOk()
            ->assertHeader('ETag')
            ->assertJsonStructure([
                'data' => [
                    'canales_venta',
                    'mesas',
                    'metodos_pago',
                    'motivos_cancelacion',
                    'estados_orden',
                ],
            ]);

        $etag = (string) $first->headers->get('ETag');
        $this->assertStringStartsWith('W/"', $etag);

        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/pos/catalogos')
            ->assertStatus(304);
    }

    public function test_crear_y_cobrar_orden_con_combo_modificador_custom_pagos_mixtos_e_idempotencia(): void
    {
        $canal = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();
        $efectivo = MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail();
        $tarjeta = MetodoPago::query()->where('codigo', 'TARJETA')->firstOrFail();

        $combo = Producto::query()
            ->where('nombre', 'Combo Entre Semana')
            ->with(['gruposCombo.opciones'])
            ->firstOrFail();
        $grupoMolotes = $combo->gruposCombo->firstWhere('nombre', 'Elige 2 Molotes');
        $grupoBebida = $combo->gruposCombo->firstWhere('nombre', 'Elige 1 Bebida');
        $this->assertNotNull($grupoMolotes);
        $this->assertNotNull($grupoBebida);
        $moloteA = $grupoMolotes->opciones[0];
        $moloteB = $grupoMolotes->opciones[1];
        $opcionBebida = $grupoBebida->opciones[0];

        $quesabirria = Producto::query()->where('nombre', 'Orden de Quesabirrias')->firstOrFail();
        $modQueso = Modificador::query()->where('nombre', 'Queso extra')->firstOrFail();
        $custom = Producto::query()->where('sku', 'SYS-CUSTOM')->firstOrFail();

        $clientUuid = (string) Str::uuid();
        // Combo Entre Semana (80) + Orden Quesabirrias (95) + Queso extra (5) + Custom (30) = 210.00
        $payload = [
            'client_uuid' => $clientUuid,
            'canal_venta_id' => $canal->id,
            'referencia_cliente' => 'Juan Perez',
            'items' => [
                [
                    'producto_id' => $combo->id,
                    'cantidad' => 1,
                    'opciones_combo' => [
                        ['grupo_id' => $grupoMolotes->id, 'producto_id' => $moloteA->id],
                        ['grupo_id' => $grupoMolotes->id, 'producto_id' => $moloteB->id],
                        ['grupo_id' => $grupoBebida->id, 'producto_id' => $opcionBebida->id],
                    ],
                ],
                [
                    'producto_id' => $quesabirria->id,
                    'cantidad' => 1,
                    'modificador_ids' => [$modQueso->id],
                ],
                [
                    'producto_id' => $custom->id,
                    'cantidad' => 1,
                    'nombre_custom' => 'Consomé especial sin grasa',
                    'precio_unitario_custom_mxn' => '30.00',
                ],
            ],
            'pagos' => [
                [
                    'metodo_pago_id' => $efectivo->id,
                    'monto_mxn' => '110.00',
                    'monto_recibido_mxn' => '150.00',
                ],
                [
                    'metodo_pago_id' => $tarjeta->id,
                    'monto_mxn' => '100.00',
                    'referencia' => 'AUTH-998811',
                ],
            ],
        ];

        $created = $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->withHeader('Idempotency-Key', $clientUuid)
            ->postJson('/api/v1/pos/ordenes', $payload);

        $created->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.client_uuid', $clientUuid)
            ->assertJsonPath('data.estado.codigo', 'COBRADA')
            ->assertJsonPath('data.total_mxn', '210.00')
            ->assertJsonPath('data.pagos.0.cambio_mxn', '40.00');

        $ordenId = (int) $created->json('data.id');
        $orden = Orden::query()->with(['items.componentes', 'items.modificadores', 'pagos'])->findOrFail($ordenId);
        $this->assertCount(3, $orden->items);
        $comboItem = $orden->items->firstWhere('producto_id', $combo->id);
        $this->assertNotNull($comboItem);
        $this->assertGreaterThanOrEqual(2, $comboItem->componentes->count());

        $this->assertSame(
            1,
            OutboxEvent::query()->where('event_type', 'pos.orden.cobrada')->where('aggregate_id', $ordenId)->count(),
        );

        // Reintento idempotente (sync offline duplicado): 200 OK y cero duplicados
        $replay = $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->withHeader('Idempotency-Key', $clientUuid)
            ->postJson('/api/v1/pos/ordenes', $payload);

        $replay->assertOk()
            ->assertJsonPath('data.id', $ordenId)
            ->assertJsonPath('data.folio', $orden->folio);

        $this->assertSame(1, Orden::query()->where('client_uuid', $clientUuid)->count());
        $this->assertSame(
            1,
            OutboxEvent::query()->where('event_type', 'pos.orden.cobrada')->where('aggregate_id', $ordenId)->count(),
        );
    }

    public function test_comanda_abierta_en_mesa_valida_pagos_y_cobra_despues(): void
    {
        $canalMesa = CanalVenta::query()->where('codigo', 'MESA')->firstOrFail();
        $mesa = Mesa::query()->firstOrFail();
        $producto = Producto::query()->where('nombre', 'Orden de Quesabirrias')->firstOrFail();
        $tarjeta = MetodoPago::query()->where('codigo', 'TARJETA')->firstOrFail();

        $created = $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $canalMesa->id,
                'mesa_id' => $mesa->id,
                'items' => [
                    ['producto_id' => $producto->id, 'cantidad' => 2],
                ],
            ]);

        $created->assertCreated()
            ->assertJsonPath('data.estado.codigo', 'ABIERTA')
            ->assertJsonPath('data.total_mxn', '190.00');

        $ordenId = (int) $created->json('data.id');

        // Tarjeta sin referencia -> 422 RFC 9457
        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson("/api/v1/pos/ordenes/{$ordenId}/pagos", [
                'pagos' => [
                    ['metodo_pago_id' => $tarjeta->id, 'monto_mxn' => '190.00'],
                ],
            ])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/problem+json');

        // Pago insuficiente -> 422
        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson("/api/v1/pos/ordenes/{$ordenId}/pagos", [
                'pagos' => [
                    ['metodo_pago_id' => $tarjeta->id, 'monto_mxn' => '100.00', 'referencia' => 'REF-1'],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'PAGO_INSUFICIENTE');

        // Pago válido -> COBRADA
        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson("/api/v1/pos/ordenes/{$ordenId}/pagos", [
                'pagos' => [
                    ['metodo_pago_id' => $tarjeta->id, 'monto_mxn' => '190.00', 'referencia' => 'REF-OK-190'],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.estado.codigo', 'COBRADA');

        // Listado paginado con filtro por turno
        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson("/api/v1/pos/ordenes?turno_caja_id={$this->turno->id}&estado=COBRADA")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ordenId);
    }

    public function test_cancelacion_parcial_y_total_requieren_pin_y_emiten_outbox(): void
    {
        $canal = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();
        $motivo = MotivoCancelacion::query()->firstOrFail();
        $prodA = Producto::query()->where('nombre', 'Orden de Quesabirrias')->firstOrFail();
        $prodB = Producto::query()->where('nombre', 'Refresco')->firstOrFail();

        $created = $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => (string) Str::uuid(),
                'canal_venta_id' => $canal->id,
                'items' => [
                    ['producto_id' => $prodA->id, 'cantidad' => 1],
                    ['producto_id' => $prodB->id, 'cantidad' => 1],
                ],
            ]);

        $created->assertCreated();
        $ordenId = (int) $created->json('data.id');
        $itemBId = (int) $created->json('data.items.1.id');

        // PIN inválido -> 403
        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson("/api/v1/pos/ordenes/{$ordenId}/items/{$itemBId}/cancelacion", [
                'motivo_id' => $motivo->id,
                'pin_autorizacion' => '0000',
            ])
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'PIN_INVALIDO');

        // Cancelación parcial con PIN válido -> recalcula total y emite outbox
        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson("/api/v1/pos/ordenes/{$ordenId}/items/{$itemBId}/cancelacion", [
                'motivo_id' => $motivo->id,
                'pin_autorizacion' => '4321',
                'reingresa_stock' => true,
                'detalle' => 'Cliente cambió bebida',
            ])
            ->assertOk()
            ->assertJsonPath('data.total_mxn', (string) $prodA->precio_base_mxn);

        $this->assertSame(
            1,
            OutboxEvent::query()->where('event_type', 'pos.orden_item.cancelado')->where('aggregate_id', $itemBId)->count(),
        );

        // Cancelación total de la orden -> CANCELADA y emite outbox
        $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson("/api/v1/pos/ordenes/{$ordenId}/cancelacion", [
                'motivo_id' => $motivo->id,
                'pin_autorizacion' => '4321',
                'reingresa_stock' => false,
                'detalle' => 'Cliente se retiró',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado.codigo', 'CANCELADA')
            ->assertJsonPath('data.cancelacion.reingresa_stock', false);

        $this->assertSame(
            1,
            OutboxEvent::query()->where('event_type', 'pos.orden.cancelada')->where('aggregate_id', $ordenId)->count(),
        );
    }
}
