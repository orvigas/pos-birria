<?php

declare(strict_types=1);

namespace App\Modules\Seguridad\Models;

use Database\Factories\Seguridad\TerminalFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[UseFactory(TerminalFactory::class)]
class Terminal extends Model
{
    /** @use HasFactory<TerminalFactory> */
    use HasFactory;

    protected $table = 'seguridad.terminales';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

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
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActivas(Builder $query): void
    {
        $query->where('activa', true);
    }
}
