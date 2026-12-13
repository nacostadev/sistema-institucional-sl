<?php

namespace App\Support;

use Illuminate\Validation\Rules\Password;

/** Política única de contraseñas del sistema y sus mensajes. */
final class PoliticaContrasena
{
    public const LONGITUD_MINIMA = 12;

    public static function regla(): Password
    {
        return Password::min(self::LONGITUD_MINIMA)->letters()->mixedCase()->numbers()->symbols();
    }

    public static function mensajes(string $campo = 'password'): array
    {
        return [
            "{$campo}.min" => 'La contraseña debe tener al menos :min caracteres.',
            "{$campo}.mixed" => 'La contraseña debe contener al menos una letra mayúscula y una minúscula.',
            "{$campo}.letters" => 'La contraseña debe contener al menos una letra.',
            "{$campo}.numbers" => 'La contraseña debe contener al menos un número.',
            "{$campo}.symbols" => 'La contraseña debe contener al menos un carácter especial.',
            "{$campo}.uncompromised" => 'La contraseña indicada no es segura. Elija otra.',
        ];
    }
}
