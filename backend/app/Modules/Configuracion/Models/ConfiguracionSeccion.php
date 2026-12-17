<?php

declare(strict_types=1);

namespace App\Modules\Configuracion\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ConfiguracionSeccion extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'configuracion.secciones';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'codigo',
        'nombre',
        'descripcion',
        'orden_display',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden_display' => 'integer',
            'activo' => 'boolean',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    /** @return HasMany<ConfiguracionParametro, $this> */
    public function parametros(): HasMany
    {
        return $this->hasMany(ConfiguracionParametro::class, 'seccion_id');
    }
}
