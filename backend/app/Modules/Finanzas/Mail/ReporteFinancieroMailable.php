<?php

declare(strict_types=1);

namespace App\Modules\Finanzas\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReporteFinancieroMailable extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $resumen
     * @param  list<array{filename: string, content: string}>  $adjuntosCsv
     * @param  list<string>  $tipos
     */
    public function __construct(
        public readonly string $destinatarioNombre,
        public readonly string $desde,
        public readonly string $hasta,
        public readonly array $resumen,
        public readonly array $tipos,
        public readonly array $adjuntosCsv,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Reporte Financiero ({$this->desde} a {$this->hasta}) — Birriería El Muñeco",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.reporte-financiero',
            text: 'emails.reporte-financiero-text',
            with: [
                'destinatarioNombre' => $this->destinatarioNombre,
                'desde' => $this->desde,
                'hasta' => $this->hasta,
                'pnl' => $this->resumen['pnl'],
                'porCanal' => $this->resumen['por_canal'] ?? [],
                'porMetodoPago' => $this->resumen['por_metodo_pago'] ?? [],
                'tipos' => $this->tipos,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $list = [];
        foreach ($this->adjuntosCsv as $adjunto) {
            $contenido = $adjunto['content'];
            $list[] = Attachment::fromData(
                static fn (): string => $contenido,
                $adjunto['filename'],
            )->withMime('text/csv; charset=UTF-8');
        }

        return $list;
    }
}
