<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use App\Modules\Auditoria\Models\AuditLog;
use Database\Factories\Seguridad\UsuarioFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[UseFactory(UsuarioFactory::class)]
class Usuario extends Authenticatable
{
    /** @use HasFactory<UsuarioFactory> */
    use Auditable, Blameable, HasApiTokens, HasFactory, HasRoles, HasSpanishSoftDeletes, Notifiable;

    protected $table = 'seguridad.usuarios';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    protected $authPasswordName = 'password_hash';

    protected string $guard_name = 'sanctum';

    /** @var list<string> */
    protected $fillable = [
        'nombre',
        'email',
        'password_hash',
        'pin_hash',
        'activo',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password_hash',
        'pin_hash',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'password_hash' => 'hashed',
            'activo' => 'boolean',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    public function establecerPin(string $pinPlano): void
    {
        $this->pin_hash = Hash::make($pinPlano);
    }

    public function verificarPin(string $pinPlano): bool
    {
        if (! is_string($this->pin_hash) || $this->pin_hash === '') {
            return false;
        }

        return Hash::check($pinPlano, $this->pin_hash);
    }

    /** @param Builder<self> $query */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /** @return HasMany<AuditLog, $this> */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'usuario_id');
    }
}
