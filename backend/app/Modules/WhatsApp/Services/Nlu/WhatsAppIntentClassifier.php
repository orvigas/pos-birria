<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Services\Nlu;

use Illuminate\Support\Str;

/** Intenciones explícitas que no son un pedido. El handoff tiene sus propias palabras clave. */
final readonly class WhatsAppIntentClassifier
{
    public const ESTATUS = 'estatus_pedido';

    public const HORARIO = 'horario_ubicacion';

    public const QUITAR = 'quitar_item';

    private const PATRONES = [
        self::QUITAR => '/^(quita|quitar|quitame|elimina|eliminar|borra|borrar|ya no quiero)\b/',
        self::ESTATUS => '/\b(estatus|status|(como|donde) (va|esta) (mi|el) (pedido|orden)|cuanto (falta|tarda)|ya (esta|mero) (mi|el) (pedido|orden)|mi pedido ya)\b/',
        self::HORARIO => '/\b(a que hora|hasta que hora|estan abiertos|abren|cierran|donde (estan|se ubican|quedan)|ubicacion|ubicados|direccion del (local|negocio))\b/',
    ];

    public function classify(string $texto): ?string
    {
        $normalizado = trim((string) preg_replace('/[^a-z0-9\s]/', ' ', Str::lower(Str::ascii($texto))));

        // Si además trae cantidades es un pedido: se procesa y la pregunta queda como "no reconocido"
        $esPedido = preg_match('/(^|[,;\n]\s*)(\d{1,2}|un|una|dos|tres|cuatro|cinco)\s+\p{L}/iu', trim($texto)) === 1;

        foreach (self::PATRONES as $intent => $patron) {
            if ($esPedido && $intent !== self::QUITAR) {
                continue;
            }

            if (preg_match($patron, $normalizado) === 1) {
                return $intent;
            }
        }

        return null;
    }
}
