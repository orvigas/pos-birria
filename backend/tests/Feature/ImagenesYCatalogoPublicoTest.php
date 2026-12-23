<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Imagen;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ImagenesYCatalogoPublicoTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $gerente;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public', ['url' => '/media']);
        $this->seed(DatabaseSeeder::class);
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->gerente = Usuario::factory()->create(['activo' => true]);
        $this->gerente->assignRole('gerente');
    }

    public function test_galeria_producto_mantiene_unica_principal_y_promueve_al_borrar(): void
    {
        $producto = Producto::query()->where('nombre', 'Orden de 3 Quesabirrias')->firstOrFail();
        DB::table('catalogo.producto_imagenes')->where('producto_id', $producto->id)->delete();

        // 1. Primera imagen queda automáticamente como principal
        $img1 = $this->fakePng('qsa1.png');
        $res1 = $this->actingAs($this->gerente, 'sanctum')
            ->post("/api/v1/catalogo/productos/{$producto->id}/imagenes", [
                'archivo' => $img1,
                'texto_alternativo' => 'Quesabirria dorada',
            ]);

        $res1->assertCreated()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.es_principal', true);

        $img1Id = (int) $res1->json('data.0.id');

        // 2. Segunda imagen marcada como principal reemplaza la anterior
        $img2 = $this->fakePng('qsa2.png');
        $res2 = $this->actingAs($this->gerente, 'sanctum')
            ->post("/api/v1/catalogo/productos/{$producto->id}/imagenes", [
                'archivo' => $img2,
                'es_principal' => true,
            ]);

        $res2->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.es_principal', true)
            ->assertJsonPath('data.1.es_principal', false);

        $img2Id = (int) $res2->json('data.0.id');
        $this->assertNotSame($img1Id, $img2Id);

        // 3. Soft-delete de la imagen principal debe desvincular y promover img1 a principal
        $this->actingAs($this->gerente, 'sanctum')
            ->deleteJson("/api/v1/catalogo/imagenes/{$img2Id}")
            ->assertNoContent();

        $this->assertSoftDeleted('catalogo.imagenes', ['id' => $img2Id], null, 'eliminado_en');

        $galeria = $this->actingAs($this->gerente, 'sanctum')
            ->getJson("/api/v1/catalogo/productos/{$producto->id}/imagenes")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $img1Id)
            ->assertJsonPath('data.0.es_principal', true);

        $this->assertNotNull(Imagen::query()->find($img1Id));
        $this->assertStringContainsString('/media/productos/', (string) $galeria->json('data.0.url'));
    }

    public function test_endpoint_publico_devuelve_menus_promociones_galeria_weak_etag_304_y_excluye_sys_custom(): void
    {
        $producto = Producto::query()->where('nombre', 'Orden de 3 Quesabirrias')->firstOrFail();
        $producto->update(['descripcion' => 'Tres quesabirrias doradas al comal con queso fundido.']);

        $this->actingAs($this->gerente, 'sanctum')
            ->post("/api/v1/catalogo/productos/{$producto->id}/imagenes", [
                'archivo' => $this->fakePng('qsa-hero.png'),
            ])
            ->assertCreated();

        // Petición pública SIN autenticación
        $first = $this->getJson('/api/v1/publico/catalogo');
        $first->assertOk()
            ->assertHeader('ETag')
            ->assertJsonStructure([
                'data' => [
                    'menus' => [
                        '*' => ['id', 'nombre', 'horarios', 'productos'],
                    ],
                    'promociones',
                ],
            ]);

        $body = (string) $first->getContent();
        $this->assertStringNotContainsString('SYS-CUSTOM', $body);
        $this->assertStringContainsString('Tres quesabirrias doradas al comal', $body);
        $this->assertGreaterThan(0, count((array) $first->json('data.promociones')));

        $etag = (string) $first->headers->get('ETag');
        $this->assertStringStartsWith('W/"pub-', $etag);

        $this->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/publico/catalogo')
            ->assertStatus(304);
    }

    private function fakePng(string $name): UploadedFile
    {
        $png = (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);

        return UploadedFile::fake()->createWithContent($name, $png);
    }
}
