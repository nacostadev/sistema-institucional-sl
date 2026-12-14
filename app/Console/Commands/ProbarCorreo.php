<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** S-15: comprueba la configuración SMTP del .env enviando un correo de prueba. */
class ProbarCorreo extends Command
{
    protected $signature = 'correo:prueba {destino : Correo que recibirá la prueba}';

    protected $description = 'Envía un correo de prueba con la configuración SMTP del .env';

    public function handle(): int
    {
        $destino = (string) $this->argument('destino');
        if (! filter_var($destino, FILTER_VALIDATE_EMAIL)) {
            $this->error('El destino no es un correo válido.');

            return self::FAILURE;
        }

        $this->line('Mailer: ' . config('mail.default'));
        $this->line('Servidor: ' . config('mail.mailers.smtp.host') . ':' . config('mail.mailers.smtp.port'));
        $this->line('Usuario: ' . config('mail.mailers.smtp.username'));
        $this->line('Remitente: ' . config('mail.from.address'));

        try {
            Mail::raw(
                'Correo de prueba de la Plataforma Académica. Si lo recibe, la configuración SMTP funciona.',
                fn ($mensaje) => $mensaje->to($destino)->subject('Prueba SMTP - Plataforma Académica'),
            );
        } catch (Throwable $e) {
            // El mensaje de error de SMTP no incluye la contraseña.
            $this->error('No se pudo enviar: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Correo de prueba enviado a {$destino}. Revise la bandeja de entrada y la de spam.");

        return self::SUCCESS;
    }
}
