<?php

namespace App\Mail;

use App\Models\Pago;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BoletaPagoMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Pago $pago,
        public readonly string $nombre,
        public readonly string $concepto,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Boleta {$this->pago->serie_comprobante}-{$this->pago->numero_comprobante} - Instituto San Luis");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.boleta-pago');
    }
}
