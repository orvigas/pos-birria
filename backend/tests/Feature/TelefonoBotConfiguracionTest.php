<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Configuracion\Services\ConfiguracionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TelefonoBotConfiguracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        Cache::flush();
    }

    public function test_instalacion_nueva_publica_bot_y_negocio_por_separado(): void
    {
        $this->seed(DatabaseSeeder::class);

        $map = app(ConfiguracionService::class)->publicMap();

        $this->assertSame('527352782306', $map['negocio.telefono_bot'] ?? null);
        $this->assertSame('527351599988', $map['negocio.telefono_whatsapp']);
        $this->assertSame('+52 735 159 9988', $map['negocio.telefono_display']);
        $this->assertSame('ordenes@birriaelmuneco.com', $map['negocio.correo']);
    }
}
