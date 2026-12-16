<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HorarioDia extends Model
{
    protected $table = 'catalogo.horario_dias';

    public $timestamps = false;

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = [
        'horario_id',
        'dia_semana',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'dia_semana' => 'integer',
        ];
    }

    /** @return BelongsTo<Horario, $this> */
    public function horario(): BelongsTo
    {
        return $this->belongsTo(Horario::class, 'horario_id');
    }
}
