<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\PermissionRegistrar;

/**
 * Único seeder: carga datos.json (catálogos de sistema y catálogo real del negocio).
 *
 * Solo inserta donde no hay nada: nunca sobrescribe lo editado desde Admin, así que es
 * seguro en cada despliegue. Un dato nuevo para una instalación existente va en una migración.
 * No incluye usuarios, ventas, contactos ni datos bancarios.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        /** @var array<string, list<array<string, mixed>>> $datos */
        $datos = json_decode((string) File::get(database_path('seeders/datos.json')), true, 512, JSON_THROW_ON_ERROR);

        $productos = $datos['catalogo.productos'];
        $deSistema = array_values(array_filter($productos, static fn (array $p): bool => str_starts_with((string) $p['sku'], 'SYS-')));

        // Decidir antes de insertar nada
        $sinProductos = ! DB::table('catalogo.productos')->exists();
        $sembrarCatalogo = config('pos.sembrar_catalogo')
            && ! DB::table('catalogo.productos')->where(static fn ($q) => $q->whereNull('sku')->orWhere('sku', 'not like', 'SYS-%'))->exists();

        DB::transaction(function () use ($datos, $deSistema, $sinProductos, $sembrarCatalogo): void {
            $idsSistema = array_column($deSistema, 'id');

            foreach ($datos as $tabla => $filas) {
                if (! str_starts_with($tabla, 'catalogo.') || $tabla === 'catalogo.categorias') {
                    $this->sembrarSiVacia($tabla, $filas);
                } elseif ($sembrarCatalogo) {
                    $this->insertar($tabla, $filas);
                } elseif ($sinProductos && $tabla === 'catalogo.productos') {
                    // SYS-CUSTOM y SYS-DELIVERY son obligatorios aunque no se siembre el catálogo
                    $this->insertar($tabla, $deSistema);
                } elseif ($sinProductos && $tabla === 'catalogo.producto_categorias') {
                    $this->insertar($tabla, array_values(array_filter($filas, static fn (array $f): bool => in_array($f['producto_id'], $idsSistema, true))));
                }
            }
        });

        if ($sembrarCatalogo) {
            foreach (File::allFiles(database_path('seeders/media')) as $foto) {
                Storage::disk('public')->put($foto->getRelativePathname(), $foto->getContents());
            }
        }

        $this->sembrarParametrosReparto();
        $this->sembrarParametrosRedesSociales();
        $this->sembrarCampanasIniciales();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function sembrarCampanasIniciales(): void
    {
        if (! DB::getSchemaBuilder()->hasTable('marketing.campanas_promocionales')) {
            return;
        }

        $hasAgua = DB::table('catalogo.productos')->where('id', 19)->exists();
        $hasCafe = DB::table('catalogo.productos')->where('id', 22)->exists();

        if (! $hasAgua && ! $hasCafe) {
            return;
        }

        $now = now()->format('Y-m-d H:i:sP');
        $campanas = [];

        if ($hasAgua) {
            $campanas[] = [
                'codigo' => 'club-bienvenida-agua',
                'nombre' => 'Club Birriero — Agua Fresca 1/2 L',
                'tipo' => 'BIENVENIDA_CLUB',
                'descripcion' => 'Regalo de bienvenida al unirse al Club Birriero vía WhatsApp (1 por número de por vida).',
                'producto_regalo_id' => 19,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 10,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => 1,
                'activo' => true,
            ];
            $campanas[] = [
                'codigo' => 'referido-amigo-agua',
                'nombre' => 'Referido Amigo — Agua Fresca 1/2 L',
                'tipo' => 'REFERIDO_AMIGO',
                'descripcion' => 'Regalo para amigo nuevo invitado mediante código MUNECO-XXXX.',
                'producto_regalo_id' => 19,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 14,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => 1,
                'activo' => true,
            ];
            $campanas[] = [
                'codigo' => 'referido-premio-agua',
                'nombre' => 'Premio Referente — Agua Fresca 1/2 L',
                'tipo' => 'REFERIDO_PREMIO',
                'descripcion' => 'Premio para quien refiere cuando el amigo nuevo paga su pedido (tope 5/mes).',
                'producto_regalo_id' => 19,
                'consumo_minimo_entre_semana_mxn' => '100.00',
                'consumo_minimo_fin_semana_mxn' => '135.00',
                'vigencia_dias_cupon' => 14,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => 5,
                'activo' => true,
            ];
        }

        if ($hasCafe) {
            $campanas[] = [
                'codigo' => 'dinamica-facebook-cafe',
                'nombre' => 'Dinámica Facebook — Café de Olla',
                'tipo' => 'DINAMICA_FACEBOOK',
                'descripcion' => 'Cupón manual de un solo uso para ganadores de dinámicas en Facebook.',
                'producto_regalo_id' => 22,
                'consumo_minimo_entre_semana_mxn' => '0.00',
                'consumo_minimo_fin_semana_mxn' => '0.00',
                'vigencia_dias_cupon' => 14,
                'tope_canjes' => null,
                'tope_mensual_por_cliente' => null,
                'activo' => true,
            ];
        }

        foreach ($campanas as $campana) {
            if (! DB::table('marketing.campanas_promocionales')->where('codigo', $campana['codigo'])->exists()) {
                DB::table('marketing.campanas_promocionales')->insert([
                    ...$campana,
                    'canjes_realizados' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    private function sembrarParametrosRedesSociales(): void
    {
        $seccionId = DB::table('configuracion.secciones')
            ->where('codigo', 'negocio')
            ->whereNull('eliminado_en')
            ->value('id');

        if ($seccionId === null) {
            return;
        }

        $now = now()->format('Y-m-d H:i:sP');

        $parametros = [
            [
                'llave' => 'negocio.facebook_url',
                'etiqueta' => 'Página de Facebook',
                'descripcion' => 'URL pública https:// de la página oficial de Facebook (ej. https://www.facebook.com/birriaelmuneco).',
                'orden_display' => 9,
            ],
            [
                'llave' => 'negocio.instagram_url',
                'etiqueta' => 'Perfil de Instagram',
                'descripcion' => 'URL pública https:// del perfil oficial de Instagram (ej. https://www.instagram.com/birriaelmuneco).',
                'orden_display' => 10,
            ],
        ];

        foreach ($parametros as $p) {
            if (! DB::table('configuracion.parametros')->where('llave', $p['llave'])->whereNull('eliminado_en')->exists()) {
                DB::table('configuracion.parametros')->insert([
                    'llave' => $p['llave'],
                    'seccion_id' => $seccionId,
                    'etiqueta' => $p['etiqueta'],
                    'descripcion' => $p['descripcion'],
                    'tipo' => 'url',
                    'valor' => '',
                    'valor_default' => '',
                    'es_publico' => true,
                    'requerido' => false,
                    'orden_display' => $p['orden_display'],
                    'activo' => true,
                    'actualizado_en' => $now,
                    'creado_en' => $now,
                ]);
            }
        }
    }

    private function sembrarParametrosReparto(): void
    {
        $now = now()->format('Y-m-d H:i:sP');
        $seccionId = DB::table('configuracion.secciones')
            ->where('codigo', 'reparto')
            ->whereNull('eliminado_en')
            ->value('id');

        if ($seccionId === null) {
            $seccionId = DB::table('configuracion.secciones')->insertGetId([
                'codigo' => 'reparto',
                'nombre' => 'Reparto Equitativo, ETA y Tracking',
                'descripcion' => 'Parámetros de asignación equitativa, cálculo de ETA y seguimiento GPS.',
                'orden_display' => 6,
                'activo' => true,
                'creado_en' => $now,
                'actualizado_en' => $now,
            ]);
        }

        $parametros = [
            ['llave' => 'reparto.max_ordenes_activas', 'etiqueta' => 'Máximo de órdenes activas por repartidor', 'descripcion' => 'Límite de pedidos simultáneos en ruta por repartidor.', 'tipo' => 'integer', 'valor' => '1', 'orden_display' => 1],
            ['llave' => 'reparto.sugerencia_timeout_seg', 'etiqueta' => 'Timeout de sugerencia exclusiva (seg)', 'descripcion' => 'Segundos antes de liberar un pedido sugerido al resto de repartidores.', 'tipo' => 'integer', 'valor' => '120', 'orden_display' => 2],
            ['llave' => 'reparto.velocidad_promedio_kmh', 'etiqueta' => 'Velocidad promedio de reparto (km/h)', 'descripcion' => 'Velocidad estimada para fallback cuando ORS no devuelve duración.', 'tipo' => 'decimal', 'valor' => '22', 'orden_display' => 3],
            ['llave' => 'reparto.tiempo_traslado_default_min', 'etiqueta' => 'Tiempo de traslado por defecto (min)', 'descripcion' => 'Minutos base cuando no se conoce la distancia del domicilio.', 'tipo' => 'integer', 'valor' => '12', 'orden_display' => 4],
            ['llave' => 'reparto.buffer_operativo_min', 'etiqueta' => 'Buffer operativo de entrega (min)', 'descripcion' => 'Minutos adicionales para entrega, estacionamiento y recepción.', 'tipo' => 'integer', 'valor' => '4', 'orden_display' => 5],
            ['llave' => 'reparto.holgura_rango_min', 'etiqueta' => 'Holgura de rango ETA (min)', 'descripcion' => 'Diferencia entre ETA mínimo y máximo mostrado al cliente.', 'tipo' => 'integer', 'valor' => '6', 'orden_display' => 6],
            ['llave' => 'reparto.min_por_parada_adicional', 'etiqueta' => 'Minutos por parada adicional', 'descripcion' => 'Penalización por cada pedido activo previo en la misma ruta.', 'tipo' => 'integer', 'valor' => '6', 'orden_display' => 7],
            ['llave' => 'reparto.factor_hora_pico', 'etiqueta' => 'Factor de hora pico', 'descripcion' => 'Multiplicador aplicado al traslado base en horario pico (13:00-16:00).', 'tipo' => 'decimal', 'valor' => '1.15', 'orden_display' => 8],
            ['llave' => 'reparto.tracking_intervalo_seg', 'etiqueta' => 'Intervalo de envío GPS (seg)', 'descripcion' => 'Frecuencia mínima de actualización de ubicación del repartidor.', 'tipo' => 'integer', 'valor' => '12', 'orden_display' => 9],
        ];

        foreach ($parametros as $p) {
            if (! DB::table('configuracion.parametros')->where('llave', $p['llave'])->whereNull('eliminado_en')->exists()) {
                DB::table('configuracion.parametros')->insert([
                    'llave' => $p['llave'],
                    'seccion_id' => $seccionId,
                    'etiqueta' => $p['etiqueta'],
                    'descripcion' => $p['descripcion'],
                    'tipo' => $p['tipo'],
                    'valor' => $p['valor'],
                    'valor_default' => $p['valor'],
                    'es_publico' => false,
                    'requerido' => true,
                    'orden_display' => $p['orden_display'],
                    'activo' => true,
                    'actualizado_en' => $now,
                    'creado_en' => $now,
                ]);
            }
        }
    }

    /** @param  list<array<string, mixed>>  $filas */
    private function sembrarSiVacia(string $tabla, array $filas): void
    {
        if (! DB::table($tabla)->exists()) {
            $this->insertar($tabla, $filas);
        }
    }

    /** @param  list<array<string, mixed>>  $filas */
    private function insertar(string $tabla, array $filas): void
    {
        if ($filas === []) {
            return;
        }

        // Los ids vienen dados (columnas GENERATED ALWAYS): se respetan para conservar las relaciones
        $columnas = implode(', ', array_keys($filas[0]));
        DB::insert(
            "insert into {$tabla} ({$columnas}) overriding system value
             select {$columnas} from jsonb_populate_recordset(null::{$tabla}, ?::jsonb) on conflict do nothing",
            [json_encode($filas, JSON_THROW_ON_ERROR)],
        );

        // La secuencia debe continuar después del mayor id insertado
        if (array_key_exists('id', $filas[0])) {
            DB::statement("select setval(pg_get_serial_sequence('{$tabla}', 'id'), (select max(id) from {$tabla}))");
        }
    }
}
