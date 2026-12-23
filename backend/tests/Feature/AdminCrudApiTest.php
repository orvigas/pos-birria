<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Categoria;
use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminCrudApiTest extends TestCase
{
    use RefreshDatabase;

    private Usuario $admin;

    private Usuario $gerente;

    private Usuario $cajero;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $this->admin = Usuario::factory()->create(['activo' => true]);
        $this->admin->assignRole('administrador');

        $this->gerente = Usuario::factory()->create(['activo' => true]);
        $this->gerente->assignRole('gerente');

        $this->cajero = Usuario::factory()->create(['activo' => true]);
        $this->cajero->assignRole('cajero');
    }

    public function test_gerente_puede_crud_productos_y_cambia_etag_de_sync_y_protege_sys_custom(): void
    {
        $syncBefore = $this->actingAs($this->gerente, 'sanctum')->getJson('/api/v1/catalogo/sync');
        $syncBefore->assertOk();
        $etagBefore = (string) $syncBefore->headers->get('ETag');

        $categoria = Categoria::query()->where('nombre', 'Alimentos')->firstOrFail();
        $menu = Menu::query()->firstOrFail();

        // Alta de producto
        $created = $this->actingAs($this->gerente, 'sanctum')->postJson('/api/v1/catalogo/productos', [
            'sku' => 'BIR-CONS-LITRO',
            'nombre' => 'Consomé 1 Litro',
            'tipo' => 'simple',
            'precio_base_mxn' => '115.00',
            'categoria_ids' => [$categoria->id],
            'menu_ids' => [$menu->id],
        ]);

        $created->assertCreated()
            ->assertHeader('Location')
            ->assertJsonPath('data.nombre', 'Consomé 1 Litro')
            ->assertJsonPath('data.precio_base_mxn', '115.00');

        $productoId = (int) $created->json('data.id');

        // El ETag del sync debe cambiar tras la mutación
        $syncAfter = $this->actingAs($this->gerente, 'sanctum')->getJson('/api/v1/catalogo/sync');
        $syncAfter->assertOk();
        $this->assertNotSame($etagBefore, (string) $syncAfter->headers->get('ETag'));

        // Edición
        $this->actingAs($this->gerente, 'sanctum')
            ->putJson("/api/v1/catalogo/productos/{$productoId}", [
                'nombre' => 'Consomé 1 Litro Especial',
                'precio_base_mxn' => '125.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.precio_base_mxn', '125.00');

        // Soft delete
        $this->actingAs($this->gerente, 'sanctum')
            ->deleteJson("/api/v1/catalogo/productos/{$productoId}")
            ->assertNoContent();

        $this->assertSoftDeleted('catalogo.productos', ['id' => $productoId], null, 'eliminado_en');

        // Protege SYS-CUSTOM contra eliminación (409)
        $sysCustom = Producto::query()->where('sku', 'SYS-CUSTOM')->firstOrFail();
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/catalogo/productos/{$sysCustom->id}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'PRODUCTO_SISTEMA_PROTEGIDO');
    }

    public function test_gerente_puede_gestionar_modificadores_y_horarios_pero_cajero_recibe_403(): void
    {
        // Cajero denegado
        $this->actingAs($this->cajero, 'sanctum')
            ->postJson('/api/v1/catalogo/modificadores', [
                'nombre' => 'Salsa habanero',
                'precio_extra_mxn' => '10.00',
            ])
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');

        // Gerente crea, actualiza y elimina modificador
        $mod = $this->actingAs($this->gerente, 'sanctum')
            ->postJson('/api/v1/catalogo/modificadores', [
                'nombre' => 'Tortillas extra',
                'precio_extra_mxn' => '8.00',
            ])
            ->assertCreated();
        $modId = (int) $mod->json('data.id');

        $this->actingAs($this->gerente, 'sanctum')
            ->putJson("/api/v1/catalogo/modificadores/{$modId}", [
                'precio_extra_mxn' => '10.00',
            ])
            ->assertOk()
            ->assertJsonPath('data.precio_extra_mxn', '10.00');

        $this->actingAs($this->gerente, 'sanctum')
            ->deleteJson("/api/v1/catalogo/modificadores/{$modId}")
            ->assertNoContent();

        // Gerente actualiza horario existente
        $horario = Horario::query()->firstOrFail();
        $this->actingAs($this->gerente, 'sanctum')
            ->putJson("/api/v1/catalogo/horarios/{$horario->id}", [
                'nombre' => 'Fin de semana extendido',
                'hora_inicio' => '07:30',
                'hora_fin' => '16:00',
                'dias' => [6, 7],
            ])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Fin de semana extendido');
    }

    public function test_solo_admin_puede_crud_usuarios_sin_exponer_secretos_y_bloquea_auto_eliminacion(): void
    {
        // Gerente no puede gestionar usuarios
        $this->actingAs($this->gerente, 'sanctum')
            ->getJson('/api/v1/seguridad/usuarios')
            ->assertStatus(403)
            ->assertHeader('Content-Type', 'application/problem+json');

        // Admin crea usuario supervisor con PIN
        $created = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/seguridad/usuarios', [
                'nombre' => 'Laura Gerente',
                'email' => 'laura@pos-birria.local',
                'password' => 'Secret2026!',
                'pin' => '9876',
                'rol' => 'gerente',
            ]);

        $created->assertCreated()
            ->assertJsonPath('data.email', 'laura@pos-birria.local')
            ->assertJsonPath('data.tiene_pin', true)
            ->assertJsonMissingPath('data.password_hash')
            ->assertJsonMissingPath('data.pin_hash');

        $userId = (int) $created->json('data.id');

        // Admin actualiza usuario y rota PIN
        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/v1/seguridad/usuarios/{$userId}", [
                'nombre' => 'Laura Supervisora',
                'pin' => '5544',
                'rol' => 'gerente',
            ])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Laura Supervisora');

        $reloaded = Usuario::query()->findOrFail($userId);
        $this->assertTrue($reloaded->verificarPin('5544'));

        // Admin no puede auto-eliminarse
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/seguridad/usuarios/{$this->admin->id}")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'AUTO_ELIMINACION_PROHIBIDA');

        // Admin elimina lógicamente al usuario creado
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson("/api/v1/seguridad/usuarios/{$userId}")
            ->assertNoContent();
    }
}
