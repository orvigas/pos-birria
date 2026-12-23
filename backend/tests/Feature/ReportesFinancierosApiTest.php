<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Catalogo\Enums\TipoProducto;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Finanzas\Actions\RegistrarGastoAction;
use App\Modules\Finanzas\Actions\RegistrarMermaAction;
use App\Modules\Finanzas\Jobs\EnviarReporteFinancieroCorreoJob;
use App\Modules\Finanzas\Mail\ReporteFinancieroMailable;
use App\Modules\Finanzas\Models\GastoCategoria;
use App\Modules\Finanzas\Models\GastoTipo;
use App\Modules\Finanzas\Models\MermaMotivo;
use App\Modules\Finanzas\Models\Periodicidad;
use App\Modules\Inventario\Actions\RegistrarMovimientoInventarioAction;
use App\Modules\Inventario\Enums\TipoMovimientoInventario;
use App\Modules\Inventario\Models\Insumo;
use App\Modules\Inventario\Models\InsumoCategoria;
use App\Modules\Inventario\Models\UnidadMedida;
use App\Modules\Pos\Enums\EstadoTurnoCaja;
use App\Modules\Pos\Models\CanalVenta;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\MetodoPago;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Models\OrdenItem;
use App\Modules\Pos\Models\OrdenPago;
use App\Modules\Pos\Models\TurnoCaja;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportesFinancierosApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $gerente;

    private Usuario $cajero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);

        $this->gerente = Usuario::factory()->create();
        $this->gerente->assignRole('gerente');

        $this->cajero = Usuario::factory()->create();
        $this->cajero->assignRole('cajero');
    }

    public function test_cajero_no_puede_ver_reportes_financieros(): void
    {
        $this->actingAs($this->cajero, 'sanctum')
            ->getJson('/api/v1/finanzas/reportes/resumen')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');
    }

    public function test_resumen_pnl_exacto_bcmath_y_exportacion_csv_utf8(): void
    {
        /** @var object{hoy: string} $fechaDb */
        $fechaDb = DB::selectOne('SELECT CURRENT_DATE::text AS hoy');
        $hoy = $fechaDb->hoy;
        $horario = Horario::query()->create([
            'nombre' => 'Turno Reportes',
            'hora_inicio' => '08:00:00',
            'hora_fin' => '18:00:00',
            'activo' => true,
        ]);
        $terminal = Terminal::query()->where('codigo', 'CAJA-01')->firstOrFail();
        $turno = TurnoCaja::query()->create([
            'terminal_id' => $terminal->id,
            'usuario_apertura_id' => $this->gerente->id,
            'horario_id' => $horario->id,
            'fondo_inicial_mxn' => '500.00',
            'estado' => EstadoTurnoCaja::Abierto,
        ]);

        $canalMesa = CanalVenta::query()->where('codigo', 'MESA')->firstOrFail();
        $cobrada = EstadoOrden::query()->where('codigo', 'COBRADA')->firstOrFail();
        $efectivo = MetodoPago::query()->where('es_efectivo', true)->firstOrFail();

        $taco = Producto::query()->create([
            'sku' => 'REP-TACO-01',
            'tipo' => TipoProducto::Simple,
            'nombre' => 'Taco Reporte',
            'precio_base_mxn' => '100.00',
            'tasa_iva' => '0.0000',
            'activo' => true,
        ]);

        // Venta: $300.00
        $orden = Orden::query()->create([
            'client_uuid' => (string) Str::uuid(),
            'folio' => 'REP-001',
            'turno_caja_id' => $turno->id,
            'canal_venta_id' => $canalMesa->id,
            'estado_id' => $cobrada->id,
            'usuario_id' => $this->gerente->id,
            'subtotal_mxn' => '300.00',
            'impuestos_mxn' => '0.00',
            'descuento_mxn' => '0.00',
            'total_mxn' => '300.00',
            'cobrado_en' => now(),
        ]);
        OrdenItem::query()->create([
            'orden_id' => $orden->id,
            'producto_id' => $taco->id,
            'nombre_snapshot' => $taco->nombre,
            'cantidad' => 3,
            'precio_unitario_mxn' => '100.00',
            'tasa_iva_snapshot' => '0.0000',
        ]);
        OrdenPago::query()->create([
            'orden_id' => $orden->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '300.00',
            'monto_recibido_mxn' => '300.00',
            'usuario_id' => $this->gerente->id,
        ]);

        // Costo de insumos vendidos: 100g * $0.50 = $50.00
        $cat = InsumoCategoria::query()->firstOrFail();
        $gramo = UnidadMedida::query()->where('codigo', 'g')->firstOrFail();
        $insumo = Insumo::query()->create([
            'categoria_id' => $cat->id,
            'unidad_base_id' => $gramo->id,
            'nombre' => 'Carne Reporte',
            'costo_unitario_promedio_mxn' => '0.5000',
        ]);
        app(RegistrarMovimientoInventarioAction::class)->execute(
            $insumo,
            TipoMovimientoInventario::SalidaVentaPos,
            '-100.0000',
            '0.5000',
        );

        // Merma: 20g * $0.50 = $10.00
        $motivo = MermaMotivo::query()->firstOrFail();
        app(RegistrarMermaAction::class)->registrarMermaInsumo(
            $insumo,
            $motivo->id,
            '20.0000',
            $gramo->id,
            $this->gerente->id,
        );

        // Gasto fijo: $40.00, Gasto variable: $20.00
        $catGasto = GastoCategoria::query()->firstOrFail();
        $tipoFijo = GastoTipo::query()->where('nombre', 'Fijo')->firstOrFail();
        $tipoVar = GastoTipo::query()->where('nombre', 'Variable')->firstOrFail();
        $unico = Periodicidad::query()->where('nombre', 'Único')->firstOrFail();

        $gastoAction = app(RegistrarGastoAction::class);
        $gastoAction->execute([
            'fecha' => $hoy,
            'concepto' => 'Renta diaria',
            'categoria_id' => $catGasto->id,
            'tipo_gasto_id' => $tipoFijo->id,
            'periodicidad_id' => $unico->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '40.00',
        ], $this->gerente->id);
        $gastoAction->execute([
            'fecha' => $hoy,
            'concepto' => 'Hielo',
            'categoria_id' => $catGasto->id,
            'tipo_gasto_id' => $tipoVar->id,
            'periodicidad_id' => $unico->id,
            'metodo_pago_id' => $efectivo->id,
            'monto_mxn' => '20.00',
        ], $this->gerente->id);

        // Utilidad bruta: 300 - 50 = 250.00
        // Utilidad neta: 250 - 10 (merma) - 60 (gastos) = 180.00 (60.00%)
        $this->actingAs($this->gerente, 'sanctum')
            ->getJson("/api/v1/finanzas/reportes/resumen?desde={$hoy}&hasta={$hoy}")
            ->assertOk()
            ->assertJsonPath('data.pnl.ventas_totales_mxn', '300.00')
            ->assertJsonPath('data.pnl.costo_insumos_mxn', '50.00')
            ->assertJsonPath('data.pnl.utilidad_bruta_mxn', '250.00')
            ->assertJsonPath('data.pnl.mermas_mxn', '10.00')
            ->assertJsonPath('data.pnl.gastos_fijos_mxn', '40.00')
            ->assertJsonPath('data.pnl.gastos_variables_mxn', '20.00')
            ->assertJsonPath('data.pnl.utilidad_neta_mxn', '180.00')
            ->assertJsonPath('data.pnl.margen_neto_porcentaje', '60.00')
            ->assertJsonPath('data.top_productos.0.nombre', 'Taco Reporte')
            ->assertJsonStructure([
                'links' => ['self', 'exportar_resumen_csv', 'exportar_ventas_csv', 'exportar_gastos_csv', 'exportar_mermas_csv'],
            ]);

        // Exportación CSV UTF-8 con BOM
        $csvRes = $this->actingAs($this->gerente, 'sanctum')
            ->get("/api/v1/finanzas/reportes/exportar-csv?desde={$hoy}&hasta={$hoy}&tipo=resumen");
        $csvRes->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csvRes->headers->get('Content-Type'));
        $contenido = $csvRes->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $contenido);
        $this->assertStringContainsString('180.00', $contenido);
    }

    public function test_enviar_reporte_por_correo_encola_para_gerente_y_admin_ignora_email_inyectado_y_audita(): void
    {
        Queue::fake();

        /** @var object{hoy: string} $fechaDb */
        $fechaDb = DB::selectOne('SELECT CURRENT_DATE::text AS hoy');
        $hoy = $fechaDb->hoy;

        // Gerente intenta inyectar otro correo en el body -> debe enviarse exclusivamente al suyo
        $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                'desde' => $hoy,
                'hasta' => $hoy,
                'tipos' => ['resumen', 'ventas'],
                'email' => 'atacante@evil.com',
                'destinatario' => 'atacante@evil.com',
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.encolado', true)
            ->assertJsonPath('data.destinatario', mb_strtolower((string) $this->gerente->email))
            ->assertJsonPath('data.tipos', ['resumen', 'ventas']);

        Queue::assertPushed(EnviarReporteFinancieroCorreoJob::class, function (EnviarReporteFinancieroCorreoJob $job) use ($hoy): bool {
            return $job->destinatarioEmail === mb_strtolower((string) $this->gerente->email)
                && $job->desde === $hoy
                && $job->hasta === $hoy
                && $job->tipos === ['resumen', 'ventas'];
        });

        $this->assertDatabaseHas('auditoria.audit_logs', [
            'usuario_id' => $this->gerente->id,
            'modulo' => 'finanzas',
            'accion' => 'reporte_enviado_correo',
            'paso' => 'encolado',
            'estado' => EstadoAuditLog::Ok->value,
        ]);

        // Administrador también puede enviarse reportes
        $admin = Usuario::factory()->create(['email' => 'orlando@birriaelmuneco.com']);
        $admin->assignRole('administrador');

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                'desde' => $hoy,
                'hasta' => $hoy,
                'tipos' => ['resumen', 'ventas', 'gastos', 'mermas'],
            ])
            ->assertStatus(202)
            ->assertJsonPath('data.destinatario', 'orlando@birriaelmuneco.com');
    }

    public function test_enviar_reporte_por_correo_rechaza_cajero_rango_excedido_y_tipos_invalidos(): void
    {
        Queue::fake();
        /** @var object{hoy: string} $fechaDb */
        $fechaDb = DB::selectOne('SELECT CURRENT_DATE::text AS hoy');
        $hoy = $fechaDb->hoy;

        // Cajero -> 403
        $this->actingAs($this->cajero, 'sanctum')
            ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                'desde' => $hoy,
                'hasta' => $hoy,
                'tipos' => ['resumen'],
            ])
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');

        // Rango > 366 días -> 422
        $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                'desde' => '2024-01-01',
                'hasta' => '2026-01-01',
                'tipos' => ['resumen'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'RANGO_MAXIMO_EXCEDIDO');

        // Tipos inválidos -> 422
        $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                'desde' => $hoy,
                'hasta' => $hoy,
                'tipos' => ['inventario_secreto'],
            ])
            ->assertStatus(422);

        Queue::assertNotPushed(EnviarReporteFinancieroCorreoJob::class);
    }

    public function test_job_enviar_reporte_financiero_adjunta_csvs_y_renderiza_pnl(): void
    {
        Mail::fake();
        /** @var object{hoy: string} $fechaDb */
        $fechaDb = DB::selectOne('SELECT CURRENT_DATE::text AS hoy');
        $hoy = $fechaDb->hoy;

        $job = new EnviarReporteFinancieroCorreoJob(
            destinatarioEmail: (string) $this->gerente->email,
            destinatarioNombre: (string) $this->gerente->nombre,
            desde: $hoy,
            hasta: $hoy,
            tipos: ['resumen', 'ventas', 'gastos', 'mermas'],
        );

        app()->call([$job, 'handle']);

        Mail::assertSent(ReporteFinancieroMailable::class, function (ReporteFinancieroMailable $mail) use ($hoy): bool {
            $html = $mail->render();
            $attachments = $mail->attachments();

            return $mail->hasTo((string) $this->gerente->email)
                && str_contains($html, "Reporte Financiero ({$hoy} a {$hoy})")
                && str_contains($html, 'Ventas totales')
                && count($attachments) === 4;
        });
    }

    public function test_enviar_reporte_rechaza_usuario_sin_correo_valido_y_aplica_rate_limit_429(): void
    {
        Queue::fake();
        /** @var object{hoy: string} $fechaDb */
        $fechaDb = DB::selectOne('SELECT CURRENT_DATE::text AS hoy');
        $hoy = $fechaDb->hoy;

        $sinCorreo = Usuario::factory()->create(['email' => 'correo-invalido']);
        $sinCorreo->assignRole('gerente');

        $this->actingAs($sinCorreo, 'sanctum')
            ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                'desde' => $hoy,
                'hasta' => $hoy,
                'tipos' => ['resumen'],
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'USUARIO_SIN_CORREO');

        // Rate limit: 5 solicitudes por minuto permitidas, 6ta devuelve 429
        for ($i = 1; $i <= 5; $i++) {
            $this->actingAs($this->gerente, 'sanctum')
                ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                    'desde' => $hoy,
                    'hasta' => $hoy,
                    'tipos' => ['resumen'],
                ])
                ->assertStatus(202);
        }

        $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/finanzas/reportes/enviar-correo', [
                'desde' => $hoy,
                'hasta' => $hoy,
                'tipos' => ['resumen'],
            ])
            ->assertStatus(429);
    }
}
