<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MotivoCancelacion extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'pos.motivos_cancelacion';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'nombre',
        'reingresa_stock_default',
        'activo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'reingresa_stock_default' => 'boolean',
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
