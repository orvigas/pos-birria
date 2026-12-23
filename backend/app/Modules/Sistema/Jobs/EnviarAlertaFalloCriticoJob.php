<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Jobs;

use App\Modules\Sistema\DTOs\CriticalErrorPayload;
use App\Modules\Sistema\Mail\AlertaFalloCriticoMailable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;

class EnviarAlertaFalloCriticoJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 15;

    /**
     * @param  list<string>  $destinatarios
     */
    public function __construct(
        public readonly CriticalErrorPayload $payload,
        public readonly array $destinatarios,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        if ($this->destinatarios === []) {
            return;
        }

        Mail::to($this->destinatarios)->send(new AlertaFalloCriticoMailable($this->payload));
    }
}
