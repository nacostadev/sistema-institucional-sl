<?php

namespace App\Http\Controllers;

use App\Services\RecuperacionCuentaService;
use App\Support\PoliticaContrasena;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class RecuperacionCuentaController extends Controller
{
    private const MENSAJE_ENVIO = 'Si el correo está registrado, recibirá un enlace para restablecer su contraseña.';

    public function create()
    {
        return view('auth.recuperar');
    }

    public function store(Request $request, RecuperacionCuentaService $recuperacion)
    {
        $datos = $request->validate(
            ['correo' => ['required', 'email:rfc', 'max:190']],
            ['required' => 'Ingrese su correo registrado.', 'email' => 'Ingrese un correo electrónico válido.', 'max' => 'El correo no debe superar :max caracteres.']
        );

        $clave = 'recuperacion|' . hash('sha256', mb_strtolower($datos['correo'])) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($clave, 3)) {
            throw ValidationException::withMessages([
                'correo' => 'Demasiadas solicitudes. Inténtelo en ' . RateLimiter::availableIn($clave) . ' segundos.',
            ]);
        }
        RateLimiter::hit($clave, 300);

        $recuperacion->solicitar($datos['correo']);

        return back()->with('status', self::MENSAJE_ENVIO);
    }

    public function edit(string $token, RecuperacionCuentaService $recuperacion)
    {
        if (! $recuperacion->usuarioPorToken($token)) {
            return redirect()->route('password.request')
                ->withErrors(['correo' => 'El enlace no es válido o ya venció. Solicite uno nuevo.']);
        }

        return view('auth.restablecer', ['token' => $token]);
    }

    public function update(Request $request, RecuperacionCuentaService $recuperacion)
    {
        $datos = $request->validate([
            'token' => ['required', 'string', 'size:64'],
            'password' => ['required', 'confirmed', PoliticaContrasena::regla()],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'confirmed' => 'La confirmación de la contraseña no coincide.',
            'size' => 'El enlace no es válido.',
        ] + PoliticaContrasena::mensajes(), [
            'password' => 'nueva contraseña',
        ]);

        $user = $recuperacion->usuarioPorToken($datos['token']);
        if (! $user) {
            return redirect()->route('password.request')
                ->withErrors(['correo' => 'El enlace no es válido o ya venció. Solicite uno nuevo.']);
        }

        $recuperacion->restablecer($user, $datos['password']);

        return redirect()->route('login')->with('status', 'Contraseña actualizada. Inicie sesión con su nueva contraseña.');
    }
}
