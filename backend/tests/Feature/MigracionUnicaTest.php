<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class MigracionUnicaTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRACION = 'migrations/2027_01_01_000000_esquema_consolidado.php';

    public function test_solo_existe_la_migracion_consolidada(): void
    {
        $archivos = array_map(static fn ($f): string => $f->getFilename(), File::files(database_path('migrations')));

        $this->assertSame([basename(self::MIGRACION)], $archivos);
    }

    public function test_en_una_base_al_dia_no_falla_al_repetirse(): void
    {
        $this->migracion()->up();
        $this->migracion()->up();

        $this->assertDatabaseCount('catalogo.productos', 0);
    }

    public function test_rechaza_una_base_anterior_a_la_ultima_version_publicada(): void
    {
        DB::statement('DROP INDEX inventario.idx_inv_movimientos_tipo_creado_en');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('v1.25.1');

        $this->migracion()->up();
    }

    private function migracion(): Migration
    {
        /** @var Migration $migracion */
        $migracion = require database_path(self::MIGRACION);

        return $migracion;
    }
}
