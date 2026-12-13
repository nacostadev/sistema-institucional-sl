<?php

namespace App\Services;

use App\Mail\RecuperacionCuentaMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Recuperación de cuenta por enlace de un solo uso enviado al correo registrado. */
class RecuperacionCuentaService
{
    private const PROPOSITO = 'recuperacion';

    public function __construct(
        private readonly IdentidadService $identidad,
        private readonly AuditService $audit,
    ) {
    }

    /** Envía un enlace por cada cuenta activa del correo; no revela si el correo existe. */
    public function solicitar(string $correo): void
    {
        $minutos = (int) config('seguridad.recuperacion.minutos');
        $cuentas = User::query()->conCorreo($correo)->where('estado', 'activo')->orderBy('nombre_usuario')->get()
            ->map(fn (User $user): array => [
                'usuario' => $user->nombre_usuario,
                'enlace' => route('password.reset', $this->emitirToken($user, $minutos)),
            ])->all();

        if ($cuentas === []) {
            return;
        }

        Mail::to($this->identidad->normalizeCorreo($correo))->send(new RecuperacionCuentaMail($cuentas, $minutos));
    }

    public function usuarioPorToken(string $token): ?User
    {
        return User::query()
            ->where('recuperacion_token_hash', $this->hash($token))
            ->where('recuperacion_expira_en', '>', now())
            ->where('estado', 'activo')
            ->first();
    }

    public function restablecer(User $user, string $nuevaContrasena): void
    {
        $anteriores = array_filter([$user->password, $user->password_anterior]);
        foreach ($anteriores as $hash) {
            if (Hash::check($nuevaContrasena, $hash)) {
                throw ValidationException::withMessages([
                    'password' => 'La nueva contraseña debe ser diferente a la contraseña anterior.',
                ]);
            }
        }

        // La base de datos (trg_usuario_bu) aplica lo mismo; se repite para no depender del motor.
        $user->forceFill([
            'password_anterior' => $user->password,
            'password' => $nuevaContrasena,
            'password_actualizado_en' => now(),
            'recuperacion_token_hash' => null,
            'recuperacion_expira_en' => null,
            'login_codigo_hash' => null,
            'login_codigo_expira_en' => null,
            'login_codigo_intentos' => 0,
            'remember_token' => Str::random(60),
        ])->save();

        $this->audit->security('PASSWORD_RESET', $user->id_usuario);
    }

    private function emitirToken(User $user, int $minutos): string
    {
        $token = Str::random(64);
        $user->forceFill([
            'recuperacion_token_hash' => $this->hash($token),
            'recuperacion_expira_en' => now()->addMinutes($minutos),
        ])->saveQuietly();
        $this->audit->security('PASSWORD_RESET_REQUESTED', $user->id_usuario);

        return $token;
    }

    private function hash(string $token): string
    {
        return $this->identidad->hashSecreto(self::PROPOSITO, $token);
    }
}
