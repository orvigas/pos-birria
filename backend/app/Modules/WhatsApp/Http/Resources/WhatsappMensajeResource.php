<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Http\Resources;

use App\Modules\WhatsApp\Models\WhatsappMensaje;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WhatsappMensaje
 */
class WhatsappMensajeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WhatsappMensaje $msg */
        $msg = $this->resource;

        $usuario = null;
        if ($msg->relationLoaded('usuario') && $msg->usuario !== null) {
            $usuario = [
                'id' => $msg->usuario->id,
                'nombre' => $msg->usuario->nombre,
            ];
        }

        return [
            'id' => $msg->id,
            'conversacion_id' => $msg->conversacion_id,
            'direccion' => $msg->direccion,
            'tipo' => $msg->tipo,
            'wamid' => $msg->wamid,
            'usuario' => $usuario,
            'contenido' => $msg->contenido,
            'creado_en' => $msg->creado_en->toIso8601String(),
        ];
    }
}
