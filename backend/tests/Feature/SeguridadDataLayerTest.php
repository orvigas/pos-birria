<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Seguridad\Models\PersonalAccessToken;
use App\Modules\Seguridad\Models\Terminal;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class SeguridadDataLayerTest extends TestCase
{
    use RefreshDatabase;

    public function test_usuario_hashea_password_y_verifica_pin_y_oculta_secretos(): void
    {
        $usuario = Usuario::factory()->create([
            'email' => 'gerente@birriaelmuneco.com',
            'password_hash' => 'SecretoSuper2026!',
        ]);
        $usuario->establecerPin('4829');
        $usuario->save();

        $usuario->refresh();

        $this->assertSame('password_hash', $usuario->getAuthPasswordName());
        $this->assertTrue(Hash::check('SecretoSuper2026!', $usuario->getAuthPassword()));
        $this->assertTrue($usuario->verificarPin('4829'));
        $this->assertFalse($usuario->verificarPin('0000'));

        $serializado = $usuario->toArray();
        $this->assertArrayNotHasKey('password_hash', $serializado);
        $this->assertArrayNotHasKey('pin_hash', $serializado);
    }

    public function test_usuario_exige_email_unico(): void
    {
        Usuario::factory()->create(['email' => 'duplicado@birriaelmuneco.com']);

        $this->expectException(QueryException::class);

        Usuario::factory()->create(['email' => 'duplicado@birriaelmuneco.com']);
    }

    public function test_spatie_rbac_funciona_en_esquema_seguridad_y_octane_reset_activo(): void
    {
        $this->assertTrue((bool) config('permission.register_octane_reset_listener'));

        $this->seed(SeguridadBaseSeeder::class);

        $gerente = Usuario::factory()->conPin('9876')->create();
        $gerente->assignRole('gerente');

        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');

        $this->assertTrue($gerente->hasRole('gerente'));
        $this->assertTrue($gerente->can('pos.ordenes.cancelar'));
        $this->assertFalse($gerente->can('seguridad.usuarios.gestionar'));

        $this->assertTrue($cajero->can('pos.ordenes.cobrar'));
        $this->assertFalse($cajero->can('pos.ordenes.cancelar'));
    }

    public function test_sanctum_guarda_tokens_en_seguridad_personal_access_tokens(): void
    {
        $usuario = Usuario::factory()->create();
        $token = $usuario->createToken('CAJA-01', ['pos:operar']);

        $this->assertNotEmpty($token->plainTextToken);
        $this->assertDatabaseHas('seguridad.personal_access_tokens', [
            'id' => $token->accessToken->id,
            'tokenable_type' => Usuario::class,
            'tokenable_id' => $usuario->id,
            'name' => 'CAJA-01',
        ]);
        $this->assertInstanceOf(PersonalAccessToken::class, $token->accessToken);
    }

    public function test_terminal_exige_codigo_unico_y_filtra_activas(): void
    {
        $activa = Terminal::factory()->create(['codigo' => 'CAJA-99', 'activa' => true]);
        Terminal::factory()->create(['codigo' => 'CAJA-98', 'activa' => false]);

        $this->assertSame([$activa->id], Terminal::query()->activas()->pluck('id')->all());

        $this->expectException(QueryException::class);
        Terminal::factory()->create(['codigo' => 'CAJA-99']);
    }

    public function test_seguridad_base_seeder_es_idempotente(): void
    {
        $this->seed(SeguridadBaseSeeder::class);
        $this->seed(SeguridadBaseSeeder::class);

        $this->assertSame(3, Role::query()->count());
        $this->assertSame(count(SeguridadBaseSeeder::PERMISOS), Permission::query()->count());
        $this->assertSame(1, Terminal::query()->where('codigo', 'CAJA-01')->count());
    }
}
