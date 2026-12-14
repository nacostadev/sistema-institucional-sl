<?php

namespace Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** Formulario enviado con la sesión vencida: aviso y vuelta al login en vez de "419 Page Expired". */
class SesionExpiradaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Las pruebas no validan el token CSRF; esta ruta simula el rechazo del token vencido.
        Route::middleware('web')->post('/_prueba/token-vencido', function () {
            throw new TokenMismatchException('CSRF token mismatch.');
        });
    }

    public function test_invitado_vuelve_al_login_con_aviso_y_sin_la_contrasena(): void
    {
        $this->post('/_prueba/token-vencido', ['usuario' => 'admin.demo', 'clave' => 'secreta'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('aviso')
            ->assertSessionHasInput('usuario', 'admin.demo')
            ->assertSessionMissing('_old_input.clave');

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Su sesión expiró por inactividad')
            ->assertSee('value="admin.demo"', false);
    }

    public function test_peticion_json_recibe_419_con_mensaje(): void
    {
        $this->postJson('/_prueba/token-vencido')
            ->assertStatus(419)
            ->assertJson(['message' => 'Su sesión expiró por inactividad. Vuelva a ingresar sus datos para continuar.']);
    }

    public function test_usuario_con_sesion_vuelve_a_la_pagina_anterior_con_aviso(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->from('/modulos/estudiantes')
            ->post('/_prueba/token-vencido')
            ->assertRedirect('/modulos/estudiantes')
            ->assertSessionHas('aviso');
    }
}
