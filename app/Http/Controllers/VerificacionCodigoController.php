<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use App\Services\CodigoAccesoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Paso 2 del inicio de sesión: validación del código enviado al correo. */
class VerificacionCodigoController extends Controller
{
    public function create(Request $request)
    {
        $user = $this->pendiente($request);
        if (! $user) {
            return redirect()->route('login');
        }

        return view('auth.verificar-codigo', ['correo' => $this->enmascarar((string) $user->correo)]);
    }

    public function store(Request $request, CodigoAccesoService $codigos, AuditService $audit)
    {
        $user = $this->pendiente($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $datos = $request->validate(
            ['codigo' => ['required', 'digits:6']],
            ['required' => 'Ingrese el código de verificación.', 'digits' => 'El código debe tener 6 dígitos.']
        );

        if (! $codigos->verificar($user, $datos['codigo'])) {
            if ($codigos->intentosAgotados($user->refresh())) {
                $codigos->invalidar($user);
                $request->session()->forget(AuthController::SESION_PENDIENTE);

                return redirect()->route('login')->withErrors([
                    'usuario' => 'Se superó el número de intentos. Inicie sesión nuevamente.',
                ]);
            }

            throw ValidationException::withMessages(['codigo' => 'El código es incorrecto o ya venció.']);
        }

        $request->session()->forget(AuthController::SESION_PENDIENTE);
        $user->forceFill(['ultimo_acceso_en' => now()])->saveQuietly();
        Auth::login($user);
        $request->session()->regenerate();
        $audit->security('LOGIN_SUCCESS', $user->id_usuario);

        return redirect()->intended(route('dashboard'));
    }

    public function reenviar(Request $request, CodigoAccesoService $codigos)
    {
        $user = $this->pendiente($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $clave = 'reenvio-codigo|' . $user->id_usuario;
        if (RateLimiter::tooManyAttempts($clave, 1)) {
            throw ValidationException::withMessages([
                'codigo' => 'Espere ' . RateLimiter::availableIn($clave) . ' segundos para solicitar otro código.',
            ]);
        }

        RateLimiter::hit($clave, (int) config('seguridad.codigo_acceso.reenvio_segundos'));
        $codigos->emitir($user);

        return back()->with('status', 'Enviamos un nuevo código a su correo.');
    }

    private function pendiente(Request $request): ?User
    {
        $id = $request->session()->get(AuthController::SESION_PENDIENTE);

        return $id ? User::query()->with('persona')->where('estado', 'activo')->find($id) : null;
    }

    private function enmascarar(string $correo): string
    {
        [$local, $dominio] = array_pad(explode('@', $correo, 2), 2, '');

        return mb_substr($local, 0, 2) . str_repeat('*', max(mb_strlen($local) - 2, 3)) . '@' . $dominio;
    }
}
