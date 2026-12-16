<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

final class HealthEndpointTest extends TestCase
{
    public function test_up_endpoint_returns_ok(): void
    {
        $response = $this->get('/up');

        $response->assertOk();
    }

    public function test_api_v1_health_returns_ok_and_propagates_correlation_id(): void
    {
        Redis::shouldReceive('connection->ping')->once()->andReturn('PONG');

        $correlationId = 'test-corr-12345';

        $response = $this->withHeader('X-Correlation-ID', $correlationId)
            ->getJson('/api/v1/health');

        $response
            ->assertOk()
            ->assertHeader('X-Correlation-ID', $correlationId)
            ->assertJson([
                'status' => 'ok',
                'checks' => [
                    'database' => true,
                    'redis' => true,
                ],
            ]);
    }

    public function test_api_v1_health_generates_correlation_id_when_missing(): void
    {
        Redis::shouldReceive('connection->ping')->once()->andReturn('PONG');

        $response = $this->getJson('/api/v1/health');

        $response->assertOk();
        $this->assertNotEmpty($response->headers->get('X-Correlation-ID'));
    }
}
