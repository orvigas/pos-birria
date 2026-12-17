<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\Models;

use App\Modules\Auditoria\Concerns\Auditable;
use App\Modules\Auditoria\Concerns\Blameable;
use App\Modules\Auditoria\Concerns\HasSpanishSoftDeletes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property string $disco
 * @property string $ruta
 * @property ?string $nombre_original
 * @property string $mime_type
 * @property int $tamano_bytes
 * @property ?int $ancho_px
 * @property ?int $alto_px
 * @property ?string $texto_alternativo
 * @property ?string $hash_sha256
 * @property-read ProductoImagen|null $pivot
 */
class Imagen extends Model
{
    use Auditable, Blameable, HasSpanishSoftDeletes;

    protected $table = 'catalogo.imagenes';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'disco',
        'ruta',
        'nombre_original',
        'mime_type',
        'tamano_bytes',
        'ancho_px',
        'alto_px',
        'texto_alternativo',
        'hash_sha256',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'tamano_bytes' => 'integer',
            'ancho_px' => 'integer',
            'alto_px' => 'integer',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
            'eliminado_en' => 'datetime',
        ];
    }

    public function urlPublica(): string
    {
        return Storage::disk($this->disco)->url($this->ruta);
    }

    /** @return BelongsToMany<Producto, $this, ProductoImagen> */
    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'catalogo.producto_imagenes', 'imagen_id', 'producto_id')
            ->using(ProductoImagen::class)
            ->withPivot(['es_principal', 'orden_display'])
            ->withTimestamps('creado_en', 'actualizado_en');
    }
}
