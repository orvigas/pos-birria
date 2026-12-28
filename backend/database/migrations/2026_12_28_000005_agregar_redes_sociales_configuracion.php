<?php

declare(strict_types=1);

use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use App\Modules\Configuracion\Support\ConfiguracionCacheVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('configuracion.secciones') || ! Schema::hasTable('configuracion.parametros')) {
            return;
        }

        if (! DB::table('configuracion.secciones')->where('codigo', 'negocio')->whereNull('eliminado_en')->exists()) {
            return;
        }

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

        $insertados = 0;

        foreach ($parametros as $p) {
            $existe = DB::table('configuracion.parametros')
                ->where('llave', $p['llave'])
                ->whereNull('eliminado_en')
                ->exists();

            if (! $existe) {
                DB::table('configuracion.parametros')->insert([
                    'seccion_id' => $seccionId,
                    'llave' => $p['llave'],
                    'etiqueta' => $p['etiqueta'],
                    'descripcion' => $p['descripcion'],
                    'tipo' => 'url',
                    'valor' => '',
                    'valor_default' => '',
                    'es_publico' => true,
                    'requerido' => false,
                    'orden_display' => $p['orden_display'],
                    'activo' => true,
                    'creado_en' => $now,
                    'actualizado_en' => $now,
                ]);
                $insertados++;
            }
        }

        if ($insertados > 0) {
            try {
                if (class_exists(ConfiguracionCacheVersion::class)) {
                    ConfiguracionCacheVersion::bump();
                }
                if (class_exists(CatalogoCacheVersion::class)) {
                    CatalogoCacheVersion::bump();
                }
            } catch (Throwable) {
                // Redis/Cache puede no estar disponible en entornos sin servicio de caché
            }
        }
    }

    public function down(): void
    {
        // Migración aditiva idempotente; no elimina parámetros operativos existentes.
    }
};
