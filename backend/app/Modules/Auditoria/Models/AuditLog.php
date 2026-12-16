<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Models;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Factories\Auditoria\AuditLogFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property int $id
 * @property string $correlation_id
 * @property ?int $usuario_id
 * @property ?string $rol_snapshot
 * @property ?int $terminal_id
 * @property string $modulo
 * @property string $accion
 * @property string $paso
 * @property EstadoAuditLog $estado
 * @property ?string $entidad
 * @property ?string $entidad_id
 * @property ?array<string, mixed> $valores_anteriores
 * @property ?array<string, mixed> $valores_nuevos
 * @property array<string, mixed> $payload
 * @property ?string $ip_address
 * @property ?string $user_agent
 * @property ?string $motivo
 */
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
        'terminal_id',
        'modulo',
        'accion',
        'paso',
        'estado',
        'entidad',
        'entidad_id',
        'valores_anteriores',
        'valores_nuevos',
        'payload',
        'ip_address',
        'user_agent',
        'motivo',
    ];

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('auditoria.audit_logs es inmutable: no se permite actualizar registros.');
        });

        static::deleting(static function (): never {
            throw new LogicException('auditoria.audit_logs es inmutable: no se permite eliminar registros.');
        });
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'estado' => EstadoAuditLog::class,
            'valores_anteriores' => 'array',
            'valores_nuevos' => 'array',
            'payload' => 'array',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id')->withTrashed();
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class, 'terminal_id')->withTrashed();
    }

    /** @param Builder<self> $query */
    public function scopePorCorrelation(Builder $query, string $correlationId): void
    {
        $query->where('correlation_id', $correlationId);
    }
}
