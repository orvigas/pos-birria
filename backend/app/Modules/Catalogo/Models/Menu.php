<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Carbon\CarbonInterface;
use Database\Factories\Catalogo\MenuFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[UseFactory(MenuFactory::class)]
class Menu extends Model
{
    /** @use HasFactory<MenuFactory> */
    use HasFactory;

    protected $table = 'catalogo.menus';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'nombre',
        'descripcion',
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

    /** @param Builder<self> $query */
    public function scopeVigentesEn(Builder $query, CarbonInterface $momento): void
    {
        $diaIso = $momento->dayOfWeekIso; // 1=Lunes .. 7=Domingo
        $hora = $momento->format('H:i:s');

        $query->where('activo', true)
            ->whereHas('horarios', function (Builder $horarioQuery) use ($diaIso, $hora): void {
                $horarioQuery->where('activo', true)
                    ->where('hora_inicio', '<=', $hora)
                    ->where('hora_fin', '>=', $hora)
                    ->whereHas('dias', function (Builder $diaQuery) use ($diaIso): void {
                        $diaQuery->where('dia_semana', $diaIso);
                    });
            });
    }

    /** @return BelongsToMany<Horario, $this> */
    public function horarios(): BelongsToMany
    {
        return $this->belongsToMany(Horario::class, 'catalogo.horario_menus', 'menu_id', 'horario_id');
    }

    /** @return BelongsToMany<Producto, $this, MenuProducto> */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'catalogo.menu_productos', 'menu_id', 'producto_id')
            ->using(MenuProducto::class)
            ->withPivot(['precio_menu_mxn', 'orden_display', 'activo']);
    }
}
