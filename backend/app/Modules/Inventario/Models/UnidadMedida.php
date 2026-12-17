<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use App\Modules\Inventario\Enums\TipoUnidadMedida;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $codigo
 * @property string $nombre
 * @property TipoUnidadMedida $tipo
 */
class UnidadMedida extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'inventario.unidades_medida';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['codigo', 'nombre', 'tipo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tipo' => TipoUnidadMedida::class,
        ];
    }
}
