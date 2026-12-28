<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Jobs\EnviarPushRepartoListoJob;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenContactoWhatsapp;
use App\Modules\Pos\Models\OrdenReparto;
use App\Modules\Pos\Models\RepartidorEstado;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Pos\Services\AsignarRepartidorService;
use App\Modules\Pos\Services\CalcularEtaRepartoService;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

final class Tkt049RepartoEquitativoEtaTrackingTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $cajero;

    private Usuario $repA;

    private Usuario $repB;

    private Usuario $repC;

    private Usuario $repD;

    private Terminal $terminal;

    private TurnoCaja $turno;

    private CanalVenta $canal;

    private EstadoOrden $estadoCobrada;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->cajero = Usuario::factory()->create(['nombre' => 'Cajero Uno']);
        $this->cajero->assignRole('cajero');

        $this->repA = Usuario::factory()->create(['nombre' => 'Repartidor A']);
        $this->repA->assignRole('repartidor');

        $this->repB = Usuario::factory()->create(['nombre' => 'Repartidor B']);
        $this->repB->assignRole('repartidor');

        $this->repC = Usuario::factory()->create(['nombre' => 'Repartidor C']);
        $this->repC->assignRole('repartidor');

        $this->repD = Usuario::factory()->create(['nombre' => 'Repartidor D']);
        $this->repD->assignRole('repartidor');

        $this->terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $horario = Horario::query()->first() ?? Horario::factory()->create(['nombre' => 'Mañana']);

        $this->turno = TurnoCaja::query()->create([
            'terminal_id' => $this->terminal->id,
            'usuario_apertura_id' => $this->cajero->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now()->subHours(2),
        ]);

        $this->canal = CanalVenta::query()->firstOrFail();
        $this->estadoCobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();
    }

    private function crearOrdenDomicilio(
        string $estadoOperativo = Orden::OPERATIVO_EN_COCINA,
        ?string $distanciaKm = '3.00',
        ?float $lat = 18.8250,
        ?float $lng = -98.9600,
    ): Orden {
        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'BM-REP-'.Str::upper(Str::random(5)),
            'turno_caja_id' => $this->turno->id,
            'canal_venta_id' => $this->canal->id,
            'estado_id' => $this->estadoCobrada->id,
            'estado_operativo' => $estadoOperativo,
            'usuario_id' => $this->cajero->id,
            'subtotal_mxn' => '150.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '150.00',
            'cobrado_en' => now()->subMinutes(10),
        ]);

        OrdenContactoWhatsapp::query()->create([
            'orden_id' => $orden->id,
            'wa_id' => '5217351234567',
            'nombre_perfil' => 'Juan Cliente',
            'tipo_entrega' => 'DOMICILIO',
            'referencia_pago_esperada' => $orden->folio,
            'direccion_entrega' => 'Calle Hidalgo 45, Cuautla',
            'referencias_domicilio' => 'Portón café',
            'maps_url' => $lat !== null && $lng !== null ? "https://maps.google.com/?q={$lat},{$lng}" : null,
            'distancia_km' => $distanciaKm,
            'latitud' => $lat,
            'longitud' => $lng,
        ]);

        return $orden;
    }

    public function test_ranking_equitativo_sugiere_menor_carga_y_mayor_tiempo_disponible(): void
    {
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repA->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(60),
            'actualizado_en' => now(),
        ]);
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repB->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(30),
            'actualizado_en' => now(),
        ]);
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repC->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(5),
            'actualizado_en' => now(),
        ]);
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repD->id,
            'estado' => RepartidorEstado::ESTADO_EN_PAUSA,
            'disponible_desde' => now()->subMinutes(90),
            'actualizado_en' => now(),
        ]);

        // repA tiene 2 entregas completadas hoy en el turno
        for ($i = 0; $i < 2; $i++) {
            $entregada = $this->crearOrdenDomicilio(Orden::OPERATIVO_ENTREGADA);
            OrdenReparto::query()->create([
                'orden_id' => $entregada->id,
                'repartidor_usuario_id' => $this->repA->id,
                'tomado_en' => now()->subMinutes(40 - $i * 10),
                'entregado_en' => now()->subMinutes(20 - $i * 10),
            ]);
        }

        /** @var AsignarRepartidorService $service */
        $service = app(AsignarRepartidorService::class);
        $sugerido = $service->sugerirEquitativo($this->turno->id);

        $this->assertNotNull($sugerido);
        $this->assertSame($this->repB->id, $sugerido->id);

        // Si repB toma una orden activa (EN_RUTA), queda excluido y el siguiente sugerido es repC
        $enRuta = $this->crearOrdenDomicilio(Orden::OPERATIVO_EN_REPARTO);
        OrdenReparto::query()->create([
            'orden_id' => $enRuta->id,
            'repartidor_usuario_id' => $this->repB->id,
            'tomado_en' => now()->subMinutes(2),
        ]);
        RepartidorEstado::query()
            ->where('usuario_id', $this->repB->id)
            ->update(['estado' => RepartidorEstado::ESTADO_EN_RUTA]);

        $siguiente = $service->sugerirEquitativo($this->turno->id);
        $this->assertNotNull($siguiente);
        $this->assertSame($this->repC->id, $siguiente->id);
    }

    public function test_push_dirigido_y_expiracion_de_sugerencia_en_lista(): void
    {
        Queue::fake();

        RepartidorEstado::query()->create([
            'usuario_id' => $this->repB->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(30),
            'actualizado_en' => now(),
        ]);
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repC->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(5),
            'actualizado_en' => now(),
        ]);

        $orden = $this->crearOrdenDomicilio(Orden::OPERATIVO_EN_COCINA);

        $res = $this->actingAs($this->cajero, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => Orden::OPERATIVO_LISTA,
            ]);

        $res->assertOk();

        $reparto = OrdenReparto::query()->where('orden_id', $orden->id)->first();
        $this->assertNotNull($reparto);
        $this->assertSame($this->repB->id, $reparto->sugerido_repartidor_id);
        $this->assertNotNull($reparto->sugerido_expira_en);
        $this->assertNull($reparto->tomado_en);
        $this->assertNull($reparto->repartidor_usuario_id);

        Queue::assertPushed(EnviarPushRepartoListoJob::class, function (EnviarPushRepartoListoJob $job) use ($orden): bool {
            return $job->ordenId === $orden->id && $job->repartidorObjetivoId === $this->repB->id;
        });

        // Mientras no expire la sugerencia: repB la ve, repC NO la ve aún
        $resB = $this->actingAs($this->repB, 'sanctum')->getJson('/api/v1/pos/reparto/ordenes');
        $resB->assertOk();
        $this->assertCount(1, $resB->json('data'));

        $resC = $this->actingAs($this->repC, 'sanctum')->getJson('/api/v1/pos/reparto/ordenes');
        $resC->assertOk();
        $this->assertCount(0, $resC->json('data'));

        // Tras expirar sugerido_expira_en, repC sí la ve
        $reparto->update(['sugerido_expira_en' => now()->subSeconds(5)]);

        $resCAfter = $this->actingAs($this->repC, 'sanctum')->getJson('/api/v1/pos/reparto/ordenes');
        $resCAfter->assertOk();
        $this->assertCount(1, $resCAfter->json('data'));
    }

    public function test_limite_estricto_en_ruta_devuelve_409(): void
    {
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repB->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(15),
            'actualizado_en' => now(),
        ]);

        $orden1 = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA);
        $orden2 = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA);

        $this->actingAs($this->repB, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden1->id}/estado-operativo", [
                'estado_operativo' => Orden::OPERATIVO_EN_REPARTO,
            ])
            ->assertOk();

        $res2 = $this->actingAs($this->repB, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden2->id}/estado-operativo", [
                'estado_operativo' => Orden::OPERATIVO_EN_REPARTO,
            ]);

        $res2->assertStatus(409)
            ->assertJsonPath('error_code', 'REPARTO_LIMITE_EN_RUTA');
    }

    public function test_despacho_desde_caja_asigna_repartidor_y_no_al_cajero(): void
    {
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repB->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(20),
            'actualizado_en' => now(),
        ]);
        RepartidorEstado::query()->create([
            'usuario_id' => $this->repC->id,
            'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
            'disponible_desde' => now()->subMinutes(10),
            'actualizado_en' => now(),
        ]);

        $orden = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA);

        // Cajero envía explícitamente repartidor_usuario_id = repC
        $res = $this->actingAs($this->cajero, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => Orden::OPERATIVO_EN_REPARTO,
                'repartidor_usuario_id' => $this->repC->id,
            ]);

        $res->assertOk();
        $reparto = OrdenReparto::query()->where('orden_id', $orden->id)->firstOrFail();
        $this->assertSame($this->repC->id, $reparto->repartidor_usuario_id);
        $this->assertSame($this->cajero->id, $reparto->asignado_por_usuario_id);
        $this->assertNotSame($this->cajero->id, $reparto->repartidor_usuario_id);

        // Si no hay repartidores disponibles y no se envía repartidor_usuario_id, devuelve 422
        foreach ([$this->repA, $this->repB, $this->repC, $this->repD] as $rep) {
            RepartidorEstado::query()->updateOrCreate(
                ['usuario_id' => $rep->id],
                ['estado' => RepartidorEstado::ESTADO_FUERA_TURNO, 'actualizado_en' => now()],
            );
        }
        $ordenSinRep = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA);

        $this->actingAs($this->cajero, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$ordenSinRep->id}/estado-operativo", [
                'estado_operativo' => Orden::OPERATIVO_EN_REPARTO,
            ])
            ->assertStatus(422);
    }

    public function test_calcular_eta_dinamico_ors_hora_pico_y_fallbacks(): void
    {
        /** @var CalcularEtaRepartoService $etaService */
        $etaService = app(CalcularEtaRepartoService::class);

        // Cachear duration_sec = 420 (7 min) en Redis/Cache bajo wa:dist:...
        $oLat = (float) config('delivery.origin_lat');
        $oLng = (float) config('delivery.origin_lng');
        $dLat = 18.8250;
        $dLng = -98.9600;
        $cacheKey = sprintf('wa:dist:%.4f,%.4f:%.4f,%.4f', $oLat, $oLng, $dLat, $dLng);
        Cache::put($cacheKey, json_encode(['km' => 2.5, 'source' => 'ors', 'duration_sec' => 420], JSON_THROW_ON_ERROR), 3600);

        $ordenConOrs = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA, '2.50', $dLat, $dLng);

        // Fuera de hora pico (10:00 CST): 7 + 4 = 11 min, max = 17 min
        $referenciaNormal = Carbon::create(2026, 12, 28, 10, 0, 0, 'America/Mexico_City');
        $etaNormal = $etaService->calcular($ordenConOrs, $this->repB->id, $referenciaNormal);
        $this->assertSame(11, $etaNormal['eta_min']);
        $this->assertSame(17, $etaNormal['eta_max']);

        // En hora pico (14:00 CST): ceil(7 * 1.15 + 4) = ceil(12.05) = 13 min, max = 19 min
        $referenciaPico = Carbon::create(2026, 12, 28, 14, 0, 0, 'America/Mexico_City');
        $etaPico = $etaService->calcular($ordenConOrs, $this->repB->id, $referenciaPico);
        $this->assertSame(13, $etaPico['eta_min']);
        $this->assertSame(19, $etaPico['eta_max']);

        // Fallback con distancia_km sin ORS (ej. 5.5 km / 22 kmh * 60 = 15 min + 4 = 19 min)
        $ordenDistancia = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA, '5.50', 18.8500, -98.9500);
        $etaDist = $etaService->calcular($ordenDistancia, $this->repB->id, $referenciaNormal);
        $this->assertSame(19, $etaDist['eta_min']);
        $this->assertSame(25, $etaDist['eta_max']);

        // Fallback cuando distancia_km es null (12 + 4 = 16 min)
        $ordenNull = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA, null, null, null);
        $etaNull = $etaService->calcular($ordenNull, $this->repB->id, $referenciaNormal);
        $this->assertSame(16, $etaNull['eta_min']);
        $this->assertSame(22, $etaNull['eta_max']);
    }

    public function test_whatsapp_al_pasar_en_reparto_incluye_eta_mexico_city_despues_18_cst_y_link_rastreo(): void
    {
        Queue::fake();
        Carbon::setTestNow(Carbon::create(2026, 12, 28, 20, 30, 0, 'America/Mexico_City'));

        try {
            RepartidorEstado::query()->create([
                'usuario_id' => $this->repB->id,
                'estado' => RepartidorEstado::ESTADO_DISPONIBLE,
                'disponible_desde' => now()->subMinutes(10),
                'actualizado_en' => now(),
            ]);

            $orden = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA, '2.20');

            $this->actingAs($this->repB, 'sanctum')
                ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                    'estado_operativo' => Orden::OPERATIVO_EN_REPARTO,
                ])
                ->assertOk();

            $reparto = OrdenReparto::query()->where('orden_id', $orden->id)->firstOrFail();
            $this->assertNotNull($reparto->ruta_token);
            $this->assertNotNull($reparto->eta_min_minutos);
            $this->assertNotNull($reparto->eta_max_minutos);
            $this->assertNotNull($reparto->eta_estimada_en);

            $horaEsperada = $reparto->eta_estimada_en
                ->copy()
                ->setTimezone('America/Mexico_City')
                ->format('H:i');

            Queue::assertPushed(NotificarWhatsAppOrdenJob::class, function (NotificarWhatsAppOrdenJob $job) use ($reparto, $horaEsperada): bool {
                return str_contains($job->mensaje, (string) $reparto->eta_min_minutos)
                    && str_contains($job->mensaje, (string) $reparto->eta_max_minutos)
                    && str_contains($job->mensaje, $horaEsperada)
                    && str_contains($job->mensaje, '/rastreo/'.$reparto->ruta_token);
            });
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_tracking_gps_osmand_y_rastreo_publico_efimero(): void
    {
        // Cambiar estado manual
        $this->actingAs($this->repB, 'sanctum')
            ->patchJson('/api/v1/pos/reparto/mi-estado', ['estado' => RepartidorEstado::ESTADO_EN_PAUSA])
            ->assertOk()
            ->assertJsonPath('data.estado', RepartidorEstado::ESTADO_EN_PAUSA);

        $this->actingAs($this->repB, 'sanctum')
            ->patchJson('/api/v1/pos/reparto/mi-estado', ['estado' => RepartidorEstado::ESTADO_DISPONIBLE])
            ->assertOk()
            ->assertJsonPath('data.estado', RepartidorEstado::ESTADO_DISPONIBLE);

        // Regenerar token Traccar/OsmAnd
        $tokenRes = $this->actingAs($this->repB, 'sanctum')
            ->postJson('/api/v1/pos/reparto/tracking-token')
            ->assertOk();
        $trackingToken = (string) $tokenRes->json('data.tracking_token');
        $this->assertNotEmpty($trackingToken);

        // Orden en reparto
        $orden = $this->crearOrdenDomicilio(Orden::OPERATIVO_LISTA);
        $this->actingAs($this->repB, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => Orden::OPERATIVO_EN_REPARTO,
            ])
            ->assertOk();

        // No permite cambiar manualmente a EN_PAUSA si está EN_RUTA con orden activa
        $this->actingAs($this->repB, 'sanctum')
            ->patchJson('/api/v1/pos/reparto/mi-estado', ['estado' => RepartidorEstado::ESTADO_EN_PAUSA])
            ->assertStatus(409);

        // Enviar ubicación desde PWA
        $this->actingAs($this->repB, 'sanctum')
            ->postJson('/api/v1/pos/reparto/ubicacion', [
                'latitud' => 18.8201234,
                'longitud' => -98.9654321,
                'precision_m' => 8.5,
                'velocidad_mps' => 6.2,
            ])
            ->assertOk();

        $this->assertNotNull(Cache::get("reparto:ubicacion:{$this->repB->id}"));
        $this->assertDatabaseHas('pos.reparto_ubicaciones', [
            'repartidor_usuario_id' => $this->repB->id,
            'orden_id' => $orden->id,
        ]);

        // OsmAnd inválido rechazado con 401/403
        $this->getJson('/api/v1/reparto/osmand?id=00000000-0000-0000-0000-000000000000&lat=18.82&lon=-98.96')
            ->assertStatus(403);

        // OsmAnd válido
        $this->getJson("/api/v1/reparto/osmand?id={$trackingToken}&lat=18.8211111&lon=-98.9644444&speed=5.5&accuracy=10")
            ->assertOk();

        // Rastreo público activo mientras está en_reparto
        $reparto = OrdenReparto::query()->where('orden_id', $orden->id)->firstOrFail();
        $rastreoRes = $this->getJson("/api/v1/publico/rastreo/{$reparto->ruta_token}");
        $rastreoRes->assertOk()
            ->assertJsonPath('data.folio', $orden->folio)
            ->assertJsonPath('data.estado_operativo', Orden::OPERATIVO_EN_REPARTO)
            ->assertJsonStructure([
                'data' => [
                    'folio',
                    'estado_operativo',
                    'eta_min_minutos',
                    'eta_max_minutos',
                    'eta_estimada_en',
                    'repartidor_nombre',
                    'ubicacion_actual' => ['latitud', 'longitud', 'actualizado_en'],
                    'destino' => ['latitud', 'longitud'],
                    'origen' => ['latitud', 'longitud'],
                ],
            ]);

        // Al entregar la orden, el repartidor vuelve a DISPONIBLE y el rastreo público expira (410)
        $this->actingAs($this->repB, 'sanctum')
            ->patchJson("/api/v1/pos/ordenes/{$orden->id}/estado-operativo", [
                'estado_operativo' => Orden::OPERATIVO_ENTREGADA,
            ])
            ->assertOk();

        $estadoDb = RepartidorEstado::query()->where('usuario_id', $this->repB->id)->firstOrFail();
        $this->assertSame(RepartidorEstado::ESTADO_DISPONIBLE, $estadoDb->estado);
        $this->assertNotNull($estadoDb->ultima_entrega_en);

        $this->getJson("/api/v1/publico/rastreo/{$reparto->ruta_token}")
            ->assertStatus(410)
            ->assertJsonPath('error_code', 'RASTREO_FINALIZADO');
    }
}
