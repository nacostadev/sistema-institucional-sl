<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use RuntimeException;

class IdentidadService
{
    public function hmac(string $identificador): string
    {
        $key = config('seguridad.pii_hmac_key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('La clave PII_HMAC_KEY no está configurada.');
        }

        return hash_hmac('sha256', $identificador, $key);
    }

    /** HMAC de un secreto de un solo uso (código o enlace), ligado a su propósito. */
    public function hashSecreto(string $proposito, string $valor): string
    {
        return $this->hmac($proposito . '|' . $valor);
    }

    public function hashDni(string $dni): string
    {
        return $this->hmac($this->normalizeDni($dni));
    }

    public function hashCorreo(string $correo): string
    {
        return $this->hmac($this->normalizeCorreo($correo));
    }

    public function normalizeDni(string $dni): string
    {
        return preg_replace('/\s+/', '', trim($dni)) ?? trim($dni);
    }

    public function normalizeCorreo(string $correo): string
    {
        return mb_strtolower(trim($correo));
    }

    public function cifrar(string $valor): string
    {
        return Crypt::encryptString($valor);
    }

    public function descifrar(string $valorCifrado): string
    {
        return Crypt::decryptString($valorCifrado);
    }
}
