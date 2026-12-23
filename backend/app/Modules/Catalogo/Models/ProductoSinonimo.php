<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $producto_id
 * @property string $sinonimo Minúsculas y sin acentos
 */
class ProductoSinonimo extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'catalogo.producto_sinonimos';

    protected $dateFormat = 'Y-m-d H:i:sP';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['producto_id', 'sinonimo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['producto_id' => 'integer'];
    }
}
