<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenComprobantePago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\PosBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurgarComprobantesCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(PosBaseSeeder::class);
        Storage::fake('local');
    }

    public function test_purga_solo_comprobantes_antiguos_de_ordenes_no_pendientes(): void
    {
        $horario = Horario::query()->create([
            'nombre' => 'Turno',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '16:00:00',
            'activo' => true,
        ]);
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $user = Usuario::factory()->create();
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $user->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        $canal = CanalVenta::query()->where('codigo', 'WHATSAPP')->firstOrFail();
        $cobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();
        $pendiente = EstadoOrden::query()->where('codigo', 'PENDIENTE_PAGO')->firstOrFail();

        $ordenViejaCobrada = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'ORD-OLD-1',
            'turno_caja_id' => $turno->id,
            'usuario_id' => $user->id,
            'canal_venta_id' => $canal->id,
            'estado_id' => $cobrada->id,
            'subtotal_mxn' => '100.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '100.00',
        ]);

        $ordenViejaPendiente = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'ORD-OLD-PEND',
            'turno_caja_id' => $turno->id,
            'usuario_id' => $user->id,
            'canal_venta_id' => $canal->id,
            'estado_id' => $pendiente->id,
            'subtotal_mxn' => '100.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '100.00',
        ]);

        Storage::disk('local')->put('comprobantes/old_cobrada.png', 'old-bytes');
        Storage::disk('local')->put('comprobantes/old_pendiente.png', 'pend-bytes');
        Storage::disk('local')->put('comprobantes/reciente.png', 'new-bytes');

        $cOld = OrdenComprobantePago::query()->create([
            'orden_id' => $ordenViejaCobrada->id,
            'disco' => 'local',
            'ruta' => 'comprobantes/old_cobrada.png',
            'mime_type' => 'image/png',
            'tamano_bytes' => 9,
            'hash_sha256' => hash('sha256', 'old-bytes'),
            'estado' => 'aprobado',
        ]);
        $cOld->forceFill(['creado_en' => now()->subDays(120)])->save();

        $cPend = OrdenComprobantePago::query()->create([
            'orden_id' => $ordenViejaPendiente->id,
            'disco' => 'local',
            'ruta' => 'comprobantes/old_pendiente.png',
            'mime_type' => 'image/png',
            'tamano_bytes' => 10,
            'hash_sha256' => hash('sha256', 'pend-bytes'),
            'estado' => 'pendiente',
        ]);
        $cPend->forceFill(['creado_en' => now()->subDays(120)])->save();

        OrdenComprobantePago::query()->create([
            'orden_id' => $ordenViejaCobrada->id,
            'disco' => 'local',
            'ruta' => 'comprobantes/reciente.png',
            'mime_type' => 'image/png',
            'tamano_bytes' => 9,
            'hash_sha256' => hash('sha256', 'new-bytes'),
            'estado' => 'rechazado',
        ]);

        $this->artisan('pos:purgar-comprobantes --dias=90')->assertExitCode(0);

        Storage::disk('local')->assertMissing('comprobantes/old_cobrada.png');
        Storage::disk('local')->assertExists('comprobantes/old_pendiente.png');
        Storage::disk('local')->assertExists('comprobantes/reciente.png');
    }
}
