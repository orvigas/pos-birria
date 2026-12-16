<?php

declare(strict_types=1);

namespace App\Modules\Auditoria\Concerns;

use App\Modules\Auditoria\Support\AuditContextResolver;
use Illuminate\Database\Eloquent\SoftDeletes;
use LogicException;

trait HasSpanishSoftDeletes
{
    use SoftDeletes;

    public function getDeletedAtColumn(): string
    {
        return 'eliminado_en';
    }

    public function forceDelete(): ?bool
    {
        throw new LogicException(sprintf(
            'No se permite forceDelete() en %s: las entidades maestras solo admiten baja lógica.',
            static::class,
        ));
    }

    public function forceDeleteQuietly(): bool
    {
        throw new LogicException(sprintf(
            'No se permite forceDeleteQuietly() en %s: las entidades maestras solo admiten baja lógica.',
            static::class,
        ));
    }

    protected function runSoftDelete(): void
    {
        $query = $this->setKeysForSaveQuery($this->newModelQuery());

        $time = $this->freshTimestamp();
        $deletedAtColumn = $this->getDeletedAtColumn();
        $columns = [$deletedAtColumn => $this->fromDateTime($time)];

        $this->{$deletedAtColumn} = $time;

        if ($this->usesTimestamps() && $this->getUpdatedAtColumn() !== null) {
            $updatedAtColumn = $this->getUpdatedAtColumn();
            $this->{$updatedAtColumn} = $time;
            $columns[$updatedAtColumn] = $this->fromDateTime($time);
        }

        // Persistir eliminado_por_id y actualizado_por_id en el mismo UPDATE si el modelo usa Blameable
        if (in_array(Blameable::class, class_uses_recursive(static::class), true)) {
            $actorId = app(AuditContextResolver::class)->resolveUsuarioId();
            $this->setAttribute('eliminado_por_id', $actorId);
            $this->setAttribute('actualizado_por_id', $actorId);
            $columns['eliminado_por_id'] = $actorId;
            $columns['actualizado_por_id'] = $actorId;
        }

        $query->update($columns);

        $this->syncOriginalAttributes(array_keys($columns));

        $this->fireModelEvent('trashed', false);
    }
}
