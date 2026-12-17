<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BootstrapAdminCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_crea_admin_inicial_de_forma_idempotente_y_no_sobrescribe_si_ya_existe(): void
    {
        config()->set('pos.bootstrap_admin', [
            'email' => 'owner@birriaelmuneco.com',
            'password' => 'SuperSecurePassword2026!',
            'pin' => '7890',
            'name' => 'Dueño Birriería',
        ]);

        $this->artisan('pos:bootstrap-admin')->assertSuccessful();

        $admin = Usuario::query()->where('email', 'owner@birriaelmuneco.com')->firstOrFail();
        $this->assertTrue($admin->hasRole('administrador', 'sanctum'));
        $this->assertTrue($admin->verificarPin('7890'));

        // Segunda ejecución con otro correo NO crea duplicado ni sobrescribe
        config()->set('pos.bootstrap_admin.email', 'otro@birriaelmuneco.com');
        $this->artisan('pos:bootstrap-admin')->assertSuccessful();
        $this->assertNull(Usuario::query()->where('email', 'otro@birriaelmuneco.com')->first());
    }

    public function test_rechaza_password_corto_en_bootstrap(): void
    {
        config()->set('pos.bootstrap_admin', [
            'email' => 'owner@birriaelmuneco.com',
            'password' => 'corto',
            'pin' => '',
            'name' => 'Admin',
        ]);

        $this->artisan('pos:bootstrap-admin')->assertFailed();
    }
}
