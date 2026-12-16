<?php

declare(strict_types=1);

namespace Database\Factories\Pos;

use App\Modules\Pos\Models\OutboxEvent;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<OutboxEvent> */
class OutboxEventFactory extends Factory
{
    protected $model = OutboxEvent::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_type' => 'pos.orden.cobrada',
            'aggregate_id' => fake()->numberBetween(1, 10000),
            'correlation_id' => (string) Str::uuid(),
            'payload' => ['orden_id' => 1],
            'procesado_en' => null,
        ];
    }
}
