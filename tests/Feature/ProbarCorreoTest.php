<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** S-15: comando de prueba de la configuración SMTP. */
class ProbarCorreoTest extends TestCase
{
    public function test_envia_el_correo_de_prueba(): void
    {
        Mail::fake();

        $this->artisan('correo:prueba', ['destino' => 'alguien@example.com'])->assertSuccessful();
    }

    public function test_rechaza_un_destino_invalido(): void
    {
        $this->artisan('correo:prueba', ['destino' => 'no-es-correo'])->assertFailed();
    }

    public function test_informa_el_error_cuando_el_servidor_rechaza(): void
    {
        Mail::shouldReceive('raw')->andThrow(new \RuntimeException('Failed to authenticate on SMTP server'));

        $this->artisan('correo:prueba', ['destino' => 'alguien@example.com'])
            ->expectsOutputToContain('No se pudo enviar: Failed to authenticate')
            ->assertFailed();
    }
}
