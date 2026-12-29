<?php

declare(strict_types=1);

namespace App\Modules\Marketing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $wa_id
 * @property ?string $nombre
 * @property string $codigo_referido
 * @property ?int $referido_por_cliente_id
 * @property Carbon $opt_in_en
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
class ClienteClub extends Model
{
    protected $table = 'marketing.clientes_club';

    /** @var list<string> */
    protected $fillable = [
        'wa_id',
        'nombre',
        'codigo_referido',
        'referido_por_cliente_id',
        'opt_in_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'opt_in_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<self, $this> */
    public function referente(): BelongsTo
    {
        return $this->belongsTo(self::class, 'referido_por_cliente_id');
    }

    /** @return HasMany<Cupon, $this> */
    public function cupones(): HasMany
    {
        return $this->hasMany(Cupon::class, 'cliente_club_id');
    }
}
