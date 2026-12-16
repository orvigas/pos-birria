<?php

declare(strict_types=1);

namespace Database\Factories\Pos;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TurnoCaja> */
class TurnoCajaFactory extends Factory
{
    protected $model = TurnoCaja::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'terminal_id' => Terminal::factory(),
            'usuario_apertura_id' => Usuario::factory(),
            'usuario_cierre_id' => null,
            'horario_id' => Horario::factory(),
            'fondo_inicial_mxn' => '500.00',
            'efectivo_contado_cierre_mxn' => null,
            'estado' => EstadoTurnoCaja::Abierto,
            'abierto_en' => now(),
            'cerrado_en' => null,
            'notas' => null,
        ];
    }
}
