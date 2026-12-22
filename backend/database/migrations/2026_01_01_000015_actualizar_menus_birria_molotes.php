<?php

declare(strict_types=1);

use App\Modules\Catalogo\Models\Horario;
use App\Modules\Catalogo\Models\Menu;
use App\Modules\Catalogo\Models\Modificador;
use App\Modules\Catalogo\Models\Producto;
use App\Modules\Catalogo\Support\CatalogoCacheVersion;
use Database\Seeders\BirriaCatalogoSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * TKT-035: nuevos menús de Birria y Molotes sobre un catálogo ya cargado.
 * Renombra primero (conserva ids, imágenes e historial) y luego reaplica el
 * seeder, que es la definición del catálogo. Sin catálogo previo no hace nada.
 */
return new class extends Migration
{
    private const PRODUCTOS = [
        'Quesabirria Individual' => 'Quesabirria',
        'Orden de Quesabirrias' => 'Orden de 3 Quesabirrias',
        'Molote de Tinga' => 'Molote de Tinga de Pollo',
        'Molote de Papa con Chorizo' => 'Molote de Papas con Chorizo',
        'Molote de Quesillo' => 'Molote de Queso',
        'Agua 1/2 Litro' => 'Agua Fresca 1/2 Litro',
        'Agua 1 Litro' => 'Agua Fresca 1 Litro',
        'Paquete Familiar 6 Quesabirrias + 1/2L Consomé' => 'Festín Familiar: 6 Quesabirrias, 2 Consomés y 2 L de Agua',
        'Combo Pareja Birriera' => 'Dúo Birriero: 2 Órdenes de Quesabirrias + 1 Taco',
        'Combo Entre Semana' => 'Antojo Entre Semana: 2 Molotes + Bebida',
        'Trío de Molotes' => 'Tripleta Molotera: 3 Molotes a tu Gusto',
    ];

    /** Solo queda «Consomé (sin carne)»; se desactivan para conservar su historial. */
    private const RETIRADOS = ['Consomé Chico', 'Consomé Grande', 'Consomé 1/2 Litro'];

    public function up(): void
    {
        if (! Menu::query()->where('nombre', 'Menú Birria Fin de Semana')->exists()) {
            return;
        }

        DB::transaction(function (): void {
            foreach (self::PRODUCTOS as $anterior => $nuevo) {
                Producto::query()->where('nombre', $anterior)->first()?->update(['nombre' => $nuevo]);
            }
            Modificador::query()->where('nombre', 'Queso extra')->first()?->update(['nombre' => 'Extra de queso']);
            Horario::query()->where('nombre', 'Fin de semana (8:00-15:00)')->first()
                ?->update(['nombre' => 'Fin de semana (8:30-15:00)']);

            app(BirriaCatalogoSeeder::class)->setContainer(app())->__invoke();

            Producto::query()->whereIn('nombre', self::RETIRADOS)->get()
                ->each(static fn (Producto $producto) => $producto->update(['activo' => false]));
        });

        CatalogoCacheVersion::bump();
    }

    // Sin reversa: no se puede distinguir lo migrado de lo editado después
    public function down(): void {}
};
