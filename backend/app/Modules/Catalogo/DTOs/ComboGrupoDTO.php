<?php

declare(strict_types=1);

namespace App\Modules\Catalogo\DTOs;

final readonly class ComboGrupoDTO
{
    /** @param list<ComboGrupoOpcionDTO> $opciones */
    public function __construct(
        public string $nombre,
        public int $cantidadRequerida,
        public int $ordenDisplay = 0,
        public array $opciones = [],
    ) {}
}
