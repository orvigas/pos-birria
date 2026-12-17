<?php

declare(strict_types=1);

namespace App\Modules\Inventario\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;

class Proveedor extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'inventario.proveedores';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = ['nombre', 'telefono', 'activo'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }
}
