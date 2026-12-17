<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

final class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SeguridadBaseSeeder::class);
    }

    public function test_login_exitoso_devuelve_token_sanctum_roles_terminal_y_audita(): void
    {
        $usuario = Usuario::factory()->create([
            'email' => 'cajero@birriaelmuneco.com',
            'password_hash' => 'SecretPass2026!',
        ]);
        $usuario->assignRole('cajero');

        $response = $this->withHeader('X-Correlation-ID', 'corr-login-ok')
            ->postJson('/api/v1/auth/login', [
                'email' => 'cajero@birriaelmuneco.com',
                'password' => 'SecretPass2026!',
                'terminal_codigo' => 'CAJA-01',
            ]);

        $response
            ->assertOk()
            ->assertHeader('X-Correlation-ID', 'corr-login-ok')
            ->assertJsonPath('data.usuario.email', 'cajero@birriaelmuneco.com')
            ->assertJsonPath('data.usuario.roles.0', 'cajero')
            ->assertJsonPath('data.terminal.codigo', 'CAJA-01');

        $permisos = $response->json('data.usuario.permisos');
        $this->assertIsArray($permisos);
        $this->assertContains('pos.ordenes.crear', $permisos);

        $token = $response->json('data.token');
        $this->assertIsString($token);
        $this->assertNotEmpty($token);

        $this->assertDatabaseHas('auditoria.audit_logs', [
            'correlation_id' => 'corr-login-ok',
            'usuario_id' => $usuario->id,
            'modulo' => 'seguridad',
            'accion' => 'login',
            'estado' => EstadoAuditLog::Ok->value,
        ]);

        // /me con token y logout
        $me = $this->withToken($token)->getJson('/api/v1/auth/me');
        $me->assertOk()->assertJsonPath('data.usuario.id', $usuario->id);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertNoContent();
        $this->assertSame(0, $usuario->tokens()->count());
    }

    public function test_login_falla_con_credenciales_invalidas_o_usuario_inactivo(): void
    {
        $inactivo = Usuario::factory()->inactivo()->create([
            'email' => 'inactivo@birriaelmuneco.com',
            'password_hash' => 'SecretPass2026!',
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'inactivo@birriaelmuneco.com',
            'password' => 'Incorrecta',
            'terminal_codigo' => 'CAJA-01',
        ])->assertUnauthorized();

        $this->postJson('/api/v1/auth/login', [
            'email' => $inactivo->email,
            'password' => 'SecretPass2026!',
            'terminal_codigo' => 'CAJA-01',
        ])->assertForbidden();

        $terminalInactiva = Terminal::factory()->create(['codigo' => 'CAJA-OFF', 'activa' => false]);
        $activo = Usuario::factory()->create(['password_hash' => 'SecretPass2026!']);
        $this->postJson('/api/v1/auth/login', [
            'email' => $activo->email,
            'password' => 'SecretPass2026!',
            'terminal_codigo' => $terminalInactiva->codigo,
        ])->assertForbidden();
    }

    public function test_verificar_pin_valida_supervisor_y_aplica_rate_limit(): void
    {
        $cajero = Usuario::factory()->conPin('1111')->create();
        $cajero->assignRole('cajero');

        $gerente = Usuario::factory()->conPin('7391')->create(['nombre' => 'Gerente Turno']);
        $gerente->assignRole('gerente');

        $this->actingAs($cajero, 'sanctum');

        // PIN de cajero NO autoriza
        $this->postJson('/api/v1/auth/verificar-pin', [
            'pin' => '1111',
            'motivo' => 'Prueba',
        ])->assertForbidden();

        // PIN de gerente SÍ autoriza
        $this->postJson('/api/v1/auth/verificar-pin', [
            'pin' => '7391',
            'motivo' => 'Autorizar retiro',
        ])->assertOk()
            ->assertJsonPath('data.autorizado', true)
            ->assertJsonPath('data.autorizador.id', $gerente->id);

        // Rate limit tras 5 intentos fallidos
        RateLimiter::clear('verificar-pin:'.$cajero->id);
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/verificar-pin', ['pin' => '9999'])->assertForbidden();
        }
        $this->postJson('/api/v1/auth/verificar-pin', ['pin' => '9999'])->assertTooManyRequests();

        $this->assertTrue(
            AuditLog::query()->where('accion', 'verificar_pin')->where('estado', EstadoAuditLog::Denegado)->exists(),
        );
    }
}
