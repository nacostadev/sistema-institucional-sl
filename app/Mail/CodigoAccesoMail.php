<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CodigoAccesoMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $nombre,
        public readonly string $codigo,
        public readonly int $minutos,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Código de verificación - Instituto San Luis');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.codigo-acceso');
    }
}
