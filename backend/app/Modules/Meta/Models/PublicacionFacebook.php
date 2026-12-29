<?php

declare(strict_types=1);

namespace App\Modules\Meta\Models;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property ?int $producto_id
 * @property ?int $usuario_id
 * @property string $mensaje
 * @property ?string $imagen_url
 * @property string $estado
 * @property ?Carbon $programado_para
 * @property ?string $fb_post_id
 * @property ?string $permalink_url
 * @property bool $con_imagen
 * @property ?string $error_mensaje
 * @property ?Carbon $publicado_en
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property-read ?Producto $producto
 * @property-read ?Usuario $usuario
 */
class PublicacionFacebook extends Model
{
    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_PROGRAMADA = 'programada';

    public const ESTADO_PUBLICADA = 'publicada';

    public const ESTADO_ERROR = 'error';

    protected $table = 'meta.publicaciones_facebook';

    /** @var list<string> */
    protected $fillable = [
        'producto_id',
        'usuario_id',
        'mensaje',
        'imagen_url',
        'estado',
        'programado_para',
        'fb_post_id',
        'permalink_url',
        'con_imagen',
        'error_mensaje',
        'publicado_en',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'producto_id' => 'integer',
            'usuario_id' => 'integer',
            'con_imagen' => 'boolean',
            'programado_para' => 'datetime',
            'publicado_en' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Producto, $this> */
    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}
