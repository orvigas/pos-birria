<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Database\Factories\Catalogo\HorarioFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(HorarioFactory::class)]
class Horario extends Model
{
    /** @use HasFactory<HorarioFactory> */
    use HasFactory;

    protected $table = 'catalogo.horarios';

    public $timestamps = false;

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
