<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RecuperacionCuentaMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /** @param array<int, array{usuario: string, enlace: string}> $cuentas */
    public function __construct(
        public readonly array $cuentas,
        public readonly int $minutos,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Recuperación de cuenta - Instituto San Luis');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.recuperacion-cuenta');
    }
}
