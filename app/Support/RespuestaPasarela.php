<?php

namespace App\Support;

/** Limpia la respuesta de la pasarela antes de guardarla: nunca se almacenan datos de tarjeta. */
final class RespuestaPasarela
{
    private const CLAVES_PROHIBIDAS = '/^(cvv2?|cvc2?|pan|card_?number|numero_?tarjeta|security_?code|expir\w*|exp_?(month|year))$/i';

    public static function sanitizar(array $respuesta): array
    {
        $limpia = [];
        foreach ($respuesta as $clave => $valor) {
            if (is_string($clave) && preg_match(self::CLAVES_PROHIBIDAS, $clave)) {
                continue;
            }
            $limpia[$clave] = match (true) {
                is_array($valor) => self::sanitizar($valor),
                is_string($valor) => self::enmascararTarjetas($valor),
                default => $valor,
            };
        }

        return $limpia;
    }

    /** Un número de tarjeta (13 a 19 dígitos, prefijo 2-6, válido por Luhn) se reduce a sus últimos 4. */
    private static function enmascararTarjetas(string $texto): string
    {
        return preg_replace_callback('/\b[2-6](?:[ -]?\d){12,18}\b/', function (array $coincidencia): string {
            $digitos = preg_replace('/\D/', '', $coincidencia[0]);

            return self::luhn($digitos) ? '****' . substr($digitos, -4) : $coincidencia[0];
        }, $texto);
    }

    private static function luhn(string $digitos): bool
    {
        $suma = 0;
        foreach (array_reverse(str_split($digitos)) as $i => $digito) {
            $valor = (int) $digito * ($i % 2 === 1 ? 2 : 1);
            $suma += $valor > 9 ? $valor - 9 : $valor;
        }

        return $suma % 10 === 0;
    }
}
