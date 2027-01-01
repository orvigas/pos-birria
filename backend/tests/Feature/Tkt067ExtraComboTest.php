<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class Tkt067ExtraComboTest extends TestCase
{
    use RefreshDatabase;

    private const ANTOJO = 25;

    private const GRUPO_MOLOTES = 1;

    private const GRUPO_TRIPLETA = 3;

    private const GRUPO_BEBIDA = 2;

    private const QUESO = 12;

    private const BIRRIA = 17;

    private const COMBINADO = 18;

    private const AGUA = 19;

    private const REFRESCO = 21;

    private Usuario $cajero;

    private Usuario $admin;

    private Terminal $terminal;

    private CanalVenta $canal;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $this->canal = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();

        $this->cajero = Usuario::factory()->create(['activo' => true]);
        $this->cajero->assignRole('cajero');
        $this->admin = Usuario::factory()->create(['activo' => true]);
        $this->admin->assignRole('administrador');

        TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => Horario::query()->firstOrFail()->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);
    }

    /** @return array<string, array{string, string}> */
    public static function preciosDeMolote(): array
    {
        return [
            'más barato que el incluido, sin descuento' => ['28.00', '80.00'],
            'igual al incluido' => ['30.00', '80.00'],
            'cinco pesos más' => ['35.00', '90.00'],
            'producto nuevo de 36' => ['36.00', '92.00'],
        ];
    }

    #[DataProvider('preciosDeMolote')]
    public function test_cobra_la_diferencia_contra_el_precio_incluido(string $precio, string $total): void
    {
        Producto::query()->whereKey(self::BIRRIA)->update(['precio_base_mxn' => $precio]);

        $this->ordenar([self::BIRRIA, self::BIRRIA])->assertCreated()->assertJsonPath('data.total_mxn', $total);
    }

    public function test_los_datos_semilla_cobran_birria_y_combinado_y_conservan_el_extra_manual_de_bebida(): void
    {
        $this->ordenar([self::BIRRIA, self::COMBINADO], self::REFRESCO)
            ->assertCreated()
            ->assertJsonPath('data.total_mxn', '98.00');
    }

    public function test_un_molote_desactivado_no_se_ofrece_ni_se_acepta_en_el_combo(): void
    {
        Producto::query()->whereKey(self::BIRRIA)->update(['activo' => false]);

        $this->ordenar([self::BIRRIA, self::QUESO])->assertStatus(422);
        $this->assertNull($this->extraEnSync(self::BIRRIA));
    }

    public function test_sync_publico_y_detalle_entregan_el_extra_calculado(): void
    {
        $this->assertSame('5.00', $this->extraEnSync(self::BIRRIA));

        $publico = collect($this->getJson('/api/v1/publico/catalogo')->assertOk()->json('data.menus'))
            ->flatMap(static fn (array $m): array => $m['productos'])
            ->firstWhere('id', self::ANTOJO);
        $extraPublico = collect($publico['combo_grupos'][0]['opciones'])->firstWhere('nombre', 'Molote de Birria');
        $this->assertSame('5.00', $extraPublico['precio_extra_mxn']);

        $detalle = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/catalogo/productos/'.self::ANTOJO)->assertOk();
        $birria = collect($detalle->json('data.combo_grupos.0.opciones'))->firstWhere('producto_id', self::BIRRIA);
        $this->assertSame('5.00', $birria['precio_extra_mxn']);
    }

    public function test_cambiar_el_precio_incluido_cambia_el_extra_de_inmediato_y_queda_auditado(): void
    {
        $this->assertSame('5.00', $this->extraEnSync(self::BIRRIA));

        $this->actingAs($this->admin, 'sanctum')
            ->patchJson('/api/v1/catalogo/combo-grupos/'.self::GRUPO_MOLOTES, ['precio_incluido_mxn' => '32.00'])
            ->assertOk();

        $this->assertSame('3.00', $this->extraEnSync(self::BIRRIA));
        $this->assertTrue(AuditLog::query()->where('accion', 'editar_precio_incluido_combo')->exists());
    }

    public function test_solo_quien_gestiona_el_catalogo_ve_y_cambia_los_combos(): void
    {
        $this->actingAs($this->cajero, 'sanctum')->getJson('/api/v1/catalogo/combos')->assertForbidden();
        $this->actingAs($this->cajero, 'sanctum')
            ->patchJson('/api/v1/catalogo/combo-grupos/'.self::GRUPO_MOLOTES, ['precio_incluido_mxn' => '0'])
            ->assertForbidden();

        $combos = $this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/catalogo/combos')->assertOk()->json('data');
        $grupo = collect($combos)->firstWhere('id', self::ANTOJO)['grupos'][0];
        $this->assertSame('30.00', $grupo['precio_incluido_mxn']);
        $this->assertContains(self::BIRRIA, $grupo['producto_ids']);
    }

    public function test_un_producto_nuevo_entra_a_los_combos_marcados_y_cobra_su_extra(): void
    {
        $id = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/catalogo/productos', [
                'nombre' => 'Molote de Camarón',
                'precio_base_mxn' => '36.00',
                'combo_grupo_ids' => [self::GRUPO_MOLOTES, self::GRUPO_TRIPLETA],
            ])
            ->assertCreated()
            ->assertJsonPath('data.combo_grupo_ids', [self::GRUPO_MOLOTES, self::GRUPO_TRIPLETA])
            ->json('data.id');

        $this->assertSame('6.00', $this->extraEnSync($id));
        $this->ordenar([$id, self::QUESO])->assertCreated()->assertJsonPath('data.total_mxn', '86.00');
    }

    public function test_desmarcar_saca_el_producto_y_no_tocar_la_casilla_conserva_el_extra_manual(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/catalogo/productos/'.self::REFRESCO, ['combo_grupo_ids' => [self::GRUPO_BEBIDA]])
            ->assertOk();
        $this->assertSame('8.00', $this->extraEnSync(self::REFRESCO));

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/catalogo/productos/'.self::BIRRIA, ['nombre' => 'Molote de Birria'])
            ->assertOk();
        $this->assertSame('5.00', $this->extraEnSync(self::BIRRIA));

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/catalogo/productos/'.self::BIRRIA, ['combo_grupo_ids' => []])
            ->assertOk();
        $this->assertNull($this->extraEnSync(self::BIRRIA));
    }

    public function test_cambiar_precio_o_desactivar_un_molote_marca_sus_combos_como_actualizados(): void
    {
        DB::table('catalogo.productos')->where('id', self::ANTOJO)->update(['actualizado_en' => '2020-01-01 00:00:00+00']);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/catalogo/productos/'.self::BIRRIA, ['precio_base_mxn' => '36.00'])
            ->assertOk();

        $this->assertTrue(Producto::query()->findOrFail(self::ANTOJO)->actualizado_en->isAfter('2021-01-01'));
    }

    public function test_un_combo_no_puede_ser_opcion_de_otro_combo(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson('/api/v1/catalogo/productos/'.self::ANTOJO, ['combo_grupo_ids' => [self::GRUPO_TRIPLETA]])
            ->assertStatus(422);
    }

    public function test_la_migracion_agrega_la_columna_y_el_precio_incluido_a_una_base_existente(): void
    {
        DB::statement('ALTER TABLE catalogo.combo_grupos DROP COLUMN precio_incluido_mxn');

        $migracion = require database_path('migrations/2027_01_01_000000_esquema_consolidado.php');
        $migracion->up();
        $migracion->up();

        $this->assertSame(
            [self::GRUPO_MOLOTES => '30.00', self::GRUPO_BEBIDA => null, self::GRUPO_TRIPLETA => '30.00'],
            DB::table('catalogo.combo_grupos')->orderBy('id')->pluck('precio_incluido_mxn', 'id')->all(),
        );
    }

    /** @param  array{int, int}  $molotes */
    private function ordenar(array $molotes, int $bebida = self::AGUA): TestResponse
    {
        $uuid = (string) Str::uuid();

        return $this->actingAs($this->cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->withHeader('Idempotency-Key', $uuid)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => $uuid,
                'canal_venta_id' => $this->canal->id,
                'items' => [[
                    'producto_id' => self::ANTOJO,
                    'cantidad' => 1,
                    'opciones_combo' => [
                        ['grupo_id' => self::GRUPO_MOLOTES, 'producto_id' => $molotes[0]],
                        ['grupo_id' => self::GRUPO_MOLOTES, 'producto_id' => $molotes[1]],
                        ['grupo_id' => self::GRUPO_BEBIDA, 'producto_id' => $bebida],
                    ],
                ]],
            ]);
    }

    private function extraEnSync(int $productoId): ?string
    {
        $combo = collect($this->actingAs($this->admin, 'sanctum')->getJson('/api/v1/catalogo/sync')->assertOk()->json('data.productos'))
            ->firstWhere('id', self::ANTOJO);

        return collect($combo['combo_grupos'])
            ->flatMap(static fn (array $g): array => $g['opciones'])
            ->firstWhere('producto_id', $productoId)['precio_extra_mxn'] ?? null;
    }
}
