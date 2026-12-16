<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Seguridad\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class AuditoriaDataLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_log_persiste_payload_jsonb_enum_y_relacion_usuario(): void
    {
        $usuario = Usuario::factory()->create();

        $log = AuditLog::factory()->create([
            'correlation_id' => 'corr-tkt-002-001',
            'usuario_id' => $usuario->id,
            'rol_snapshot' => 'gerente',
            'modulo' => 'pos',
            'accion' => 'cancelar_orden',
            'paso' => 'validacion_pin',
            'estado' => EstadoAuditLog::Ok,
            'payload' => ['orden_id' => 42, 'motivo' => 'Error de captura'],
            'ip_address' => '192.168.1.50',
        ]);

        $recuperado = AuditLog::query()->porCorrelation('corr-tkt-002-001')->firstOrFail();

        $this->assertSame($log->id, $recuperado->id);
        $this->assertSame(EstadoAuditLog::Ok, $recuperado->estado);
        $this->assertEquals(['orden_id' => 42, 'motivo' => 'Error de captura'], $recuperado->payload);
        $this->assertSame($usuario->id, $recuperado->usuario?->id);
        $this->assertCount(1, $usuario->auditLogs);
    }

    public function test_audit_log_rechaza_estado_invalido_por_check_constraint(): void
    {
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('chk_audit_logs_estado');

        DB::table('auditoria.audit_logs')->insert([
            'correlation_id' => 'corr-invalido',
            'modulo' => 'seguridad',
            'accion' => 'login',
            'paso' => 'check',
            'estado' => 'invalido',
        ]);
    }
}
