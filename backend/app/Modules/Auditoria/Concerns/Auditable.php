<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Concerns;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

trait Auditable
{
    protected static bool $auditingDisabled = false;

    protected bool $isRestoringForAudit = false;

    /** @var list<string> */
    private static array $defaultAuditExclude = [
        'password_hash',
        'pin_hash',
        'remember_token',
        'creado_en',
        'actualizado_en',
        'eliminado_en',
        'creado_por_id',
        'actualizado_por_id',
        'eliminado_por_id',
    ];

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutAuditing(callable $callback): mixed
    {
        $previous = self::$auditingDisabled;
        self::$auditingDisabled = true;

        try {
            return $callback();
        } finally {
            self::$auditingDisabled = $previous;
        }
    }

    public static function bootAuditable(): void
    {
        static::created(static function (Model $model): void {
            /** @var self&Model $model */
            $model->recordAuditEvent('created', null, $model->filterAuditAttributes($model->getAttributes()));
        });

        static::updated(static function (Model $model): void {
            /** @var self&Model $model */
            if ($model->isRestoringForAudit) {
                return;
            }

            $changes = $model->filterAuditAttributes($model->getChanges());
            if ($changes === []) {
                return;
            }

            $original = [];
            foreach (array_keys($changes) as $key) {
                $original[$key] = $model->getRawOriginal($key);
            }

            $model->recordAuditEvent('updated', $original, $changes);
        });

        static::deleted(static function (Model $model): void {
            /** @var self&Model $model */
            $model->recordAuditEvent('deleted', $model->filterAuditAttributes($model->getRawOriginal()), null);
        });

        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::restoring(static function (Model $model): void {
                /** @var self&Model $model */
                $model->isRestoringForAudit = true;
            });

            static::restored(static function (Model $model): void {
                /** @var self&Model $model */
                $model->isRestoringForAudit = false;
                $model->recordAuditEvent('restored', null, $model->filterAuditAttributes($model->getAttributes()));
            });
        }
    }

    /**
     * @param  ?array<string, mixed>  $antes
     * @param  ?array<string, mixed>  $despues
     */
    protected function recordAuditEvent(string $accion, ?array $antes, ?array $despues): void
    {
        if (self::$auditingDisabled) {
            return;
        }

        $ctx = app(AuditContextResolver::class)->resolve();
        $table = $this->getTable();
        $modulo = str_contains($table, '.') ? explode('.', $table, 2)[0] : 'sistema';

        AuditLog::query()->create([
            'correlation_id' => $ctx['correlation_id'],
            'usuario_id' => $ctx['usuario_id'],
            'rol_snapshot' => $ctx['rol_snapshot'],
            'terminal_id' => $ctx['terminal_id'],
            'modulo' => $modulo,
            'accion' => $accion,
            'paso' => 'eloquent_lifecycle',
            'estado' => EstadoAuditLog::Info,
            'entidad' => $table,
            'entidad_id' => (string) $this->getKey(),
            'valores_anteriores' => $antes,
            'valores_nuevos' => $despues,
            'payload' => [],
            'ip_address' => $ctx['ip_address'],
            'user_agent' => $ctx['user_agent'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function filterAuditAttributes(array $attributes): array
    {
        $excluded = self::$defaultAuditExclude;
        if (property_exists($this, 'auditExclude') && is_array($this->auditExclude)) {
            $excluded = array_merge($excluded, $this->auditExclude);
        }

        return array_diff_key($attributes, array_flip($excluded));
    }
}
