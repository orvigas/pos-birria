<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\DTOs;

final readonly class ComboComponenteDTO
{
    public function __construct(
        public int $componenteProductoId,
        public int $cantidad,
    ) {}
}
