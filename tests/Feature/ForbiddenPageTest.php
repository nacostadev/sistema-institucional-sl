<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ForbiddenPageTest extends TestCase
{
    public function test_forbidden_response_uses_the_institutional_layout(): void
    {
        Route::get('/_test-forbidden-page', static function () {
            abort(403, 'No tiene permiso para realizar esta acción.');
        });

        $this->get('/_test-forbidden-page')
            ->assertForbidden()
            ->assertSee('Acceso restringido')
            ->assertSee('No tiene permiso para realizar esta acción.')
            ->assertSee('Volver al inicio');
    }
}
