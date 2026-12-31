<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use Database\Factories\Pos\OutboxEventFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, mixed> $payload
 */
#[UseFactory(OutboxEventFactory::class)]
class OutboxEvent extends Model
{
    /** @use HasFactory<OutboxEventFactory> */
    use HasFactory;

    protected $table = 'pos.outbox_events';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'event_type',
        'aggregate_id',
        'correlation_id',
        'payload',
        'procesado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'aggregate_id' => 'integer',
            'payload' => 'array',
            'procesado_en' => 'datetime',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopePendientes(Builder $query): void
    {
        $query->whereNull('procesado_en')->orderBy('creado_en')->orderBy('id');
    }
}
