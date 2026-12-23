<?php

declare(strict_types=1);

namespace App\Modules\Sistema\Mail;

use App\Modules\Sistema\DTOs\CriticalErrorPayload;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AlertaFalloCriticoMailable extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly CriticalErrorPayload $payload,
    ) {}

    public function envelope(): Envelope
    {
        $origen = strtoupper($this->payload->origen);
        $env = strtoupper($this->payload->entorno);
        $shortClass = class_basename($this->payload->clase);

        return new Envelope(
            subject: "[ALERTA CRÍTICA][{$env}][{$origen}] {$shortClass}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.alerta-fallo-critico',
            text: 'emails.alerta-fallo-critico-text',
            with: [
                'payload' => $this->payload,
            ],
        );
    }
}
