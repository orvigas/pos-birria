<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $nombre
 */
class GastoCategoria extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'finanzas.gasto_categorias';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['nombre'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }
}
