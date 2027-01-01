<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Services\WhatsAppUpsellService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class Tkt051MenuEngineeringUpsellTest extends TestCase
{
    use RefreshDatabase;

    public function test_combo_25_cobra_extra_de_8_por_refresco_y_mantiene_cero_en_agua_y_cafe(): void
    {
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $antojo = Producto::query()
            ->with('gruposCombo.opciones')
            ->findOrFail(25);

        $grupoBebidas = $antojo->gruposCombo
            ->first(static fn ($g): bool => str_contains((string) $g->nombre, 'Bebida'));
        $this->assertNotNull($grupoBebidas);

        $refresco = $grupoBebidas->opciones->firstWhere('id', 21);
        $aguaMedia = $grupoBebidas->opciones->firstWhere('id', 19);
        $cafe = $grupoBebidas->opciones->firstWhere('id', 22);

        $this->assertNotNull($refresco);
        $this->assertNotNull($aguaMedia);
        $this->assertNotNull($cafe);

        $this->assertSame('8.00', (string) $refresco->getRelation('pivot')->getAttribute('precio_extra_mxn'));
        $this->assertSame('0.00', (string) $aguaMedia->getRelation('pivot')->getAttribute('precio_extra_mxn'));
        $this->assertSame('0.00', (string) $cafe->getRelation('pivot')->getAttribute('precio_extra_mxn'));
    }

    public function test_upsell_sugiere_agua_1_litro_para_duo_birriero_y_tripleta_molotera_salvo_que_ya_lleve_bebida(): void
    {
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $service = app(WhatsAppUpsellService::class);

        $catalog = [
            [
                'num' => 1,
                'producto_id' => 19,
                'menu_id' => 1,
                'nombre' => 'Agua Fresca 1/2 Litro',
                'precio_mxn' => '25.00',
                'es_combo' => false,
                'categoria' => 'Bebidas',
            ],
            [
                'num' => 2,
                'producto_id' => 20,
                'menu_id' => 1,
                'nombre' => 'Agua Fresca 1 Litro',
                'precio_mxn' => '45.00',
                'es_combo' => false,
                'categoria' => 'Bebidas',
            ],
            [
                'num' => 3,
                'producto_id' => 21,
                'menu_id' => 1,
                'nombre' => 'Refresco',
                'precio_mxn' => '30.00',
                'es_combo' => false,
                'categoria' => 'Bebidas',
            ],
        ];

        // 1. Dúo Birriero (#24) sin bebida -> sugiere Agua Fresca 1 Litro (#20) con prioridad 5 (< 10)
        $ofertaDuo = $service->ofrecer(
            (string) Str::uuid(),
            [['producto_id' => 24, 'opciones_combo' => []]],
            $catalog,
        );
        $this->assertNotNull($ofertaDuo);
        $this->assertSame(20, $ofertaDuo['item']['producto_id']);
        $this->assertSame(
            '¿Acompañas tu Dúo Birriero con 1 litro de agua fresca bien fría por $45?',
            $ofertaDuo['mensaje'],
        );

        // 2. Dúo Birriero (#24) con bebida en carrito -> no sugiere agua
        $ofertaDuoConBebida = $service->ofrecer(
            (string) Str::uuid(),
            [
                ['producto_id' => 24, 'opciones_combo' => []],
                ['producto_id' => 21, 'opciones_combo' => []],
            ],
            $catalog,
        );
        $this->assertNull($ofertaDuoConBebida);

        // 3. Tripleta Molotera (#26) con 3 molotes y sin bebida -> sugiere Agua Fresca 1 Litro (#20)
        $ofertaTripleta = $service->ofrecer(
            (string) Str::uuid(),
            [[
                'producto_id' => 26,
                'opciones_combo' => [
                    ['producto_id' => 10],
                    ['producto_id' => 11],
                    ['producto_id' => 12],
                ],
            ]],
            $catalog,
        );
        $this->assertNotNull($ofertaTripleta);
        $this->assertSame(20, $ofertaTripleta['item']['producto_id']);
        $this->assertSame(
            '¿Le sumamos 1 litro de agua fresca recién hecha a tu Tripleta por $45?',
            $ofertaTripleta['mensaje'],
        );

        // 4. Tripleta Molotera (#26) con bebida en carrito -> no sugiere agua
        $ofertaTripletaConBebida = $service->ofrecer(
            (string) Str::uuid(),
            [
                [
                    'producto_id' => 26,
                    'opciones_combo' => [
                        ['producto_id' => 10],
                        ['producto_id' => 11],
                        ['producto_id' => 12],
                    ],
                ],
                ['producto_id' => 19, 'opciones_combo' => []],
            ],
            $catalog,
        );
        $this->assertNull($ofertaTripletaConBebida);
    }

    public function test_orden_api_con_combo_25_cobra_88_con_refresco_y_80_con_agua_media(): void
    {
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $horario = Horario::query()->firstOrFail();
        $canal = CanalVenta::query()->where('codigo', 'PARA_LLEVAR')->firstOrFail();

        $cajero = Usuario::factory()->create(['activo' => true]);
        $cajero->assignRole('cajero');

        TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        $combo = Producto::query()->with('gruposCombo')->findOrFail(25);
        $grupoMolotes = $combo->gruposCombo->firstWhere('nombre', 'Elige 2 Molotes');
        $grupoBebida = $combo->gruposCombo->first(static fn ($g): bool => str_contains((string) $g->nombre, 'Bebida'));
        $this->assertNotNull($grupoMolotes);
        $this->assertNotNull($grupoBebida);

        // 1. Combo #25 + Refresco (#21) => $80.00 + $8.00 = $88.00
        $uuidRefresco = (string) Str::uuid();
        $this->actingAs($cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->withHeader('Idempotency-Key', $uuidRefresco)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => $uuidRefresco,
                'canal_venta_id' => $canal->id,
                'referencia_cliente' => 'Prueba Refresco',
                'items' => [[
                    'producto_id' => 25,
                    'cantidad' => 1,
                    'opciones_combo' => [
                        ['grupo_id' => $grupoMolotes->id, 'producto_id' => 10],
                        ['grupo_id' => $grupoMolotes->id, 'producto_id' => 11],
                        ['grupo_id' => $grupoBebida->id, 'producto_id' => 21],
                    ],
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_mxn', '88.00');

        // 2. Combo #25 + Agua Fresca 1/2 Litro (#19) => $80.00 + $0.00 = $80.00
        $uuidAgua = (string) Str::uuid();
        $this->actingAs($cajero, 'sanctum')
            ->withHeader('X-Terminal-ID', (string) $terminal->id)
            ->withHeader('Idempotency-Key', $uuidAgua)
            ->postJson('/api/v1/pos/ordenes', [
                'client_uuid' => $uuidAgua,
                'canal_venta_id' => $canal->id,
                'referencia_cliente' => 'Prueba Agua',
                'items' => [[
                    'producto_id' => 25,
                    'cantidad' => 1,
                    'opciones_combo' => [
                        ['grupo_id' => $grupoMolotes->id, 'producto_id' => 10],
                        ['grupo_id' => $grupoMolotes->id, 'producto_id' => 11],
                        ['grupo_id' => $grupoBebida->id, 'producto_id' => 19],
                    ],
                ]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.total_mxn', '80.00');
    }
}
