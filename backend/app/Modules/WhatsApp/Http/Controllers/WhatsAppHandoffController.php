<?php

declare(strict_types=1);

namespace App\Modules\WhatsApp\Http\Controllers;

use App\Modules\Seguridad\Models\Usuario;
use App\Modules\WhatsApp\Http\Resources\WhatsappConversacionResource;
use App\Modules\WhatsApp\Http\Resources\WhatsappMensajeResource;
use App\Modules\WhatsApp\Models\WhatsappConversacion;
use App\Modules\WhatsApp\Services\WhatsAppHandoffService;
use App\Support\Exceptions\DomainProblemException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class WhatsAppHandoffController
{
    public function __construct(
        private WhatsAppHandoffService $handoff,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize($request);

        $estado = strtolower(trim((string) $request->query('estado', 'activas')));

        $query = WhatsappConversacion::query()
            ->with(['asignadoA:id,nombre', 'orden:id,folio', 'ultimoMensaje']);

        if ($estado === 'resueltas') {
            $query->where('estado', WhatsappConversacion::ESTADO_RESUELTA)
                ->orderByDesc('resuelto_en')
                ->orderByDesc('id')
                ->limit(50);
        } else {
            $query->whereIn('estado', [
                WhatsappConversacion::ESTADO_ABIERTA,
                WhatsappConversacion::ESTADO_EN_ATENCION,
            ])
                ->orderByDesc('prioridad')
                ->orderByDesc('ultimo_mensaje_entrante_en')
                ->limit(100);
        }

        $conversaciones = $query->get();

        return response()->json([
            'data' => WhatsappConversacionResource::collection($conversaciones)->resolve($request),
        ]);
    }

    public function mensajes(Request $request, WhatsappConversacion $conversacion): JsonResponse
    {
        $this->authorize($request);

        $conversacion->load(['asignadoA:id,nombre', 'orden:id,folio', 'ultimoMensaje']);

        $mensajes = $conversacion->mensajes()
            ->with('usuario:id,nombre')
            ->orderBy('id')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => [
                'conversacion' => (new WhatsappConversacionResource($conversacion))->resolve($request),
                'mensajes' => WhatsappMensajeResource::collection($mensajes)->resolve($request),
            ],
        ]);
    }

    public function tomar(Request $request, WhatsappConversacion $conversacion): JsonResponse
    {
        $usuario = $this->authorize($request);
        $updated = $this->handoff->takeConversation($conversacion, $usuario);

        return response()->json([
            'data' => (new WhatsappConversacionResource($updated))->resolve($request),
        ]);
    }

    public function responder(Request $request, WhatsappConversacion $conversacion): JsonResponse
    {
        $usuario = $this->authorize($request);

        $validated = $request->validate([
            'contenido' => ['required', 'string', 'min:1', 'max:2000'],
        ]);

        $mensaje = $this->handoff->sendHumanReply($conversacion, $usuario, (string) $validated['contenido']);

        return response()->json([
            'data' => (new WhatsappMensajeResource($mensaje))->resolve($request),
        ], 201);
    }

    public function resolver(Request $request, WhatsappConversacion $conversacion): JsonResponse
    {
        $usuario = $this->authorize($request);

        $validated = $request->validate([
            'notificar_cliente' => ['sometimes', 'boolean'],
        ]);

        $notificar = array_key_exists('notificar_cliente', $validated)
            ? (bool) $validated['notificar_cliente']
            : true;

        $updated = $this->handoff->resolveConversation($conversacion, $usuario, $notificar);

        return response()->json([
            'data' => (new WhatsappConversacionResource($updated))->resolve($request),
        ]);
    }

    private function authorize(Request $request): Usuario
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        if (! $usuario->can('whatsapp.handoff.atender')) {
            throw new DomainProblemException(
                403,
                'PERMISO_DENEGADO',
                'No tienes permiso para atender conversaciones de WhatsApp.',
            );
        }

        return $usuario;
    }
}
