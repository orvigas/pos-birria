<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FacebookIntegracionApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Cache::flush();

        config([
            'facebook.graph_version' => 'v26.0',
            'facebook.page_id' => '',
            'facebook.page_token' => '',
            'facebook.cache_ttl_sec' => 1200,
            'facebook.stale_ttl_sec' => 86400,
        ]);
    }

    public function test_feed_publico_sin_credenciales_retorna_vacio_sin_llamar_a_meta(): void
    {
        Http::fake();

        $response = $this->getJson('/api/v1/publico/facebook-feed');

        $response->assertOk()
            ->assertJsonPath('data.configurado', false)
            ->assertJsonPath('data.posts', [])
            ->assertJsonPath('data.origen', 'sin_configurar');

        $cacheControl = (string) $response->headers->get('Cache-Control');
        $this->assertStringContainsString('public', $cacheControl);
        $this->assertStringContainsString('max-age=120', $cacheControl);

        Http::assertNothingSent();
    }

    public function test_feed_publico_parsea_posts_cachea_en_segunda_llamada_y_soporta_etag_304(): void
    {
        config([
            'facebook.page_id' => '123456789',
            'facebook.page_token' => 'EAA_TEST_TOKEN',
        ]);

        Http::fake([
            'https://graph.facebook.com/v26.0/123456789/posts*' => Http::response([
                'data' => [
                    [
                        'id' => '123456789_101',
                        'message' => 'Hoy hay quesabirrias doradas al comal.',
                        'created_time' => '2026-12-28T15:00:00+0000',
                        'permalink_url' => 'https://www.facebook.com/birriaelmuneco/posts/101',
                        'full_picture' => 'https://scontent.fbcdn.net/v/foto1.jpg',
                    ],
                    [
                        'id' => '123456789_102',
                        'message' => '',
                        'full_picture' => 'http://insegura.example/foto.jpg',
                    ],
                    [
                        'id' => '123456789_103',
                        'message' => 'Promo Dúo Birriero todo el fin de semana.',
                        'created_time' => '2026-12-27T18:30:00+0000',
                        'permalink_url' => 'javascript:alert(1)',
                        'full_picture' => 'javascript:alert(2)',
                    ],
                ],
            ], 200),
        ]);

        $primera = $this->getJson('/api/v1/publico/facebook-feed');
        $primera->assertOk()
            ->assertJsonPath('data.configurado', true)
            ->assertJsonPath('data.origen', 'meta')
            ->assertJsonCount(2, 'data.posts')
            ->assertJsonPath('data.posts.0.id', '123456789_101')
            ->assertJsonPath('data.posts.0.imagen_url', 'https://scontent.fbcdn.net/v/foto1.jpg')
            ->assertJsonPath('data.posts.1.id', '123456789_103')
            ->assertJsonPath('data.posts.1.permalink_url', 'https://www.facebook.com/123456789_103')
            ->assertJsonPath('data.posts.1.imagen_url', null);

        $etag = (string) $primera->headers->get('ETag');
        $this->assertNotSame('', $etag);

        // Segunda llamada usa caché fresca (1 sola petición HTTP total)
        $segunda = $this->getJson('/api/v1/publico/facebook-feed');
        $segunda->assertOk()->assertJsonCount(2, 'data.posts');

        Http::assertSentCount(1);

        // Petición condicional con ETag retorna 304 Not Modified
        $this->withHeaders(['If-None-Match' => $etag])
            ->get('/api/v1/publico/facebook-feed')
            ->assertStatus(304);
    }

    public function test_feed_publico_usa_respaldo_stale_cuando_meta_falla_con_500(): void
    {
        config([
            'facebook.page_id' => '987654321',
            'facebook.page_token' => 'EAA_TEST_TOKEN',
        ]);

        Http::fake([
            'https://graph.facebook.com/v26.0/987654321/posts*' => Http::sequence()
                ->push([
                    'data' => [
                        [
                            'id' => '987654321_1',
                            'message' => 'Post guardado en stale.',
                            'created_time' => '2026-12-28T12:00:00+0000',
                            'permalink_url' => 'https://www.facebook.com/birriaelmuneco/posts/1',
                            'full_picture' => 'https://scontent.fbcdn.net/v/stale.jpg',
                        ],
                    ],
                ], 200)
                ->push(['error' => ['message' => 'Internal Meta error']], 500),
        ]);

        // Primera llamada llena caché fresca y stale
        $this->getJson('/api/v1/publico/facebook-feed')
            ->assertOk()
            ->assertJsonPath('data.origen', 'meta');

        // Simulamos expiración únicamente de caché fresca
        Cache::forget('facebook:feed:987654321:6');

        // Meta devuelve 500 -> debe responder 200 con respaldo stale
        $this->getJson('/api/v1/publico/facebook-feed')
            ->assertOk()
            ->assertJsonPath('data.configurado', true)
            ->assertJsonPath('data.origen', 'stale')
            ->assertJsonCount(1, 'data.posts')
            ->assertJsonPath('data.posts.0.mensaje', 'Post guardado en stale.');
    }

    public function test_configuracion_valida_esquema_https_en_facebook_url_e_instagram_url(): void
    {
        $admin = Usuario::factory()->create();
        $admin->assignRole('administrador');
        Sanctum::actingAs($admin);

        // Rechaza http://
        $this->putJson('/api/v1/configuracion/parametros/lote', [
            'parametros' => [
                ['llave' => 'negocio.facebook_url', 'valor' => 'http://www.facebook.com/birriaelmuneco'],
            ],
        ])->assertStatus(422);

        // Rechaza javascript:
        $this->putJson('/api/v1/configuracion/parametros/lote', [
            'parametros' => [
                ['llave' => 'negocio.instagram_url', 'valor' => 'javascript:alert(1)'],
            ],
        ])->assertStatus(422);

        // Acepta https:// válidos y los expone en configuración pública
        $this->putJson('/api/v1/configuracion/parametros/lote', [
            'parametros' => [
                ['llave' => 'negocio.facebook_url', 'valor' => 'https://www.facebook.com/birriaelmuneco'],
                ['llave' => 'negocio.instagram_url', 'valor' => 'https://www.instagram.com/birriaelmuneco'],
            ],
        ])->assertOk()->assertJsonPath('data.actualizados', 2);

        /** @var array<string, string> $pubData */
        $pubData = $this->getJson('/api/v1/publico/configuracion')->assertOk()->json('data');
        $this->assertSame('https://www.facebook.com/birriaelmuneco', $pubData['negocio.facebook_url'] ?? null);
        $this->assertSame('https://www.instagram.com/birriaelmuneco', $pubData['negocio.instagram_url'] ?? null);
    }

    public function test_publicar_en_facebook_texto_y_foto_limpia_cache_y_audita(): void
    {
        config([
            'facebook.page_id' => '555000',
            'facebook.page_token' => 'EAA_SECRET_TOKEN',
        ]);

        Cache::put('facebook:feed:555000:6', ['configurado' => true, 'posts' => []], 1200);

        Http::fake([
            'https://graph.facebook.com/v26.0/555000/feed' => Http::response([
                'id' => '555000_201',
            ], 200),
            'https://graph.facebook.com/v26.0/555000/photos' => Http::response([
                'id' => '999888',
                'post_id' => '555000_202',
            ], 200),
        ]);

        $gerente = Usuario::factory()->create();
        $gerente->assignRole('gerente');
        Sanctum::actingAs($gerente);

        // Estado configurado
        $this->getJson('/api/v1/admin/facebook/estado')
            ->assertOk()
            ->assertJsonPath('data.configurado', true);

        // 1. Publicación solo texto -> POST /{page-id}/feed
        $this->postJson('/api/v1/admin/facebook/publicar', [
            'mensaje' => 'Hoy abrimos desde las 8:00 AM con birria calientita.',
        ])->assertCreated()
            ->assertJsonPath('data.id', '555000_201')
            ->assertJsonPath('data.con_imagen', false)
            ->assertJsonPath('data.permalink_url', 'https://www.facebook.com/555000_201');

        $this->assertNull(Cache::get('facebook:feed:555000:6'));

        // 2. Publicación con foto -> POST /{page-id}/photos
        $this->postJson('/api/v1/admin/facebook/publicar', [
            'mensaje' => 'Prueba nuestro Dúo Birriero por $150 MXN.',
            'imagen_url' => 'https://birriaelmuneco.com/media/duo-birriero.webp',
        ])->assertCreated()
            ->assertJsonPath('data.id', '555000_202')
            ->assertJsonPath('data.con_imagen', true)
            ->assertJsonPath('data.permalink_url', 'https://www.facebook.com/555000_202');

        Http::assertSent(static fn (HttpClientRequest $req): bool => $req->url() === 'https://graph.facebook.com/v26.0/555000/feed'
            && $req['message'] === 'Hoy abrimos desde las 8:00 AM con birria calientita.');

        Http::assertSent(static fn (HttpClientRequest $req): bool => $req->url() === 'https://graph.facebook.com/v26.0/555000/photos'
            && $req['url'] === 'https://birriaelmuneco.com/media/duo-birriero.webp'
            && $req['caption'] === 'Prueba nuestro Dúo Birriero por $150 MXN.');

        $this->assertSame(
            2,
            AuditLog::query()
                ->where('modulo', 'meta')
                ->where('accion', 'facebook_publicar')
                ->count(),
        );
    }

    public function test_rbac_y_validaciones_en_endpoints_admin_facebook(): void
    {
        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');

        // Cajero recibe 403 en estado y publicar
        Sanctum::actingAs($cajero);
        $this->getJson('/api/v1/admin/facebook/estado')->assertForbidden();
        $this->postJson('/api/v1/admin/facebook/publicar', [
            'mensaje' => 'Intento sin permiso',
        ])->assertForbidden();

        // Administrador sin credenciales en servidor recibe 422 FACEBOOK_NO_CONFIGURADO
        $admin = Usuario::factory()->create();
        $admin->assignRole('administrador');
        Sanctum::actingAs($admin);

        $this->getJson('/api/v1/admin/facebook/estado')
            ->assertOk()
            ->assertJsonPath('data.configurado', false);

        $this->postJson('/api/v1/admin/facebook/publicar', [
            'mensaje' => 'Promoción de prueba sin credenciales',
        ])->assertStatus(422)
            ->assertJsonPath('error_code', 'FACEBOOK_NO_CONFIGURADO');

        // Rechaza imagen con protocolo http://
        $this->postJson('/api/v1/admin/facebook/publicar', [
            'mensaje' => 'Promoción con imagen insegura',
            'imagen_url' => 'http://birriaelmuneco.com/media/foto.jpg',
        ])->assertStatus(422);
    }
}
