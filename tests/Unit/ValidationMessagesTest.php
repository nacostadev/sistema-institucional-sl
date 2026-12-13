<?php

namespace Tests\Unit;

use App\Http\Requests\ModuleRequest;
use Illuminate\Support\Facades\Validator;
use App\Support\PoliticaContrasena;
use Tests\TestCase;

class ValidationMessagesTest extends TestCase
{
    private function requestFor(string $module): ModuleRequest
    {
        $request = new class extends ModuleRequest {
            protected function action(): string
            {
                return 'create';
            }
        };
        $request->setRouteResolver(fn () => new class ($module) {
            public function __construct(private string $module)
            {
            }

            public function parameter(string $key): ?string
            {
                return $key === 'module' ? $this->module : null;
            }
        });

        return $request;
    }

    public function test_required_and_format_errors_are_translated_and_use_field_labels(): void
    {
        $request = $this->requestFor('usuarios');
        $validator = Validator::make(
            ['nombre_usuario' => '', 'dni' => 'incorrecto', 'telefono' => 'x'],
            [
                'nombre_usuario' => ['required'],
                'dni' => ['regex:/^[0-9]{8,12}$/'],
                'telefono' => ['nullable', 'regex:/^9[0-9]{8}$/'],
            ],
            $request->messages(),
            $request->attributes()
        );

        $this->assertSame([
            'El campo usuario es obligatorio.',
            'El DNI debe contener entre 8 y 12 dígitos.',
            'El teléfono debe tener exactamente 9 dígitos y comenzar con 9.',
        ], $validator->errors()->all());
    }

    public function test_phone_must_have_nine_digits_and_start_with_nine(): void
    {
        $request = $this->requestFor('usuarios');
        $validator = Validator::make(
            ['telefono' => '912345678'],
            ['telefono' => ['nullable', 'regex:/^9[0-9]{8}$/']],
            $request->messages(),
            $request->attributes()
        );

        $this->assertFalse($validator->fails());
        $this->assertTrue(Validator::make(
            ['telefono' => '812345678'],
            ['telefono' => ['nullable', 'regex:/^9[0-9]{8}$/']]
        )->fails());
        $this->assertTrue(Validator::make(
            ['telefono' => '91234567'],
            ['telefono' => ['nullable', 'regex:/^9[0-9]{8}$/']]
        )->fails());
    }

    public function test_password_errors_are_translated(): void
    {
        $request = $this->requestFor('usuarios');
        $validator = Validator::make(
            ['password' => 'abc'],
            ['password' => [PoliticaContrasena::regla()]],
            $request->messages(),
            $request->attributes()
        );

        $this->assertSame([
            'La contraseña debe tener al menos 12 caracteres.',
            'La contraseña debe contener al menos una letra mayúscula y una minúscula.',
            'La contraseña debe contener al menos un carácter especial.',
            'La contraseña debe contener al menos un número.',
        ], $validator->errors()->all());
    }
}
