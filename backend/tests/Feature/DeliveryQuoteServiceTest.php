<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\WhatsApp\Services\DeliveryQuoteService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DeliveryQuoteServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Cache::flush();
    }

    public function test_cotiza_por_coordenadas_con_ors_y_usa_cache_en_segunda_consulta(): void
    {
        config(['delivery.ors_api_key' => 'test-ors-key']);
        Http::fake([
            'api.openrouteservice.org/v2/directions/*' => Http::response([
                'routes' => [['summary' => ['distance' => 3500]]],
            ], 200),
        ]);

        $service = app(DeliveryQuoteService::class);
        $q1 = $service->quoteFromCoordinates(18.8200, -98.9600, 'Colonia Centro');
        $this->assertTrue($q1['ok']);
        $this->assertTrue($q1['within_range']);
        $this->assertSame(3.5, $q1['distance_km']);
        $this->assertSame('35.00', $q1['fee_mxn']);
        $this->assertSame('ors', $q1['source']);

        $q2 = $service->quoteFromCoordinates(18.8200, -98.9600);
        $this->assertSame('ors', $q2['source']);
        Http::assertSentCount(1);
    }

    public function test_fallback_haversine_fuera_de_rango_y_tarifas_escalonadas(): void
    {
        config(['delivery.ors_api_key' => '']);
        $service = app(DeliveryQuoteService::class);

        $lejos = $service->quoteFromCoordinates(18.9600, -98.9691);
        $this->assertTrue($lejos['ok']);
        $this->assertFalse($lejos['within_range']);
        $this->assertSame('0.00', $lejos['fee_mxn']);
        $this->assertSame('haversine', $lejos['source']);

        $this->assertSame('20.00', $service->resolveTierFee(1.5));
        $this->assertSame('35.00', $service->resolveTierFee(3.2));
        $this->assertSame('50.00', $service->resolveTierFee(5.1));
        $this->assertSame('70.00', $service->resolveTierFee(7.8));
        $this->assertSame('70.00', $service->resolveTierFee(99.0));
    }

    public function test_geocodificacion_direccion_ors_exitoso(): void
    {
        $service = new DeliveryQuoteService(app(ConfiguracionService::class));
        $this->assertFalse($service->quoteFromAddress('   ')['ok']);

        config(['delivery.ors_api_key' => 'test-key']);
        Http::fake([
            'api.openrouteservice.org/geocode/*' => Http::response([
                'features' => [['geometry' => ['coordinates' => [-98.965, 18.820]]]],
            ], 200),
            'api.openrouteservice.org/v2/directions/*' => Http::response([], 500),
        ]);
        $r1 = $service->quoteFromAddress('Calle Reforma 10');
        $this->assertTrue($r1['ok']);
        $this->assertSame('haversine', $r1['source']);
    }

    public function test_geocodificacion_fallback_photon(): void
    {
        config(['delivery.ors_api_key' => '']);
        Http::fake([
            'photon.komoot.io/*' => Http::response([
                'features' => [['geometry' => ['coordinates' => [-98.965, 18.821]]]],
            ], 200),
        ]);
        $r2 = app(DeliveryQuoteService::class)->quoteFromAddress('Av. Insurgentes 22');
        $this->assertTrue($r2['ok']);
    }

    public function test_geocodificacion_fallback_nominatim_descarta_falso_positivo(): void
    {
        config(['delivery.ors_api_key' => '']);
        Http::fake([
            'photon.komoot.io/*' => Http::response([], 500),
            'nominatim.openstreetmap.org/*' => Http::response([
                ['lat' => '25.0000', 'lon' => '-100.0000'],
            ], 200),
        ]);
        $r3 = app(DeliveryQuoteService::class)->quoteFromAddress('Lugar muy lejano');
        $this->assertFalse($r3['ok']);
    }
}
