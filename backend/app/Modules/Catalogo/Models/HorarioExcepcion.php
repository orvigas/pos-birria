<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property Carbon $fecha
 * @property string $tipo
 * @property ?string $hora_inicio
 * @property ?string $hora_fin
 * @property ?string $motivo_interno
 * @property ?string $mensaje_publico
 * @property bool $activo
 * @property Carbon $creado_en
 * @property Carbon $actualizado_en
 * @property ?Carbon $eliminado_en
 * @property ?int $creado_por_id
 * @property ?int $actualizado_por_id
 * @property ?int $eliminado_por_id
 */
class HorarioExcepcion extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    public const TIPO_CERRADO = 'cerrado';

    public const TIPO_HORARIO_ESPECIAL = 'horario_especial';

    protected $table = 'catalogo.horario_excepciones';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'fecha',
        'tipo',
        'hora_inicio',
        'hora_fin',
        'motivo_interno',
        'mensaje_publico',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fecha' => 'date',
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
}
