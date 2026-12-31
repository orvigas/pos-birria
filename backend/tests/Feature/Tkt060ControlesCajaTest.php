<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
