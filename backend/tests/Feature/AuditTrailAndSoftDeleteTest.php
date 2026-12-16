<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

final class AuditTrailAndSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_soft_delete_y_blameable_persisten_fechas_y_autores_y_limpian_al_restaurar(): void
    {
        $actor = Usuario::factory()->create(['nombre' => 'Admin Auditor']);
        $this->actingAs($actor, 'sanctum');

        $producto = Producto::factory()->create([
            'sku' => 'BIR-001',
            'nombre' => 'Taco Especial Auditado',
            'precio_base_mxn' => '35.00',
        ]);

        $this->assertNotNull($producto->creado_en);
        $this->assertNotNull($producto->actualizado_en);
        $this->assertNull($producto->eliminado_en);
        $this->assertSame($actor->id, $producto->creado_por_id);
        $this->assertSame($actor->id, $producto->actualizado_por_id);
        $this->assertNull($producto->eliminado_por_id);

        // Actualización
        $producto->update(['precio_base_mxn' => '40.00']);
        $producto->refresh();
        $this->assertSame($actor->id, $producto->actualizado_por_id);

        // Soft Delete (eliminado_por_id debe persistirse en la misma transacción/UPDATE)
        $producto->delete();
        $eliminado = Producto::withTrashed()->findOrFail($producto->id);
        $this->assertNotNull($eliminado->eliminado_en);
        $this->assertSame($actor->id, $eliminado->eliminado_por_id);
        $this->assertNull(Producto::query()->find($producto->id));

        // Restauración (debe limpiar eliminado_en y eliminado_por_id)
        $eliminado->restore();
        $restaurado = Producto::query()->findOrFail($producto->id);
        $this->assertNull($restaurado->eliminado_en);
        $this->assertNull($restaurado->eliminado_por_id);
    }

    public function test_indice_unico_parcial_permite_recrear_registro_tras_soft_delete(): void
    {
        $producto = Producto::factory()->create([
            'sku' => 'REUSA-01',
            'nombre' => 'Agua Horchata 1L',
        ]);
        $producto->delete();

        $nuevo = Producto::factory()->create([
            'sku' => 'REUSA-01',
            'nombre' => 'Agua Horchata 1L',
        ]);

        $this->assertNotSame($producto->id, $nuevo->id);
        $this->assertSame(2, Producto::withTrashed()->where('sku', 'REUSA-01')->count());
        $this->assertSame(1, Producto::query()->where('sku', 'REUSA-01')->count());

        // Pero dos activos con el mismo SKU deben seguir fallando
        $this->expectException(QueryException::class);
        Producto::factory()->create(['sku' => 'REUSA-01', 'nombre' => 'Otro Nombre']);
    }

    public function test_force_delete_esta_bloqueado_en_entidades_maestras(): void
    {
        $categoria = Categoria::factory()->create(['nombre' => 'Protegida']);

        $this->expectException(LogicException::class);
        $categoria->forceDelete();
    }

    public function test_auditable_registra_diffs_sin_secretos_y_sin_duplicar_en_restore(): void
    {
        $this->seed(SeguridadBaseSeeder::class);

        $actor = Usuario::factory()->create(['nombre' => 'Supervisor']);
        $actor->assignRole('gerente');
        $this->actingAs($actor, 'sanctum');

        Context::add('correlation_id', 'corr-audit-001');
        Context::add('ip_address', '10.0.0.25');
        Context::add('user_agent', 'POS-Tablet/1.0');

        $objetivo = Usuario::factory()->conPin('5555')->create([
            'nombre' => 'Cajero Uno',
            'password_hash' => 'ClavePrivada123!',
        ]);
        $objetivo->update(['nombre' => 'Cajero Uno Editado']);
        $objetivo->delete();
        $objetivo->restore();

        $logs = AuditLog::query()
            ->where('entidad', 'seguridad.usuarios')
            ->where('entidad_id', (string) $objetivo->id)
            ->orderBy('id')
            ->get();

        // Exactamente 4 eventos: created, updated, deleted, restored (sin updated duplicado en restore)
        $this->assertSame(['created', 'updated', 'deleted', 'restored'], $logs->pluck('accion')->all());

        // Ningún log debe contener password_hash ni pin_hash
        foreach ($logs as $log) {
            $this->assertSame('corr-audit-001', $log->correlation_id);
            $this->assertSame($actor->id, $log->usuario_id);
            $this->assertSame('10.0.0.25', $log->ip_address);
            $this->assertSame('POS-Tablet/1.0', $log->user_agent);
            $this->assertArrayNotHasKey('password_hash', $log->valores_nuevos ?? []);
            $this->assertArrayNotHasKey('pin_hash', $log->valores_nuevos ?? []);
            $this->assertArrayNotHasKey('password_hash', $log->valores_anteriores ?? []);
            $this->assertArrayNotHasKey('pin_hash', $log->valores_anteriores ?? []);
        }

        // El diff de update solo contiene el campo modificado
        $updateLog = $logs->firstWhere('accion', 'updated');
        $this->assertNotNull($updateLog);
        $this->assertSame(['nombre' => 'Cajero Uno'], $updateLog->valores_anteriores);
        $this->assertSame(['nombre' => 'Cajero Uno Editado'], $updateLog->valores_nuevos);
    }

    public function test_audit_logs_es_inmutable_en_eloquent_y_en_postgresql(): void
    {
        $log = AuditLog::factory()->create([
            'estado' => EstadoAuditLog::Info,
            'entidad' => 'catalogo.productos',
            'entidad_id' => '99',
        ]);

        // 1. Capa Eloquent bloquea update y delete
        try {
            $log->update(['accion' => 'manipulado']);
            $this->fail('Eloquent debió bloquear UPDATE en AuditLog');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        try {
            $log->delete();
            $this->fail('Eloquent debió bloquear DELETE en AuditLog');
        } catch (LogicException) {
            $this->addToAssertionCount(1);
        }

        // 2. Capa PostgreSQL (trigger) bloquea SQL directo
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('inmutable');
        DB::table('auditoria.audit_logs')->where('id', $log->id)->update(['accion' => 'hack']);
    }

    public function test_audit_log_resuelve_usuario_y_terminal_eliminados_logicamente(): void
    {
        $usuario = Usuario::factory()->create();
        $terminal = Terminal::factory()->create();

        $log = AuditLog::factory()->create([
            'usuario_id' => $usuario->id,
            'terminal_id' => $terminal->id,
        ]);

        $usuario->delete();
        $terminal->delete();

        $cargado = AuditLog::query()->with(['usuario', 'terminal'])->findOrFail($log->id);
        $this->assertSame($usuario->id, $cargado->usuario?->id);
        $this->assertSame($terminal->id, $cargado->terminal?->id);
    }
}
