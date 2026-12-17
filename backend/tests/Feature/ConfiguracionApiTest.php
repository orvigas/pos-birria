<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Models\ConfiguracionSeccion;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\ConfiguracionBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConfiguracionApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(ConfiguracionBaseSeeder::class);
        Cache::flush();
    }

    public function test_seeder_no_sobrescribe_valores_editados_en_produccion(): void
    {
        $param = ConfiguracionParametro::query()->where('llave', 'negocio.nombre')->firstOrFail();
        $param->update(['valor' => 'Birriería Personalizada']);

        // Re-ejecutar seeder como sucede en deploy.sh
        $this->seed(ConfiguracionBaseSeeder::class);

        $this->assertSame('Birriería Personalizada', $param->fresh()?->valor);
    }

    public function test_bloques_dinamicos_omiten_secciones_vacias_y_lote_valida_tipos(): void
    {
        $admin = Usuario::factory()->create();
        $admin->assignRole('administrador');

        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');

        // Cajero recibe 403
        Sanctum::actingAs($cajero);
        $this->getJson('/api/v1/configuracion/bloques')->assertForbidden();

        // Admin crea una sección vacía -> NO debe aparecer en /bloques hasta tener al menos 1 parámetro
        Sanctum::actingAs($admin);
        $nuevaSec = $this->postJson('/api/v1/configuracion/secciones', [
            'codigo' => 'seccion_vacia_test',
            'nombre' => 'Sección Vacía',
            'orden_display' => 99,
        ])->assertCreated()->json('data');

        $bloques = $this->getJson('/api/v1/configuracion/bloques')
            ->assertOk()
            ->json('data');

        $codigos = array_column($bloques, 'codigo');
        $this->assertContains('negocio', $codigos);
        $this->assertContains('pagos_bancarios', $codigos);
        $this->assertNotContains('seccion_vacia_test', $codigos);

        // Agregar parámetro a la sección -> ahora SÍ aparece en /bloques
        $this->postJson('/api/v1/configuracion/parametros', [
            'seccion_id' => $nuevaSec['id'],
            'llave' => 'test.activo',
            'etiqueta' => 'Flag de prueba',
            'tipo' => 'boolean',
            'valor' => 'true',
        ])->assertCreated();

        $bloquesDespues = $this->getJson('/api/v1/configuracion/bloques')->assertOk()->json('data');
        $this->assertContains('seccion_vacia_test', array_column($bloquesDespues, 'codigo'));

        // Validación estricta de tipo en lote (boolean inválido -> 422)
        $this->putJson('/api/v1/configuracion/parametros/lote', [
            'parametros' => [
                ['llave' => 'bot.envios_activos', 'valor' => 'tal_vez'],
            ],
        ])->assertStatus(422);

        // Actualización válida en lote -> invalida caché pública
        $this->putJson('/api/v1/configuracion/parametros/lote', [
            'parametros' => [
                ['llave' => 'bot.envios_activos', 'valor' => 'false'],
                ['llave' => 'pagos.banco', 'valor' => 'BBVA'],
                ['llave' => 'pagos.clabe', 'valor' => '012345678901234567'],
            ],
        ])->assertOk()->assertJsonPath('data.actualizados', 3);

        // Endpoint público expone solo es_publico=true (NUNCA datos bancarios ni internos)
        $pub = $this->getJson('/api/v1/publico/configuracion')->assertOk();
        $pubData = $pub->json('data');
        $this->assertSame('false', $pubData['bot.envios_activos'] ?? null);
        $this->assertArrayNotHasKey('pagos.clabe', $pubData);

        // Protección: no permite eliminar sección con parámetros
        $sec = ConfiguracionSeccion::query()->where('codigo', 'seccion_vacia_test')->firstOrFail();
        $this->deleteJson("/api/v1/configuracion/secciones/{$sec->id}")->assertStatus(409);
    }
}
