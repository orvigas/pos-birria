<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Tkt059VentaOfflineTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/pos/ventas-offline/descartar';

    private Usuario $cajero;

    private Usuario $gerente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');
        $this->gerente = Usuario::factory()->conPin('8899')->create();
        $this->gerente->assignRole('gerente');
        Sanctum::actingAs($this->cajero);
    }

    public function test_descartar_guarda_auditoria_con_payload(): void
    {
        $body = $this->body(['pin_autorizacion' => '8899']);
        $body['payload']['pin_autorizacion'] = '8899';

        $this->postJson(self::URL, $body)
            ->assertOk()
            ->assertJsonPath('data.client_uuid', $body['client_uuid']);

        $log = AuditLog::query()->where('accion', 'descartar_venta_offline')->sole();
        $this->assertSame($body['client_uuid'], $log->entidad_id);
        $this->assertSame($this->cajero->id, $log->usuario_id);
        $this->assertSame('Precio cambiado, se cobró aparte', $log->motivo);
        $this->assertSame($this->gerente->id, $log->payload['autorizado_por_id']);
        $venta = $body['payload'];
        unset($venta['pin_autorizacion']);
        $this->assertEquals($venta, $log->payload['venta']);
        $this->assertStringNotContainsString('8899', (string) json_encode($log->payload));
    }

    public function test_cajero_sin_pin_no_descarta(): void
    {
        $this->postJson(self::URL, $this->body())
            ->assertForbidden()
            ->assertJsonPath('error_code', 'PIN_AUTORIZACION_REQUERIDO');

        $this->assertSinDescarte();
    }

    public function test_pin_invalido_no_descarta(): void
    {
        $this->postJson(self::URL, $this->body(['pin_autorizacion' => '0000']))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'PIN_INVALIDO');

        $this->assertSinDescarte();
    }

    public function test_supervisor_descarta_sin_pin(): void
    {
        Sanctum::actingAs($this->gerente);

        $this->postJson(self::URL, $this->body())->assertOk();

        $log = AuditLog::query()->where('accion', 'descartar_venta_offline')->sole();
        $this->assertSame($this->gerente->id, $log->payload['autorizado_por_id']);
    }

    public function test_repartidor_no_descarta_ni_con_pin(): void
    {
        $repartidor = Usuario::factory()->create();
        $repartidor->assignRole('repartidor');
        Sanctum::actingAs($repartidor);

        $this->postJson(self::URL, $this->body(['pin_autorizacion' => '8899']))
            ->assertForbidden()
            ->assertJsonPath('error_code', 'PERMISO_DENEGADO');

        $this->assertSinDescarte();
    }

    public function test_no_descarta_venta_ya_registrada(): void
    {
        $body = $this->body(['pin_autorizacion' => '8899']);
        $this->registrarOrden($body['client_uuid']);

        $this->postJson(self::URL, $body)
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'VENTA_YA_REGISTRADA');

        $this->assertSinDescarte();
    }

    public function test_descartar_dos_veces_audita_una(): void
    {
        $body = $this->body(['pin_autorizacion' => '8899']);

        $this->postJson(self::URL, $body)->assertOk();
        $this->postJson(self::URL, $body)->assertOk();

        $this->assertSame(1, AuditLog::query()->where('accion', 'descartar_venta_offline')->count());
    }

    public function test_motivo_y_payload_son_obligatorios(): void
    {
        $this->postJson(self::URL, ['client_uuid' => (string) Str::uuid(), 'pin_autorizacion' => '8899'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['motivo', 'payload']);

        $this->assertSinDescarte();
    }

    public function test_audita_hora_total_y_error_de_la_venta(): void
    {
        $this->postJson(self::URL, $this->body([
            'pin_autorizacion' => '8899',
            'created_at' => '2026-12-30T18:30:00.000Z',
            'total_centavos' => 7000,
            'last_error' => 'El precio cambió',
        ]))->assertOk();

        $log = AuditLog::query()->where('accion', 'descartar_venta_offline')->sole();
        $this->assertSame('2026-12-30T18:30:00.000Z', $log->payload['created_at']);
        $this->assertSame(7000, $log->payload['total_centavos']);
        $this->assertSame('El precio cambió', $log->payload['last_error']);
    }

    public function test_payload_de_otra_venta_se_rechaza(): void
    {
        $body = $this->body(['pin_autorizacion' => '8899']);
        $body['payload']['client_uuid'] = (string) Str::uuid();

        $this->postJson(self::URL, $body)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payload.client_uuid']);

        $this->assertSinDescarte();
    }

    public function test_payload_sin_items_o_con_mas_de_200_se_rechaza(): void
    {
        foreach ([[], array_fill(0, 201, ['producto_id' => 1, 'cantidad' => 1])] as $items) {
            $body = $this->body(['pin_autorizacion' => '8899']);
            $body['payload']['items'] = $items;

            $this->postJson(self::URL, $body)
                ->assertStatus(422)
                ->assertJsonValidationErrors(['payload.items']);
        }

        $this->assertSinDescarte();
    }

    public function test_payload_de_mas_de_64_kb_se_rechaza(): void
    {
        $body = $this->body(['pin_autorizacion' => '8899']);
        $body['payload']['notas'] = str_repeat('a', 65536);

        $this->postJson(self::URL, $body)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payload']);

        $this->assertSinDescarte();
    }

    public function test_terminal_inexistente_no_rompe_el_descarte(): void
    {
        $this->withHeader('X-Terminal-ID', '999999')
            ->postJson(self::URL, $this->body(['pin_autorizacion' => '8899']))
            ->assertOk();

        $log = AuditLog::query()->where('accion', 'descartar_venta_offline')->sole();
        $this->assertNull($log->terminal_id);
    }

    private function assertSinDescarte(): void
    {
        $this->assertSame(0, AuditLog::query()->where('accion', 'descartar_venta_offline')->count());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{client_uuid: string, motivo: string, payload: array<string, mixed>, pin_autorizacion?: string}
     */
    private function body(array $extra = []): array
    {
        $uuid = (string) Str::uuid();

        return [
            'client_uuid' => $uuid,
            'motivo' => 'Precio cambiado, se cobró aparte',
            'payload' => [
                'client_uuid' => $uuid,
                'canal_venta_id' => 1,
                'mesa_id' => null,
                'items' => [['producto_id' => 1, 'cantidad' => 2, 'precio_unitario_custom_mxn' => '35.00']],
                'pagos' => [['metodo_pago_id' => 1, 'monto_mxn' => '70.00']],
            ],
            ...$extra,
        ];
    }

    private function registrarOrden(string $clientUuid): void
    {
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => Horario::query()->create([
                'nombre' => 'Turno 059',
                'hora_inicio' => '00:00:00',
                'hora_fin' => '23:59:59',
                'activo' => true,
            ])->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        Orden::query()->create([
            'client_uuid' => $clientUuid,
            'folio' => 'T059-'.Str::random(6),
            'turno_caja_id' => $turno->id,
            'usuario_id' => $this->cajero->id,
            'canal_venta_id' => CanalVenta::query()->where('codigo', 'MOSTRADOR')->value('id')
                ?? CanalVenta::query()->firstOrFail()->id,
            'estado_id' => EstadoOrden::query()->where('codigo', 'ABIERTA')->firstOrFail()->id,
            'subtotal_mxn' => '70.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '70.00',
        ]);
    }
}
