<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Database\Factories\Pos\MesaFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(MesaFactory::class)]
class Mesa extends Model
{
    /** @use HasFactory<MesaFactory> */
    use Auditable, Blameable, HasFactory, HasSpanishSoftDeletes;

    protected $table = 'pos.mesas';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'codigo',
        'nombre',
        'capacidad',
        'activa',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'capacidad' => 'integer',
            'activa' => 'boolean',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActivas(Builder $query): void
    {
        $query->where('activa', true);
    }
}
