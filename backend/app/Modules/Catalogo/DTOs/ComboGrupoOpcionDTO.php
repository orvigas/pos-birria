<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\DTOs;

final readonly class ComboGrupoOpcionDTO
{
    public function __construct(
        public int $productoId,
        public string $precioExtraMxn = '0.00',
        public bool $activo = true,
    ) {}
}
