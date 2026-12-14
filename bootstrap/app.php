<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use App\Http\Middleware\RegistroAccesos;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [SecurityHeaders::class]);
        // R-03 (CrowdSec): todas las peticiones, también las que terminan en 404 o 405.
        $middleware->append(RegistroAccesos::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Formulario enviado con la sesión vencida (token CSRF caducado): en vez de la página
        // "419 Page Expired", se vuelve al login con un aviso. Nunca se reenvía la contraseña.
        // Laravel la entrega ya convertida en HttpException 419, con la original como "previous".
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || ! $e->getPrevious() instanceof TokenMismatchException) {
                return null;
            }

            $mensaje = 'Su sesión expiró por inactividad. Vuelva a ingresar sus datos para continuar.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $mensaje], 419);
            }

            if ($request->user()) {
                return back()->with('aviso', $mensaje);
            }

            return redirect()->route('login')
                ->withInput($request->only('usuario'))
                ->with('aviso', $mensaje);
        });
    })->create();
