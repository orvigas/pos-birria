<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Models;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Seguridad\Models\Usuario;
use Database\Factories\Auditoria\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[UseFactory(AuditLogFactory::class)]
class AuditLog extends Model
{
    /** @use HasFactory<AuditLogFactory> */
    use HasFactory;

    protected $table = 'auditoria.audit_logs';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'correlation_id',
        'usuario_id',
        'rol_snapshot',
        'modulo',
        'accion',
        'paso',
        'estado',
        'payload',
        'ip_address',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estado' => EstadoAuditLog::class,
            'payload' => 'array',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    /** @param Builder<self> $query */
    public function scopePorCorrelation(Builder $query, string $correlationId): void
    {
        $query->where('correlation_id', $correlationId);
    }
}
