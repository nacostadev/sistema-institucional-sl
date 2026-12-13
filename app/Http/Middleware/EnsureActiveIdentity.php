<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        // Se consulta el estado ACTUAL en BD, no la relación de roles cacheada en sesión.
        $activeAccount = $user && User::query()
            ->whereKey($user->getAuthIdentifier())
            ->where('estado', 'activo')
            ->exists();
        $activeRole = $activeAccount && $user->roles()->exists();

        if (! $activeAccount || ! $activeRole) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                abort(403, 'La cuenta o el rol ya no tiene acceso activo.');
            }

            return redirect()->route('login')->withErrors([
                'usuario' => 'La sesión terminó porque la cuenta o el rol está inactivo.',
            ]);
        }

        return $next($request);
    }
}
