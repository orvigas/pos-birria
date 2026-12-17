<?php

declare(strict_types=1);

namespace App\Modules\Configuracion\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use App\Modules\Configuracion\Enums\TipoParametro;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property TipoParametro $tipo
 */
class ConfiguracionParametro extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'configuracion.parametros';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'seccion_id',
        'llave',
        'etiqueta',
        'descripcion',
        'tipo',
        'valor',
        'valor_default',
        'es_publico',
        'requerido',
        'orden_display',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'seccion_id' => 'integer',
            'tipo' => TipoParametro::class,
            'es_publico' => 'boolean',
            'requerido' => 'boolean',
            'orden_display' => 'integer',
            'activo' => 'boolean',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<ConfiguracionSeccion, $this> */
    public function seccion(): BelongsTo
    {
        return $this->belongsTo(ConfiguracionSeccion::class, 'seccion_id');
    }

    public function valorEfectivo(): string
    {
        if ($this->valor !== null && $this->valor !== '') {
            return $this->valor;
        }

        return (string) ($this->valor_default ?? '');
    }
}
