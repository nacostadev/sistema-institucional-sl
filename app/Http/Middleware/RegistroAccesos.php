<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * R-03 (CrowdSec): php artisan serve no deja un registro de accesos estándar,
 * así que cada petición se escribe en storage/logs/accesos.log con el formato
 * Combined de Apache, el mismo que CrowdSec lee con su parser apache2.
 */
class RegistroAccesos
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        Log::channel('accesos')->info(sprintf(
            '%s - - [%s] "%s %s %s" %d %s "%s" "%s"',
            $request->ip() ?? '-',
            now()->format('d/M/Y:H:i:s O'),
            $request->getMethod(),
            $this->rutaSinSecretos($request->getRequestUri()),
            $request->getProtocolVersion() ?? 'HTTP/1.1',
            $response->getStatusCode(),
            $this->tamano($response),
            $this->limpiar($request->headers->get('referer', '-')),
            $this->limpiar($request->userAgent() ?? '-'),
        ));

        return $response;
    }

    /** El token del enlace de recuperación de cuenta no debe quedar en el registro. */
    private function rutaSinSecretos(string $uri): string
    {
        return $this->limpiar((string) preg_replace('#^/recuperar-cuenta/[^/?]+#', '/recuperar-cuenta/[token]', $uri));
    }

    private function tamano(Response $response): string
    {
        $contenido = $response->getContent();

        return is_string($contenido) && $contenido !== '' ? (string) strlen($contenido) : '-';
    }

    /** Evita que comillas o saltos de línea enviados por el cliente rompan el formato de la línea. */
    private function limpiar(string $valor): string
    {
        return str_replace(['"', "\r", "\n"], ['%22', '', ''], $valor);
    }
}
