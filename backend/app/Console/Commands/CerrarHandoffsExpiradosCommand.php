<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Configuracion\Services\ConfiguracionService;
use App\Modules\WhatsApp\Models\WhatsappConversacion;
use App\Modules\WhatsApp\Models\WhatsappMensaje;
use App\Modules\WhatsApp\Services\WhatsAppHandoffService;
use Illuminate\Console\Command;

class CerrarHandoffsExpiradosCommand extends Command
{
    protected $signature = 'pos:cerrar-handoffs-expirados';

    protected $description = 'Cierra automáticamente conversaciones de handoff WhatsApp inactivas más allá de bot.handoff_timeout_min.';

    public function handle(
        ConfiguracionService $configuracion,
        WhatsAppHandoffService $handoff,
    ): int {
        $timeoutMin = max(1, $configuracion->getInt('bot.handoff_timeout_min', 30));
        $cutoff = now()->subMinutes($timeoutMin)->toIso8601String();

        $expiradas = WhatsappConversacion::query()
            ->whereIn('estado', [
                WhatsappConversacion::ESTADO_ABIERTA,
                WhatsappConversacion::ESTADO_EN_ATENCION,
            ])
            ->where('ultimo_mensaje_entrante_en', '<=', $cutoff)
            ->whereDoesntHave('mensajes', static fn ($q) => $q
                ->where('direccion', WhatsappMensaje::DIRECCION_SALIENTE_HUMANO)
                ->where('creado_en', '>', $cutoff))
            ->get();

        $cerradas = 0;
        foreach ($expiradas as $conv) {
            $handoff->resolveConversation($conv, null, false, 'timeout_inactividad');
            $cerradas++;
        }

        $this->info("Cerradas {$cerradas} conversación(es) de handoff inactivas (> {$timeoutMin} min).");

        return self::SUCCESS;
    }
}
