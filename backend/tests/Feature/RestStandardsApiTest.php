<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class RestStandardsApiTest extends TestCase
{
    use RefreshDatabase;

    private Terminal $terminal;

    private Horario $horario;

    private Usuario $gerente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SeguridadBaseSeeder::class);
        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $this->horario = Horario::factory()->create(['nombre' => 'Fin de semana']);
        $this->gerente = Usuario::factory()->conPin('4321')->create();
        $this->gerente->assignRole('gerente');
    }

    public function test_errores_api_responden_en_formato_rfc_9457_problem_json(): void
    {
        $this->actingAs($this->gerente, 'sanctum');

        // 1. 422 cuando falta X-Terminal-ID en /caja/turnos/activo
        $sinTerminal = $this->withHeader('X-Correlation-ID', 'corr-rfc-422')
            ->getJson('/api/v1/caja/turnos/activo');

        $sinTerminal->assertUnprocessable()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 422)
            ->assertJsonPath('error_code', 'TERMINAL_ID_REQUERIDO')
            ->assertJsonPath('correlation_id', 'corr-rfc-422');

        // 2. Terminal válida sin turno abierto -> 200 {"data": null}
        $this->withHeader('X-Terminal-ID', (string) $this->terminal->id)
            ->getJson('/api/v1/caja/turnos/activo')
            ->assertOk()
            ->assertExactJson(['data' => null]);

        // 3. 409 Conflict con error_code TURNO_YA_ABIERTO
        $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
        ])->assertCreated();

        $conflicto = $this->withHeader('X-Correlation-ID', 'corr-rfc-409')
            ->postJson('/api/v1/caja/turnos', [
                'terminal_id' => $this->terminal->id,
                'horario_id' => $this->horario->id,
                'fondo_inicial_mxn' => '100.00',
            ]);

        $conflicto->assertConflict()
            ->assertHeader('Content-Type', 'application/problem+json')
            ->assertJsonPath('status', 409)
            ->assertJsonPath('error_code', 'TURNO_YA_ABIERTO')
            ->assertJsonPath('correlation_id', 'corr-rfc-409');
    }

    public function test_recursos_rest_incluyen_location_links_hateoas_y_paginacion_dual(): void
    {
        $this->actingAs($this->gerente, 'sanctum');

        $creado = $this->postJson('/api/v1/caja/turnos', [
            'terminal_id' => $this->terminal->id,
            'horario_id' => $this->horario->id,
            'fondo_inicial_mxn' => '500.00',
        ]);

        $turnoId = (int) $creado->json('data.id');

        $creado->assertCreated()
            ->assertHeader('Location', route('api.v1.caja.turnos.show', ['turno' => $turnoId]))
            ->assertJsonPath('data.links.self', route('api.v1.caja.turnos.show', ['turno' => $turnoId]))
            ->assertJsonPath('data.links.movimientos', route('api.v1.caja.turnos.movimientos.index', ['turno' => $turnoId]))
            ->assertJsonPath('data.links.cierre', route('api.v1.caja.turnos.cierre', ['turno' => $turnoId]));

        // Crear 3 movimientos y probar cursorPaginate
        for ($i = 1; $i <= 3; $i++) {
            $this->postJson("/api/v1/caja/turnos/{$turnoId}/movimientos", [
                'tipo' => 'entrada',
                'concepto' => "Movimiento {$i}",
                'monto_mxn' => '10.00',
            ])->assertCreated()->assertHeader('Location');
        }

        $movs = $this->getJson("/api/v1/caja/turnos/{$turnoId}/movimientos?per_page=2");
        $movs->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonStructure(['data', 'links' => ['next'], 'meta' => ['per_page', 'next_cursor']]);
        $this->assertNotEmpty($movs->headers->get('Link'));

        // Listado paginado offset de turnos (respeta tope per_page <= 100)
        $listado = $this->getJson('/api/v1/caja/turnos?per_page=500');
        $listado->assertOk()
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonStructure(['data', 'links' => ['first', 'last'], 'meta' => ['total', 'per_page']]);

        // Al cerrar turno, link 'cierre' desaparece de data.links
        $cerrado = $this->postJson("/api/v1/caja/turnos/{$turnoId}/cierre", [
            'efectivo_contado_cierre_mxn' => '530.00',
        ]);
        $cerrado->assertOk();
        $this->assertArrayNotHasKey('cierre', $cerrado->json('data.links'));
    }

    public function test_catalogo_horarios_usa_weak_etag_304_y_cache_versionado(): void
    {
        $this->actingAs($this->gerente, 'sanctum');

        $primera = $this->getJson('/api/v1/catalogo/horarios');
        $primera->assertOk()
            ->assertHeader('Vary', 'Authorization, Accept');

        $etag = $primera->headers->get('ETag');
        $this->assertIsString($etag);
        $this->assertStringStartsWith('W/"', $etag);

        // Segunda petición con If-None-Match -> 304 Not Modified
        $this->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/catalogo/horarios')
            ->assertNotModified();

        // Al invalidar versión de catálogo, el ETag cambia y devuelve 200 OK
        CatalogoCacheVersion::bump();
        $tercera = $this->withHeader('If-None-Match', $etag)
            ->getJson('/api/v1/catalogo/horarios');
        $tercera->assertOk();
        $this->assertNotSame($etag, $tercera->headers->get('ETag'));
    }

    public function test_endpoints_sensibles_emiten_no_store_y_route_cache_funciona(): void
    {
        $this->actingAs($this->gerente, 'sanctum');

        $me = $this->getJson('/api/v1/auth/me');
        $me->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', (string) $me->headers->get('Cache-Control'));

        // Verificar que no quedan rutas Closure que rompan route:cache en Octane/producción
        $this->assertSame(0, Artisan::call('route:cache'));
        Artisan::call('route:clear');
    }
}
