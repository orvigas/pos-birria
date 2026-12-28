<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Factories\Pos\TurnoCajaFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $terminal_id
 * @property int $usuario_apertura_id
 * @property ?int $usuario_cierre_id
 * @property int $horario_id
 * @property string $fondo_inicial_mxn
 * @property ?string $efectivo_contado_cierre_mxn
 * @property EstadoTurnoCaja $estado
 * @property ?Carbon $abierto_en
 * @property ?Carbon $cerrado_en
 * @property ?string $notas
 */
#[UseFactory(TurnoCajaFactory::class)]
class TurnoCaja extends Model
{
    /** @use HasFactory<TurnoCajaFactory> */
    use HasFactory;

    protected $table = 'pos.turnos_caja';

    public const CREATED_AT = 'creado_en';

    public const UPDATED_AT = 'actualizado_en';

    /** @var list<string> */
    protected $fillable = [
        'terminal_id',
        'usuario_apertura_id',
        'usuario_cierre_id',
        'horario_id',
        'fondo_inicial_mxn',
        'efectivo_contado_cierre_mxn',
        'estado',
        'abierto_en',
        'cerrado_en',
        'notas',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'fondo_inicial_mxn' => 'decimal:2',
            'efectivo_contado_cierre_mxn' => 'decimal:2',
            'estado' => EstadoTurnoCaja::class,
            'abierto_en' => 'datetime',
            'cerrado_en' => 'datetime',
            'creado_en' => 'datetime',
            'actualizado_en' => 'datetime',
        ];
    }

    /** @return BelongsTo<Terminal, $this> */
    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class, 'terminal_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuarioApertura(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_apertura_id')->withTrashed();
    }

    /** @return BelongsTo<Usuario, $this> */
    public function usuarioCierre(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_cierre_id')->withTrashed();
    }

    /** @return BelongsTo<Horario, $this> */
    public function horario(): BelongsTo
    {
        return $this->belongsTo(Horario::class, 'horario_id')->withTrashed();
    }

    /** @return HasMany<CajaMovimiento, $this> */
    public function movimientos(): HasMany
    {
        return $this->hasMany(CajaMovimiento::class, 'turno_caja_id');
    }

    /** @return HasMany<Orden, $this> */
    public function ordenes(): HasMany
    {
        return $this->hasMany(Orden::class, 'turno_caja_id');
    }

    /** @return HasOne<TurnoCierreAnticipado, $this> */
    public function cierreAnticipado(): HasOne
    {
        return $this->hasOne(TurnoCierreAnticipado::class, 'turno_caja_id');
    }
}
