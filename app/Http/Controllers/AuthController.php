<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditService;
use App\Services\CodigoAccesoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    public const SESION_PENDIENTE = 'autenticacion.usuario_pendiente';

    public function create()
    {
        return view('auth.login');
    }

    /** Paso 1: valida credenciales y envía el código de verificación al correo. */
    public function store(Request $request, CodigoAccesoService $codigos, AuditService $audit)
    {
        $credentials = $request->validate([
            'usuario' => ['required', 'string', 'max:190'],
            'clave' => ['required', 'string', 'max:255'],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'max' => 'El campo :attribute no debe superar :max caracteres.',
        ], [
            'usuario' => 'usuario o correo',
            'clave' => 'contraseña',
        ]);

        $identificador = trim($credentials['usuario']);
        $throttleKey = hash('sha256', mb_strtolower($identificador)) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $audit->security('LOGIN_BLOCKED', null, ['reason' => 'rate_limit']);
            $seconds = RateLimiter::availableIn($throttleKey);

            // R-15: el bloqueo temporal responde HTTP 429 (Too Many Requests) con Retry-After.
            $errores = (new ViewErrorBag())->put('default', new MessageBag([
                'usuario' => "Demasiados intentos. Vuelva a intentarlo en {$seconds} segundos.",
            ]));

            return response()
                ->view('auth.login', ['errors' => $errores], Response::HTTP_TOO_MANY_REQUESTS)
                ->header('Retry-After', (string) $seconds);
        }

        $user = $this->cuentaPorCredenciales($identificador, $credentials['clave']);
        if (! $user) {
            RateLimiter::hit($throttleKey, 60);
            $audit->security('LOGIN_FAILED', null, ['reason' => 'invalid_credentials']);
            $this->registrarIntentoFallido($request, 'invalid_credentials');
            throw ValidationException::withMessages([
                'usuario' => 'El usuario, el correo o la contraseña no son correctos.',
            ]);
        }

        // Una identidad sin rol activo no debe iniciar sesión, aunque la contraseña sea correcta.
        if (! $user->roles()->exists()) {
            $audit->security('LOGIN_FAILED', $user->id_usuario, ['reason' => 'no_active_role']);
            $this->registrarIntentoFallido($request, 'no_active_role');
            throw ValidationException::withMessages([
                'usuario' => 'La cuenta no tiene un rol activo. Contacte al administrador.',
            ]);
        }

        RateLimiter::clear($throttleKey);
        $codigos->emitir($user);
        $request->session()->regenerate();
        $request->session()->put(self::SESION_PENDIENTE, $user->id_usuario);

        return redirect()->route('login.verificar');
    }

    public function destroy(Request $request, AuditService $audit)
    {
        $actorId = Auth::id();
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $audit->security('LOGOUT', $actorId);

        return redirect()->route('login');
    }

    /**
     * R-15: además de la bitácora en MySQL, deja una línea en storage/logs/seguridad.log
     * para que Fail2ban bloquee la IP en el firewall. No se escribe el usuario ni la clave.
     */
    private function registrarIntentoFallido(Request $request, string $motivo): void
    {
        Log::channel('seguridad')->warning("LOGIN_FAILED ip={$request->ip()} motivo={$motivo}");
    }

    /** Acepta nombre de usuario o correo; un correo compartido exige que la contraseña identifique una sola cuenta. */
    private function cuentaPorCredenciales(string $identificador, string $clave): ?User
    {
        $activas = fn (Builder $query) => $query->where('estado', 'activo')
            ->whereHas('persona', fn (Builder $persona) => $persona->where('estado', 'activo'));

        $porUsuario = $activas(User::query())->where('nombre_usuario', $identificador)->first();
        $candidatas = $porUsuario
            ? collect([$porUsuario])
            : $activas(User::query()->conCorreo($identificador))->get();

        $coincidentes = $candidatas->filter(fn (User $user): bool => Hash::check($clave, $user->password));
        if ($coincidentes->count() > 1) {
            throw ValidationException::withMessages([
                'usuario' => 'Este correo está asociado a varias cuentas. Ingrese su nombre de usuario.',
            ]);
        }

        return $coincidentes->first();
    }
}
