<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrdenComprobantePago extends Model
{
    protected $table = 'pos.orden_comprobantes_pago';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'orden_id',
        'disco',
        'ruta',
        'mime_type',
        'tamano_bytes',
        'hash_sha256',
        'wa_media_id',
        'estado',
        'validado_por_id',
        'validado_en',
        'motivo_rechazo',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'orden_id' => 'integer',
            'tamano_bytes' => 'integer',
            'validado_por_id' => 'integer',
            'validado_en' => 'datetime',
            'creado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Orden, $this> */
    public function orden(): BelongsTo
    {
        return $this->belongsTo(Orden::class, 'orden_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function validadoPor(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'validado_por_id')->withTrashed();
    }
}
