<?php

namespace App\Services;

use App\Mail\CodigoAccesoMail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/** Segundo factor del inicio de sesión: código de 6 dígitos enviado al correo de la persona. */
class CodigoAccesoService
{
    private const PROPOSITO = 'login';

    public function __construct(
        private readonly IdentidadService $identidad,
        private readonly AuditService $audit,
    ) {
    }

    public function emitir(User $user): void
    {
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $minutos = (int) config('seguridad.codigo_acceso.minutos');

        $user->forceFill([
            'login_codigo_hash' => $this->hash($user, $codigo),
            'login_codigo_expira_en' => now()->addMinutes($minutos),
            'login_codigo_intentos' => 0,
        ])->saveQuietly();

        Mail::to($user->correo)->send(new CodigoAccesoMail($user->persona->nombre_completo, $codigo, $minutos));
        $this->audit->security('LOGIN_CODE_SENT', $user->id_usuario);
    }

    public function verificar(User $user, string $codigo): bool
    {
        if (! $this->vigente($user)) {
            return false;
        }

        if (! hash_equals((string) $user->login_codigo_hash, $this->hash($user, $codigo))) {
            $user->forceFill(['login_codigo_intentos' => $user->login_codigo_intentos + 1])->saveQuietly();
            $this->audit->security('LOGIN_CODE_FAILED', $user->id_usuario);

            return false;
        }

        $this->invalidar($user);

        return true;
    }

    public function intentosAgotados(User $user): bool
    {
        return $user->login_codigo_intentos >= (int) config('seguridad.codigo_acceso.intentos');
    }

    public function invalidar(User $user): void
    {
        $user->forceFill([
            'login_codigo_hash' => null,
            'login_codigo_expira_en' => null,
            'login_codigo_intentos' => 0,
        ])->saveQuietly();
    }

    private function vigente(User $user): bool
    {
        return $user->login_codigo_hash !== null
            && $user->login_codigo_expira_en?->isFuture()
            && ! $this->intentosAgotados($user);
    }

    private function hash(User $user, string $codigo): string
    {
        return $this->identidad->hashSecreto(self::PROPOSITO, $user->id_usuario . '|' . $codigo);
    }
}
