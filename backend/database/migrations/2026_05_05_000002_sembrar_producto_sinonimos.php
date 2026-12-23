<?php

declare(strict_types=1);

use Database\Seeders\SinonimosSeeder;
use Illuminate\Database\Migrations\Migration;

/** TKT-043: sinónimos iniciales como datos. Sin catálogo previo no hace nada. */
return new class extends Migration
{
    public function up(): void
    {
        app(SinonimosSeeder::class)->setContainer(app())->__invoke();
    }

    public function down(): void {}
};
