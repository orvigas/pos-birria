<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Auditoria\Enums\EstadoAuditLog;
use App\Modules\Auditoria\Models\AuditLog;
use App\Modules\Auditoria\Support\AuditContextResolver;
use App\Modules\Marketing\Services\CuponService;
use App\Modules\Pos\Enums\EstadoOrdenItem;
use App\Modules\Pos\Models\EstadoOrden;
use App\Modules\Pos\Models\Orden;
use App\Modules\Pos\Support\PosAlertVersion;
use App\Modules\WhatsApp\Jobs\NotificarWhatsAppOrdenJob;
use App\Modules\WhatsApp\Repositories\WhatsAppSessionRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpirarOrdenesWhatsappCommand extends Command
{
    protected $signature = 'pos:expirar-ordenes-whatsapp';

    protected $description = 'Cancela automáticamente órdenes PENDIENTE_PAGO de WhatsApp cuyo TTL expiró sin comprobante pendiente/aprobado.';

    public function handle(
        WhatsAppSessionRepository $sessions,
        AuditContextResolver $contextResolver,
        CuponService $cuponService,
    ): int {
        $ahoraIso = now()->toIso8601String();
        $estadoCancelada = EstadoOrden::query()->where('codigo', 'CANCELADA')->first();
        if ($estadoCancelada === null) {
            $this->warn('Estado CANCELADA no encontrado.');

            return self::SUCCESS;
        }

        $candidatas = Orden::query()
            ->whereNotNull('expira_en')
            ->where('expira_en', '<=', $ahoraIso)
            ->whereHas('estado', static fn ($q) => $q->where('codigo', 'PENDIENTE_PAGO'))
            ->whereDoesntHave('comprobantesPago', static fn ($q) => $q->whereIn('estado', ['pendiente', 'aprobado']))
            ->pluck('id');

        $expiradas = 0;

        foreach ($candidatas as $ordenId) {
            /** @var ?array{turno_caja_id: int, wa_id: ?string, folio: string} $resultado */
            $resultado = DB::transaction(function () use ($ordenId, $estadoCancelada, $contextResolver, $cuponService): ?array {
                /** @var ?Orden $locked */
                $locked = Orden::query()
                    ->whereKey($ordenId)
                    ->lockForUpdate()
                    ->with(['estado', 'turnoCaja', 'contactoWhatsapp'])
                    ->first();

                if ($locked === null || $locked->estado?->codigo !== 'PENDIENTE_PAGO') {
                    return null;
                }

                if ($locked->expira_en === null || $locked->expira_en->gt(now())) {
                    return null;
                }

                $tieneComprobanteActivo = $locked->comprobantesPago()
                    ->whereIn('estado', ['pendiente', 'aprobado'])
                    ->exists();
                if ($tieneComprobanteActivo) {
                    return null;
                }

                $locked->items()
                    ->where('estado', EstadoOrdenItem::Activo)
                    ->update(['estado' => EstadoOrdenItem::Cancelado]);

                $locked->update([
                    'estado_id' => $estadoCancelada->id,
                    'estado_operativo' => Orden::OPERATIVO_CANCELADA,
                    'expira_en' => null,
                ]);

                $cuponService->liberarPorOrden($locked->id);

                $ctx = $contextResolver->resolve();
                AuditLog::query()->create([
                    'correlation_id' => $ctx['correlation_id'],
                    'usuario_id' => $locked->usuario_id,
                    'rol_snapshot' => 'sistema',
                    'terminal_id' => $locked->turnoCaja->terminal_id,
                    'modulo' => 'pos',
                    'accion' => 'expirar_orden_whatsapp',
                    'paso' => 'orden_expirada_ttl',
                    'estado' => EstadoAuditLog::Ok,
                    'entidad' => 'pos.ordenes',
                    'entidad_id' => (string) $locked->id,
                    'payload' => [
                        'folio' => $locked->folio,
                        'motivo' => 'ttl_pendiente_pago_expirado',
                    ],
                    'ip_address' => $ctx['ip_address'],
                    'user_agent' => 'artisan:pos:expirar-ordenes-whatsapp',
                ]);

                return [
                    'turno_caja_id' => $locked->turno_caja_id,
                    'wa_id' => $locked->contactoWhatsapp?->wa_id,
                    'folio' => $locked->folio,
                ];
            });

            if ($resultado === null) {
                continue;
            }

            $expiradas++;
            PosAlertVersion::bump($resultado['turno_caja_id']);

            if ($resultado['wa_id'] !== null && $resultado['wa_id'] !== '') {
                $sessions->clear($resultado['wa_id']);
                NotificarWhatsAppOrdenJob::dispatch(
                    $resultado['wa_id'],
                    "⏰ Tu pedido *{$resultado['folio']}* expiró automáticamente porque no recibimos el comprobante de pago a tiempo.\n\nSi aún deseas ordenar, escribe *Hola* para iniciar un nuevo pedido.",
                )->onQueue('whatsapp');
            }
        }

        $this->info("Expiradas {$expiradas} orden(es) PENDIENTE_PAGO de WhatsApp.");

        return self::SUCCESS;
    }
}
