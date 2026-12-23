<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Http\Resources;

use App\Modules\WhatsApp\Models\WhatsappConversacion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WhatsappConversacion
 */
class WhatsappConversacionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var WhatsappConversacion $conv */
        $conv = $this->resource;

        $asignadoA = null;
        if ($conv->relationLoaded('asignadoA') && $conv->asignadoA !== null) {
            $asignadoA = [
                'id' => $conv->asignadoA->id,
                'nombre' => $conv->asignadoA->nombre,
            ];
        }

        $ordenFolio = null;
        if ($conv->relationLoaded('orden') && $conv->orden !== null) {
            $ordenFolio = $conv->orden->folio;
        }

        $ultimoMensaje = null;
        if ($conv->relationLoaded('ultimoMensaje') && $conv->ultimoMensaje !== null) {
            $ultimoMensaje = [
                'id' => $conv->ultimoMensaje->id,
                'direccion' => $conv->ultimoMensaje->direccion,
                'tipo' => $conv->ultimoMensaje->tipo,
                'contenido' => $conv->ultimoMensaje->contenido,
                'creado_en' => $conv->ultimoMensaje->creado_en->toIso8601String(),
            ];
        }

        return [
            'id' => $conv->id,
            'wa_id' => $conv->wa_id,
            'nombre_perfil' => $conv->nombre_perfil,
            'turno_caja_id' => $conv->turno_caja_id,
            'orden_id' => $conv->orden_id,
            'orden_folio' => $ordenFolio,
            'estado' => $conv->estado,
            'motivo_handoff' => $conv->motivo_handoff,
            'prioridad' => $conv->prioridad,
            'resumen_contexto' => $conv->resumen_contexto,
            'asignado_a' => $asignadoA,
            'ultimo_mensaje_entrante_en' => $conv->ultimo_mensaje_entrante_en->toIso8601String(),
            'ventana_24h_activa' => $conv->isWithin24hWindow(),
            'ventana_24h_expira_en' => $conv->window24hExpiresAt()->toIso8601String(),
            'wa_me_url' => $conv->waMeUrl(),
            'derivado_en' => $conv->derivado_en->toIso8601String(),
            'atendido_en' => $conv->atendido_en?->toIso8601String(),
            'resuelto_en' => $conv->resuelto_en?->toIso8601String(),
            'ultimo_mensaje' => $ultimoMensaje,
        ];
    }
}
