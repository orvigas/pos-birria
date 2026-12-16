<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Database\Factories\Seguridad\TerminalFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(TerminalFactory::class)]
class Terminal extends Model
{
    /** @use HasFactory<TerminalFactory> */
    use Auditable, Blameable, HasFactory, HasSpanishSoftDeletes;

    protected $table = 'seguridad.terminales';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'codigo',
        'nombre',
        'activa',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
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
