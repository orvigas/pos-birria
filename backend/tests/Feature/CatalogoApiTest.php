<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\BirriaCatalogoSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CatalogoApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $cajero;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(BirriaCatalogoSeeder::class);

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');
    }

    public function test_catalogo_sync_devuelve_snapshot_completo_con_weak_etag_y_304(): void
    {
        $this->actingAs($this->cajero, 'sanctum');

        $primera = $this->getJson('/api/v1/catalogo/sync');
        $primera->assertOk()
            ->assertHeader('Vary', 'Authorization, Accept')
            ->assertJsonPath('data.mode', 'full')
            ->assertJsonStructure([
                'data' => [
                    'mode',
                    'sync_version',
                    'synced_at',
                    'horarios',
                    'menus',
                    'categorias',
                    'productos',
                    'modificadores',
                ],
            ]);

        $etag = $primera->headers->get('ETag');
        $this->assertIsString($etag);
        $this->assertStringStartsWith('W/"', $etag);

        // Validar que el snapshot incluye orden_display en menús y combos fijos/grupos elegibles
        /** @var list<array<string, mixed>> $menus */
        $menus = $primera->json('data.menus');
        $this->assertNotEmpty($menus);
        $this->assertArrayHasKey('orden_display', $menus[0]);

        /** @var list<array<string, mixed>> $productos */
        $productos = $primera->json('data.productos');
        $comboSemana = collect($productos)->firstWhere('nombre', 'Antojo Entre Semana: 2 Molotes + Bebida');
        $this->assertNotNull($comboSemana);
        $this->assertCount(2, $comboSemana['combo_grupos']);

        // 304 Not Modified con If-None-Match
        $this->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/catalogo/sync')
            ->assertNotModified();

        // Bump de versión invalida ETag y responde 200
        CatalogoCacheVersion::bump();
        $nueva = $this->withHeader('If-None-Match', $etag)->getJson('/api/v1/catalogo/sync');
        $nueva->assertOk();
        $this->assertNotSame($etag, $nueva->headers->get('ETag'));
    }

    public function test_catalogo_sync_delta_por_since_incluye_cambios_y_eliminados_logicamente(): void
    {
        $this->actingAs($this->cajero, 'sanctum');

        $corte = now()->addSecond();
        $this->travelTo($corte->addSeconds(2));

        $nuevo = Producto::factory()->create(['nombre' => 'Taco Delta Nuevo', 'precio_base_mxn' => '36.00']);
        $eliminado = Producto::query()->where('nombre', 'Refresco')->firstOrFail();
        $eliminado->delete();

        $delta = $this->getJson('/api/v1/catalogo/sync?since='.urlencode($corte->subSecond()->toIso8601String()));
        $delta->assertOk()
            ->assertJsonPath('data.mode', 'delta');

        $nombresActualizados = collect($delta->json('data.productos'))->pluck('nombre')->all();
        $this->assertContains($nuevo->nombre, $nombresActualizados);
        $this->assertContains($eliminado->id, $delta->json('data.eliminados.productos'));
    }

    public function test_listado_paginado_y_detalle_de_productos_con_filtros_y_links(): void
    {
        $this->actingAs($this->cajero, 'sanctum');

        $bebidas = $this->getJson('/api/v1/catalogo/productos?categoria=Bebidas&per_page=2');
        $bebidas->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'next'], 'meta' => ['total', 'per_page']]);
        $this->assertNotEmpty($bebidas->headers->get('Link'));

        $combos = $this->getJson('/api/v1/catalogo/productos?tipo=combo');
        $combos->assertOk();
        $this->assertGreaterThanOrEqual(4, $combos->json('meta.total'));

        $comboId = (int) $combos->json('data.0.id');
        $this->getJson("/api/v1/catalogo/productos/{$comboId}")
            ->assertOk()
            ->assertJsonPath('data.id', $comboId)
            ->assertJsonPath('data.links.self', route('api.v1.catalogo.productos.show', ['producto' => $comboId]));
    }

    public function test_usuario_sin_permiso_catalogo_ver_recibe_403_rfc_9457(): void
    {
        $sinPermiso = Usuario::factory()->create();
        $this->actingAs($sinPermiso, 'sanctum');

        $this->getJson('/api/v1/catalogo/sync')
            ->assertForbidden()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('error_code', 'PERMISO_DENEGADO');
    }
}
