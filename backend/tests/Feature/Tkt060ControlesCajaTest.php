<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Finanzas\Models\Gasto;
use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CajaMovimiento;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenPago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class Tkt060ControlesCajaTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $cajero;

    private Usuario $gerente;

    private Terminal $terminal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();

        $this->cajero = Usuario::factory()->create(['activo' => true]);
        $this->cajero->assignRole('cajero');

        $this->gerente = Usuario::factory()->create(['activo' => true, 'pin_hash' => Hash::make('4321')]);
        $this->gerente->assignRole('gerente');

        TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => Horario::query()->firstOrFail()->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function productosDePrecioLibre(): array
    {
        return ['pedido especial' => ['SYS-CUSTOM'], 'envío a domicilio' => ['SYS-DELIVERY']];
    }

    #[DataProvider('productosDePrecioLibre')]
    public function test_cajero_sin_pin_no_puede_vender_a_precio_libre(string $sku): void
    {
        $this->crear($this->cajero, $this->ordenEspecial($sku))
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'PIN_AUTORIZACION_REQUERIDO');

        $this->assertSame(0, Orden::query()->count());
    }

    public function test_cajero_sin_pin_no_puede_aplicar_descuento_manual(): void
    {
        $this->crear($this->cajero, $this->ordenNormal(['descuento_mxn' => '10.00']))
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'PIN_AUTORIZACION_REQUERIDO');

        $this->assertSame(0, Orden::query()->count());
    }

    public function test_cajero_sin_descuento_ni_precio_libre_no_necesita_pin(): void
    {
        $this->crear($this->cajero, $this->ordenNormal(['descuento_mxn' => '0.00']))->assertCreated();
    }

    public function test_cajero_con_pin_crea_la_orden_y_queda_auditado_quien_autorizo(): void
    {
        $payload = $this->ordenEspecial('SYS-CUSTOM', ['descuento_mxn' => '5.00', 'pin_autorizacion' => '4321']);

        $this->crear($this->cajero, $payload)->assertCreated();

        $audit = AuditLog::query()->where('accion', 'crear_orden')->sole();
        $this->assertSame($this->gerente->id, $audit->payload['autorizado_por_id']);
        $this->assertStringNotContainsString('pin_autorizacion', (string) json_encode(AuditLog::query()->pluck('payload')));
    }

    public function test_pin_incorrecto_no_crea_la_orden(): void
    {
        $this->crear($this->cajero, $this->ordenEspecial('SYS-CUSTOM', ['pin_autorizacion' => '0000']))
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'PIN_INVALIDO');

        $this->assertSame(0, Orden::query()->count());
    }

    public function test_pin_de_quien_no_puede_cancelar_no_autoriza(): void
    {
        $this->gerente->roles->first()?->revokePermissionTo('pos.ordenes.cancelar');

        $this->crear($this->cajero, $this->ordenEspecial('SYS-CUSTOM', ['pin_autorizacion' => '4321']))
            ->assertStatus(403)
            ->assertJsonPath('error_code', 'PERMISO_DENEGADO');

        $this->assertSame(0, Orden::query()->count());
    }

    public function test_gerente_no_necesita_pin(): void
    {
        $this->crear($this->gerente, $this->ordenEspecial('SYS-CUSTOM', ['descuento_mxn' => '5.00']))->assertCreated();

        $audit = AuditLog::query()->where('accion', 'crear_orden')->sole();
        $this->assertSame($this->gerente->id, $audit->payload['autorizado_por_id']);
    }

    #[DataProvider('productosDePrecioLibre')]
    public function test_precio_libre_en_cero_se_rechaza(string $sku): void
    {
        $payload = $this->ordenEspecial($sku);
        $payload['items'][0]['precio_unitario_custom_mxn'] = '0.00';

        $this->crear($this->gerente, $payload)
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'CUSTOM_PRECIO_INVALIDO');

        $this->assertSame(0, Orden::query()->count());
    }

    public function test_replay_con_el_mismo_client_uuid_no_exige_pin(): void
    {
        $payload = $this->ordenEspecial('SYS-CUSTOM');

        $this->crear($this->cajero, [...$payload, 'pin_autorizacion' => '4321'])->assertCreated();
        $this->crear($this->cajero, $payload)->assertOk();

        $this->assertSame(1, Orden::query()->count());
    }

    public function test_sin_turno_abierto_no_se_verifica_el_pin(): void
    {
        TurnoCaja::query()->update(['estado' => EstadoTurnoCaja::Cerrado]);

        $this->crear($this->cajero, $this->ordenEspecial('SYS-CUSTOM', ['pin_autorizacion' => '4321']))
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'TURNO_NO_ABIERTO');

        $this->assertSame(0, AuditLog::query()->where('accion', 'verificar_pin')->count());
    }

    public function test_retiro_igual_al_efectivo_esperado_se_permite_y_un_centavo_mas_no(): void
    {
        // 500.00 de fondo + 100.00 de venta en efectivo; la propina de 20.00 no cuenta.
        OrdenPago::query()->create([
            'orden_id' => $this->ordenEnEstado('COBRADA')->id,
            'metodo_pago_id' => MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail()->id,
            'monto_mxn' => '100.00',
            'monto_recibido_mxn' => '120.00',
            'propina_mxn' => '20.00',
            'usuario_id' => $this->cajero->id,
        ]);

        $response = $this->retirar('600.01', [
            'registrar_como_gasto' => true,
            'gasto_categoria_id' => GastoCategoria::query()->firstOrFail()->id,
            'gasto_tipo_id' => GastoTipo::query()->firstOrFail()->id,
            'periodicidad_id' => Periodicidad::query()->firstOrFail()->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'SALDO_INSUFICIENTE');

        $this->assertStringContainsString('$600.00', (string) $response->getContent());
        $this->assertStringContainsString('propinas', (string) $response->getContent());
        $this->assertSame(0, CajaMovimiento::query()->count());
        $this->assertSame(0, Gasto::query()->count());

        $this->retirar('600.00')->assertCreated();
    }

    public function test_una_entrada_no_esta_limitada_por_el_efectivo_esperado(): void
    {
        $this->retirar('900.00', ['tipo' => 'entrada'])->assertCreated();
    }

    /** @return array<string, array{string, bool}> */
    public static function ordenesQueImpidenCerrar(): array
    {
        return [
            'abierta' => ['ABIERTA', false],
            'en cocina' => ['EN_COCINA', false],
            'abierta, cierre anticipado' => ['ABIERTA', true],
            'en cocina, cierre anticipado' => ['EN_COCINA', true],
        ];
    }

    #[DataProvider('ordenesQueImpidenCerrar')]
    public function test_no_se_cierra_el_turno_con_ordenes_sin_terminar(string $estado, bool $anticipado): void
    {
        $this->ordenEnEstado($estado);

        $this->cerrar(['cierre_anticipado' => $anticipado])
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'ORDENES_ABIERTAS');

        $this->assertSame(EstadoTurnoCaja::Abierto, TurnoCaja::query()->sole()->estado);
    }

    public function test_el_rechazo_de_cierre_lista_los_folios_que_bloquean_con_tope_de_diez(): void
    {
        $folios = [];
        for ($i = 0; $i < 12; $i++) {
            $folios[] = $this->ordenEnEstado($i % 2 === 0 ? 'ABIERTA' : 'EN_COCINA')->folio;
        }

        $mensaje = (string) $this->cerrar()->assertStatus(409)->json('detail');

        foreach (array_slice($folios, 0, 10) as $folio) {
            $this->assertStringContainsString($folio, $mensaje);
        }
        $this->assertStringNotContainsString($folios[10], $mensaje);
        $this->assertStringNotContainsString($folios[11], $mensaje);
        $this->assertStringContainsString('y 2 más', $mensaje);
    }

    public function test_ordenes_pendientes_de_pago_cobradas_o_canceladas_no_impiden_cerrar(): void
    {
        $this->ordenEnEstado('PENDIENTE_PAGO');
        $this->ordenEnEstado('COBRADA');
        $this->ordenEnEstado('CANCELADA');

        $this->cerrar()->assertOk();
    }

    public function test_gasto_pagado_de_caja_no_puede_superar_el_efectivo_esperado(): void
    {
        $this->gastoDeCaja('500.01')
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'SALDO_INSUFICIENTE');

        $this->assertSame(0, Gasto::query()->count());
        $this->assertSame(0, CajaMovimiento::query()->count());

        $this->gastoDeCaja('500.00')->assertCreated();
        $this->assertSame(1, CajaMovimiento::query()->count());
    }

    public function test_crear_orden_bloquea_el_turno_abierto_dentro_de_la_transaccion(): void
    {
        $nivelBase = DB::transactionLevel();
        $consultas = [];
        DB::listen(function ($query) use (&$consultas): void {
            $consultas[] = [$query->sql, DB::transactionLevel()];
        });

        $this->crear($this->cajero, $this->ordenNormal())->assertCreated();

        $bloqueo = null;
        $insercion = null;
        foreach ($consultas as $i => [$sql, $nivel]) {
            // El filtro por estado junto al FOR SHARE es lo que revalida el turno tras esperar al cierre.
            if (str_contains($sql, '"pos"."turnos_caja"') && str_contains($sql, '"estado" = ?') && str_ends_with($sql, 'for share')) {
                $this->assertGreaterThan($nivelBase, $nivel);
                $bloqueo ??= $i;
            }
            if (str_starts_with($sql, 'insert into "pos"."ordenes"')) {
                $insercion ??= $i;
            }
        }

        $this->assertNotNull($bloqueo, 'No se bloqueó el turno con FOR SHARE.');
        $this->assertNotNull($insercion);
        $this->assertLessThan($insercion, $bloqueo);
    }

    private function gastoDeCaja(string $monto): TestResponse
    {
        return $this->actingAs($this->gerente, 'sanctum')->postJson('/api/v1/finanzas/gastos', [
            'fecha' => now('America/Mexico_City')->toDateString(),
            'concepto' => 'Compra de gas',
            'categoria_id' => GastoCategoria::query()->firstOrFail()->id,
            'tipo_gasto_id' => GastoTipo::query()->firstOrFail()->id,
            'periodicidad_id' => Periodicidad::query()->firstOrFail()->id,
            'metodo_pago_id' => MetodoPago::query()->where('codigo', 'EFECTIVO')->firstOrFail()->id,
            'monto_mxn' => $monto,
            'pagado_de_caja' => true,
        ]);
    }

    private function ordenEnEstado(string $codigo): Orden
    {
        return Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'T60-'.Str::random(8),
            'turno_caja_id' => TurnoCaja::query()->sole()->id,
            'canal_venta_id' => CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail()->id,
            'estado_id' => EstadoOrden::query()->where('codigo', $codigo)->firstOrFail()->id,
            'usuario_id' => $this->cajero->id,
            'subtotal_mxn' => '100.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '100.00',
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function retirar(string $monto, array $extra = []): TestResponse
    {
        return $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/caja/turnos/'.TurnoCaja::query()->sole()->id.'/movimientos', [
                'tipo' => 'retiro',
                'concepto' => 'Retiro de prueba',
                'monto_mxn' => $monto,
                ...$extra,
            ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function cerrar(array $extra = []): TestResponse
    {
        return $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/caja/turnos/'.TurnoCaja::query()->sole()->id.'/cierre', [
                'efectivo_contado_cierre_mxn' => '500.00',
                ...$extra,
            ]);
    }

    /** @param  array<string, mixed>  $payload */
    private function crear(Usuario $usuario, array $payload): TestResponse
    {
        return $this->actingAs($usuario, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->postJson('/api/v1/pos/ordenes', $payload);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function ordenEspecial(string $sku, array $extra = []): array
    {
        return $this->orden([
            'producto_id' => Producto::query()->where('sku', $sku)->firstOrFail()->id,
            'cantidad' => 1,
            'nombre_custom' => 'Encargo',
            'precio_unitario_custom_mxn' => '30.00',
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function ordenNormal(array $extra = []): array
    {
        return $this->orden([
            'producto_id' => Producto::query()->where('nombre', 'Molote de Picadillo')->firstOrFail()->id,
            'cantidad' => 1,
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function orden(array $item, array $extra): array
    {
        return [
            'client_uuid' => (string) Str::uuid(),
            'canal_venta_id' => CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail()->id,
            'items' => [$item],
            ...$extra,
        ];
    }
}
