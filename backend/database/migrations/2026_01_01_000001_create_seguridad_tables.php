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
        DB::statement('CREATE SCHEMA IF NOT EXISTS seguridad');

        Schema::create('seguridad.usuarios', function (Blueprint $table): void {
            $table->id();
            $table->text('nombre');
            $table->text('email')->unique();
            $table->text('password_hash');
            $table->text('pin_hash')->nullable();
            $table->boolean('activo')->default(true);
            $table->timestampTz('creado_en')->useCurrent();
            $table->timestampTz('actualizado_en')->useCurrent();
        });

        Schema::create('seguridad.terminales', function (Blueprint $table): void {
            $table->id();
            $table->text('codigo')->unique();
            $table->text('nombre');
            $table->boolean('activa')->default(true);
            $table->timestampTz('creado_en')->useCurrent();
        });

        Schema::create('seguridad.personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->morphs('tokenable', 'seguridad_pat_tokenable_index');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index('seguridad_pat_expires_at_index');
            $table->timestamps();
        });

        // Spatie Laravel-Permission en esquema seguridad
        Schema::create('seguridad.permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();

            $table->unique(['name', 'guard_name'], 'seguridad_permissions_name_guard_unique');
        });

        Schema::create('seguridad.roles', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();

            $table->unique(['name', 'guard_name'], 'seguridad_roles_name_guard_unique');
        });

        Schema::create('seguridad.model_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');

            $table->index(['model_id', 'model_type'], 'seguridad_mhp_model_id_model_type_index');

            $table->foreign('permission_id', 'seguridad_mhp_permission_id_fk')
                ->references('id')
                ->on('seguridad.permissions')
                ->onDelete('cascade');

            $table->primary(['permission_id', 'model_id', 'model_type'], 'seguridad_mhp_primary');
        });

        Schema::create('seguridad.model_has_roles', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');

            $table->index(['model_id', 'model_type'], 'seguridad_mhr_model_id_model_type_index');

            $table->foreign('role_id', 'seguridad_mhr_role_id_fk')
                ->references('id')
                ->on('seguridad.roles')
                ->onDelete('cascade');

            $table->primary(['role_id', 'model_id', 'model_type'], 'seguridad_mhr_primary');
        });

        Schema::create('seguridad.role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');

            $table->foreign('permission_id', 'seguridad_rhp_permission_id_fk')
                ->references('id')
                ->on('seguridad.permissions')
                ->onDelete('cascade');

            $table->foreign('role_id', 'seguridad_rhp_role_id_fk')
                ->references('id')
                ->on('seguridad.roles')
                ->onDelete('cascade');

            $table->primary(['permission_id', 'role_id'], 'seguridad_rhp_primary');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguridad.role_has_permissions');
        Schema::dropIfExists('seguridad.model_has_roles');
        Schema::dropIfExists('seguridad.model_has_permissions');
        Schema::dropIfExists('seguridad.roles');
        Schema::dropIfExists('seguridad.permissions');
        Schema::dropIfExists('seguridad.personal_access_tokens');
        Schema::dropIfExists('seguridad.terminales');
        Schema::dropIfExists('seguridad.usuarios');
    }
};
