<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Database\Factories\Catalogo\HorarioFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $nombre
 * @property string $hora_inicio
 * @property string $hora_fin
 * @property bool $activo
 * @property Carbon|null $creado_en
 * @property Carbon|null $actualizado_en
 * @property Carbon|null $eliminado_en
 */
#[UseFactory(HorarioFactory::class)]
class Horario extends Model
{
    /** @use HasFactory<HorarioFactory> */
    use Auditable, Blameable, HasFactory, HasSpanishSoftDeletes;

    protected $table = 'catalogo.horarios';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'nombre',
        'hora_inicio',
        'hora_fin',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /** @return HasMany<HorarioDia, $this> */
    public function dias(): HasMany
    {
        return $this->hasMany(HorarioDia::class, 'horario_id');
    }

    /** @return BelongsToMany<Menu, $this> */
    public function menus(): BelongsToMany
    {
        return $this->belongsToMany(Menu::class, 'catalogo.horario_menus', 'horario_id', 'menu_id');
    }
}
