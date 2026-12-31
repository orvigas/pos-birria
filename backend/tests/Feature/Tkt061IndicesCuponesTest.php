<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Catalogo\Models\Producto;
use App\Modules\Marketing\Models\CampanaPromocional;
use App\Modules\Marketing\Models\Cupon;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Seguridad\Models\Usuario;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Tkt061IndicesCuponesTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRACION = 'migrations/2026_12_30_000002_agregar_indices_transaccionales.php';

    private const INDICES = [
        'idx_pos_orden_items_orden_id' => 'ON pos.orden_items USING btree (orden_id)',
        'idx_pos_orden_pagos_orden_id' => 'ON pos.orden_pagos USING btree (orden_id)',
        'idx_pos_oim_orden_item_id' => 'ON pos.orden_item_modificadores USING btree (orden_item_id)',
        'idx_pos_ordenes_estado_cobrado_en' => 'ON pos.ordenes USING btree (estado_id, cobrado_en DESC) WHERE (cobrado_en IS NOT NULL)',
        'idx_inv_movimientos_tipo_creado_en' => 'ON inventario.movimientos USING btree (tipo, creado_en DESC)',
    ];

    public function test_existen_los_cinco_indices(): void
    {
        $this->assertIndicesValidos();
    }

    public function test_la_migracion_reconstruye_un_indice_invalido_de_un_intento_fallido(): void
    {
        // CONCURRENTLY no puede correr dentro de la transacción que abre RefreshDatabase.
        DB::rollBack();

        // Así queda el índice cuando un CREATE INDEX CONCURRENTLY falla a medias.
        DB::update("UPDATE pg_index SET indisvalid = false WHERE indexrelid = 'pos.idx_pos_orden_items_orden_id'::regclass");

        $migracion = require database_path(self::MIGRACION);
        $migracion->up();

        $this->assertIndicesValidos();

        $migracion->down();
        $this->assertSame(0, DB::table('pg_indexes')->whereIn('indexname', array_keys(self::INDICES))->count());

        $migracion->up();
        $this->assertIndicesValidos();
    }

    public function test_cupon_con_regalo_agotado_se_rechaza(): void
    {
        [$cupon, $regalo] = $this->emitirCupon();
        $regalo->update(['agotado_hoy' => true, 'agotado_en' => now()]);

        $this->getJson("/api/v1/pos/cupones/{$cupon->codigo}?subtotal_mxn=500.00")
            ->assertStatus(409)
            ->assertJsonPath('error_code', 'PRODUCTO_REGALO_AGOTADO');
    }

    public function test_codigo_en_minusculas_sigue_validando_y_busca_sobre_la_columna_indexada(): void
    {
        [$cupon] = $this->emitirCupon();
        DB::enableQueryLog();

        $this->getJson('/api/v1/pos/cupones/'.strtolower($cupon->codigo).'?subtotal_mxn=500.00')
            ->assertOk()
            ->assertJsonPath('data.codigo', $cupon->codigo);

        $busquedas = array_values(array_filter(
            array_column(DB::getQueryLog(), 'query'),
            static fn (string $sql): bool => str_contains($sql, '"marketing"."cupones"'),
        ));
        $this->assertNotEmpty($busquedas);
        $this->assertStringContainsString('where "codigo" = ?', $busquedas[0]);
    }

    private function assertIndicesValidos(): void
    {
        $filas = DB::select(
            'SELECT c.relname AS nombre, pg_get_indexdef(i.indexrelid) AS definicion, i.indisvalid AS valido
             FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid
             WHERE c.relname IN (?, ?, ?, ?, ?)',
            array_keys(self::INDICES),
        );
        $porNombre = array_column($filas, null, 'nombre');

        foreach (self::INDICES as $nombre => $definicion) {
            $this->assertArrayHasKey($nombre, $porNombre, "Falta el índice {$nombre}");
            $this->assertStringContainsString($definicion, $porNombre[$nombre]->definicion);
            $this->assertTrue($porNombre[$nombre]->valido, "El índice {$nombre} quedó inválido");
        }
    }

    /**
     * @return array{0: Cupon, 1: Producto}
     */
    private function emitirCupon(): array
    {
        config()->set('pos.sembrar_catalogo', true);
        $this->seed(DatabaseSeeder::class);

        $cajero = Usuario::factory()->create();
        $cajero->assignRole('cajero');
        Sanctum::actingAs($cajero);

        $regalo = Producto::query()->where('activo', true)->where('tipo', 'simple')->orderBy('id')->firstOrFail();
        $campana = CampanaPromocional::query()->create([
            'codigo' => 'tkt061-regalo',
            'nombre' => 'TKT-061 Regalo',
            'tipo' => CampanaPromocional::TIPO_DINAMICA_FACEBOOK,
            'producto_regalo_id' => $regalo->id,
            'consumo_minimo_entre_semana_mxn' => '100.00',
            'consumo_minimo_fin_semana_mxn' => '100.00',
            'vigencia_dias_cupon' => 10,
            'activo' => true,
        ]);

        return [app(CuponService::class)->emitirCuponManual($campana), $regalo];
    }
}
