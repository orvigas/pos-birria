<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Services\ConfiguracionService;
use Database\Seeders\ConfiguracionBaseSeeder;
use Database\Seeders\SeguridadBaseSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TelefonoBotConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(SeguridadBaseSeeder::class);
        Cache::flush();
    }

    public function test_instalacion_nueva_publica_bot_y_negocio_por_separado(): void
    {
        $this->seed(ConfiguracionBaseSeeder::class);

        $map = app(ConfiguracionService::class)->publicMap();

        $this->assertSame('527352782306', $map['negocio.telefono_bot'] ?? null);
        $this->assertSame('527351599988', $map['negocio.telefono_whatsapp']);
        $this->assertSame('+52 735 159 9988', $map['negocio.telefono_display']);
        $this->assertSame('ordenes@birriaelmuneco.com', $map['negocio.correo']);
    }

    public function test_migracion_actualiza_una_instalacion_existente_y_es_idempotente(): void
    {
        $this->simularInstalacionAnterior('527352782306', '+52 735 278 2306');

        // Deja en caché el mapa anterior para comprobar que la migración lo invalida
        app(ConfiguracionService::class)->publicMap();

        $this->migracion()->up();
        $this->migracion()->up();

        $map = app(ConfiguracionService::class)->publicMap();
        $this->assertSame('527352782306', $map['negocio.telefono_bot'] ?? null);
        $this->assertSame('527351599988', $map['negocio.telefono_whatsapp']);
        $this->assertSame('+52 735 159 9988', $map['negocio.telefono_display']);
        $this->assertSame(1, ConfiguracionParametro::query()->where('llave', 'negocio.telefono_bot')->count());
        $this->assertSame('527351599988', $this->parametro('negocio.telefono_whatsapp')->valor_default);
    }

    public function test_migracion_respeta_valores_editados_a_mano(): void
    {
        $this->simularInstalacionAnterior('527770000000', '+52 777 000 0000');

        $this->migracion()->up();

        $this->assertSame('527770000000', $this->parametro('negocio.telefono_whatsapp')->valor);
        $this->assertSame('+52 777 000 0000', $this->parametro('negocio.telefono_display')->valor);
    }

    public function test_migracion_corrige_el_correo_por_defecto_antiguo(): void
    {
        $this->simularInstalacionAnterior('527352782306', '+52 735 278 2306');
        $this->parametro('negocio.correo')->update(['valor' => 'ordenes@birriaelmuneco.mx']);

        $this->migracion()->up();

        $this->assertSame('ordenes@birriaelmuneco.com', $this->parametro('negocio.correo')->valor);
    }

    public function test_migracion_no_hace_nada_sin_seccion_negocio(): void
    {
        $this->migracion()->up();

        $this->assertSame(0, ConfiguracionParametro::query()->count());
    }

    private function simularInstalacionAnterior(string $whatsapp, string $display): void
    {
        $this->seed(ConfiguracionBaseSeeder::class);

        ConfiguracionParametro::query()->where('llave', 'negocio.telefono_bot')->forceDelete();
        $this->parametro('negocio.telefono_whatsapp')->update(['valor' => $whatsapp, 'valor_default' => '527352782306']);
        $this->parametro('negocio.telefono_display')->update(['valor' => $display, 'valor_default' => '+52 735 278 2306']);
        Cache::flush();
    }

    private function parametro(string $llave): ConfiguracionParametro
    {
        return ConfiguracionParametro::query()->where('llave', $llave)->firstOrFail();
    }

    private function migracion(): Migration
    {
        return require database_path('migrations/2026_01_01_000014_separar_telefono_bot_y_negocio.php');
    }
}
