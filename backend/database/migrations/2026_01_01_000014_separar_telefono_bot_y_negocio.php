<?php

declare(strict_types=1);

use App\Modules\Configuracion\Enums\TipoParametro;
use App\Modules\Configuracion\Models\ConfiguracionParametro;
use App\Modules\Configuracion\Models\ConfiguracionSeccion;
use App\Modules\Configuracion\Support\ConfiguracionCacheVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TKT-034: separa el número del bot de órdenes del número de contacto del negocio.
 * En instalaciones nuevas no hace nada: los valores los crea ConfiguracionBaseSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        $seccion = ConfiguracionSeccion::query()->where('codigo', 'negocio')->first();
        if ($seccion === null) {
            return;
        }

        DB::transaction(function () use ($seccion): void {
            // Con registros eliminados incluidos: un borrado intencional se respeta
            ConfiguracionParametro::withTrashed()->firstOrCreate(
                ['llave' => 'negocio.telefono_bot'],
                [
                    'seccion_id' => $seccion->id,
                    'etiqueta' => 'Teléfono del bot de órdenes (solo dígitos con lada)',
                    'tipo' => TipoParametro::Phone,
                    'valor' => '527352782306',
                    'valor_default' => '527352782306',
                    'es_publico' => true,
                    'requerido' => true,
                    'orden_display' => 2,
                    'activo' => true,
                ],
            );

            $this->actualizar('negocio.telefono_whatsapp', '527352782306', '527351599988', 'Teléfono WhatsApp del negocio (solo dígitos con lada)');
            $this->actualizar('negocio.telefono_display', '+52 735 278 2306', '+52 735 159 9988');
            $this->actualizar('negocio.correo', 'ordenes@birriaelmuneco.mx', 'ordenes@birriaelmuneco.com');
        });

        ConfiguracionCacheVersion::bump();
    }

    // Sin reversa: no se pueden distinguir los valores migrados de los editados después
    public function down(): void {}

    private function actualizar(string $llave, string $anterior, string $nuevo, ?string $etiqueta = null): void
    {
        $parametro = ConfiguracionParametro::query()->where('llave', $llave)->first();
        if ($parametro === null) {
            return;
        }

        if ($parametro->valor === $anterior) {
            $parametro->valor = $nuevo;
        }
        $parametro->valor_default = $nuevo;
        if ($etiqueta !== null) {
            $parametro->etiqueta = $etiqueta;
        }
        $parametro->save();
    }
};
