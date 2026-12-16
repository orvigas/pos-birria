<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SCHEMA IF NOT EXISTS catalogo');

        Schema::create('catalogo.horarios', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre')->unique();
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->boolean('activo')->default(true);
        });

        Schema::create('catalogo.horario_dias', function (Blueprint $table): void {
            $table->unsignedBigInteger('horario_id');
            $table->smallInteger('dia_semana');

            $table->primary(['horario_id', 'dia_semana'], 'catalogo_horario_dias_pk');
            $table->foreign('horario_id', 'catalogo_horario_dias_horario_fk')
                ->references('id')
                ->on('catalogo.horarios')
                ->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE catalogo.horario_dias ADD CONSTRAINT chk_horario_dias_dia_semana CHECK (dia_semana BETWEEN 1 AND 7)');

        Schema::create('catalogo.menus', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre')->unique();
            $table->text('descripcion')->nullable();
            $table->boolean('activo')->default(true);
        });

        Schema::create('catalogo.categorias', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre')->unique();
            $table->integer('orden_display')->default(0);
            $table->boolean('activo')->default(true);
        });

        Schema::create('catalogo.productos', function (Blueprint $table): void {
            $table->id();
            $table->text('sku')->nullable()->unique();
            $table->text('codigo_barras')->nullable()->unique();
            $table->text('nombre')->unique();
            $table->text('descripcion')->nullable();
            $table->text('tipo')->default('simple');
            $table->decimal('precio_base_mxn', 12, 2);
            $table->decimal('tasa_iva', 5, 4)->default(0);
            $table->boolean('activo')->default(true);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
        });
        DB::statement("ALTER TABLE catalogo.productos ADD CONSTRAINT chk_productos_tipo CHECK (tipo IN ('simple', 'combo', 'especial'))");
        DB::statement('ALTER TABLE catalogo.productos ADD CONSTRAINT chk_productos_precio_base CHECK (precio_base_mxn >= 0)');
        DB::statement('ALTER TABLE catalogo.productos ADD CONSTRAINT chk_productos_tasa_iva CHECK (tasa_iva >= 0)');

        Schema::create('catalogo.horario_menus', function (Blueprint $table): void {
            $table->unsignedBigInteger('horario_id');
            $table->unsignedBigInteger('menu_id');

            $table->primary(['horario_id', 'menu_id'], 'catalogo_horario_menus_pk');
            $table->foreign('horario_id', 'catalogo_horario_menus_horario_fk')
                ->references('id')
                ->on('catalogo.horarios')
                ->cascadeOnDelete();
            $table->foreign('menu_id', 'catalogo_horario_menus_menu_fk')
                ->references('id')
                ->on('catalogo.menus')
                ->cascadeOnDelete();
        });

        Schema::create('catalogo.producto_categorias', function (Blueprint $table): void {
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('categoria_id');

            $table->primary(['producto_id', 'categoria_id'], 'catalogo_producto_categorias_pk');
            $table->foreign('producto_id', 'catalogo_producto_categorias_producto_fk')
                ->references('id')
                ->on('catalogo.productos')
                ->cascadeOnDelete();
            $table->foreign('categoria_id', 'catalogo_producto_categorias_categoria_fk')
                ->references('id')
                ->on('catalogo.categorias')
                ->cascadeOnDelete();
        });

        Schema::create('catalogo.menu_productos', function (Blueprint $table): void {
            $table->unsignedBigInteger('menu_id');
            $table->unsignedBigInteger('producto_id');
            $table->decimal('precio_menu_mxn', 12, 2)->nullable();
            $table->integer('orden_display')->default(0);
            $table->boolean('activo')->default(true);

            $table->primary(['menu_id', 'producto_id'], 'catalogo_menu_productos_pk');
            $table->foreign('menu_id', 'catalogo_menu_productos_menu_fk')
                ->references('id')
                ->on('catalogo.menus')
                ->cascadeOnDelete();
            $table->foreign('producto_id', 'catalogo_menu_productos_producto_fk')
                ->references('id')
                ->on('catalogo.productos')
                ->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE catalogo.menu_productos ADD CONSTRAINT chk_menu_productos_precio CHECK (precio_menu_mxn IS NULL OR precio_menu_mxn >= 0)');

        Schema::create('catalogo.combo_items', function (Blueprint $table): void {
            $table->unsignedBigInteger('combo_producto_id');
            $table->unsignedBigInteger('componente_producto_id');
            $table->integer('cantidad');

            $table->primary(['combo_producto_id', 'componente_producto_id'], 'catalogo_combo_items_pk');
            $table->foreign('combo_producto_id', 'catalogo_combo_items_combo_fk')
                ->references('id')
                ->on('catalogo.productos')
                ->cascadeOnDelete();
            $table->foreign('componente_producto_id', 'catalogo_combo_items_componente_fk')
                ->references('id')
                ->on('catalogo.productos')
                ->restrictOnDelete();
        });
        DB::statement('ALTER TABLE catalogo.combo_items ADD CONSTRAINT chk_combo_items_cantidad CHECK (cantidad > 0)');
        DB::statement('ALTER TABLE catalogo.combo_items ADD CONSTRAINT chk_combo_items_no_self CHECK (combo_producto_id <> componente_producto_id)');

        Schema::create('catalogo.combo_grupos', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('combo_producto_id');
            $table->text('nombre');
            $table->integer('cantidad_requerida');
            $table->integer('orden_display')->default(0);

            $table->unique(['combo_producto_id', 'nombre'], 'catalogo_combo_grupos_combo_nombre_unique');
            $table->foreign('combo_producto_id', 'catalogo_combo_grupos_combo_fk')
                ->references('id')
                ->on('catalogo.productos')
                ->cascadeOnDelete();
        });
        DB::statement('ALTER TABLE catalogo.combo_grupos ADD CONSTRAINT chk_combo_grupos_cantidad CHECK (cantidad_requerida > 0)');

        Schema::create('catalogo.combo_grupo_opciones', function (Blueprint $table): void {
            $table->unsignedBigInteger('combo_grupo_id');
            $table->unsignedBigInteger('producto_id');
            $table->decimal('precio_extra_mxn', 12, 2)->default(0);
            $table->boolean('activo')->default(true);

            $table->primary(['combo_grupo_id', 'producto_id'], 'catalogo_combo_grupo_opciones_pk');
            $table->foreign('combo_grupo_id', 'catalogo_combo_grupo_opciones_grupo_fk')
                ->references('id')
                ->on('catalogo.combo_grupos')
                ->cascadeOnDelete();
            $table->foreign('producto_id', 'catalogo_combo_grupo_opciones_producto_fk')
                ->references('id')
                ->on('catalogo.productos')
                ->restrictOnDelete();
        });
        DB::statement('ALTER TABLE catalogo.combo_grupo_opciones ADD CONSTRAINT chk_combo_grupo_opciones_precio CHECK (precio_extra_mxn >= 0)');

        Schema::create('catalogo.modificadores', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre')->unique();
            $table->decimal('precio_extra_mxn', 12, 2)->default(0);
            $table->boolean('activo')->default(true);
        });
        DB::statement('ALTER TABLE catalogo.modificadores ADD CONSTRAINT chk_modificadores_precio CHECK (precio_extra_mxn >= 0)');

        Schema::create('catalogo.producto_modificadores', function (Blueprint $table): void {
            $table->unsignedBigInteger('producto_id');
            $table->unsignedBigInteger('modificador_id');

            $table->primary(['producto_id', 'modificador_id'], 'catalogo_producto_modificadores_pk');
            $table->foreign('producto_id', 'catalogo_producto_modificadores_producto_fk')
                ->references('id')
                ->on('catalogo.productos')
                ->cascadeOnDelete();
            $table->foreign('modificador_id', 'catalogo_producto_modificadores_modificador_fk')
                ->references('id')
                ->on('catalogo.modificadores')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalogo.producto_modificadores');
        Schema::dropIfExists('catalogo.modificadores');
        Schema::dropIfExists('catalogo.combo_grupo_opciones');
        Schema::dropIfExists('catalogo.combo_grupos');
        Schema::dropIfExists('catalogo.combo_items');
        Schema::dropIfExists('catalogo.menu_productos');
        Schema::dropIfExists('catalogo.producto_categorias');
        Schema::dropIfExists('catalogo.horario_menus');
        Schema::dropIfExists('catalogo.productos');
        Schema::dropIfExists('catalogo.categorias');
        Schema::dropIfExists('catalogo.menus');
        Schema::dropIfExists('catalogo.horario_dias');
        Schema::dropIfExists('catalogo.horarios');
    }
};
