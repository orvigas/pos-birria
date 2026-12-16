<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Concerns;

use App\Modules\Auditoria\Support\AuditContextResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

trait Blameable
{
    public static function bootBlameable(): void
    {
        static::creating(static function (Model $model): void {
            $actorId = app(AuditContextResolver::class)->resolveUsuarioId();
            $attributes = $model->getAttributes();

            if (! array_key_exists('creado_por_id', $attributes) || $attributes['creado_por_id'] === null) {
                $model->setAttribute('creado_por_id', $actorId);
            }

            if (! array_key_exists('actualizado_por_id', $attributes) || $attributes['actualizado_por_id'] === null) {
                $model->setAttribute('actualizado_por_id', $actorId);
            }
        });

        static::updating(static function (Model $model): void {
            $actorId = app(AuditContextResolver::class)->resolveUsuarioId();
            $model->setAttribute('actualizado_por_id', $actorId);
        });

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::restoring(static function (Model $model): void {
                $actorId = app(AuditContextResolver::class)->resolveUsuarioId();
                $model->setAttribute('eliminado_por_id', null);
                $model->setAttribute('actualizado_por_id', $actorId);
            });
        }
    }
}
