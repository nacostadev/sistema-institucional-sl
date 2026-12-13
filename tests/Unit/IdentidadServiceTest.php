<?php

namespace Tests\Unit;

use App\Models\Persona;
use App\Models\User;
use App\Services\IdentidadService;
use RuntimeException;
use Tests\TestCase;

class IdentidadServiceTest extends TestCase
{
    public function test_it_returns_a_deterministic_hmac_with_safe_normalization(): void
    {
        config(['seguridad.pii_hmac_key' => 'test-key']);

        $service = new IdentidadService();

        $this->assertSame(
            hash_hmac('sha256', '12345678', 'test-key'),
            $service->hashDni(' 12345678 ')
        );
        $this->assertSame($service->hashDni('12345678'), $service->hashDni('12345678'));
        $this->assertSame(
            hash_hmac('sha256', 'user@example.test', 'test-key'),
            $service->hashCorreo('USER@example.test')
        );
        $this->assertSame('12345678', $service->descifrar($service->cifrar('12345678')));
    }

    public function test_it_throws_when_the_hmac_key_is_not_configured(): void
    {
        config(['seguridad.pii_hmac_key' => null]);

        $this->expectException(RuntimeException::class);

        (new IdentidadService())->hmac('12345678');
    }

    public function test_user_pii_attributes_are_encrypted_and_hashed_with_the_required_normalization(): void
    {
        config(['seguridad.pii_hmac_key' => 'test-key']);

        // Los datos personales se guardan cifrados en Persona; User sólo los delega.
        $persona = new Persona();
        $persona->dni = ' 12345678 ';
        $persona->correo = 'USER@example.test';

        $attributes = $persona->getAttributes();

        $this->assertSame(hash_hmac('sha256', '12345678', 'test-key'), $attributes['dni_hash']);
        $this->assertSame(hash_hmac('sha256', 'user@example.test', 'test-key'), $attributes['correo_hash']);
        $this->assertSame('12345678', $persona->dni);
        $this->assertSame('user@example.test', $persona->correo);
        $this->assertStringNotContainsString('12345678', $attributes['dni_cifrado']);

        $user = new User();
        $user->correo = 'OTRO@example.test';
        $this->assertSame('otro@example.test', $user->correo);
        $this->assertArrayNotHasKey('correo_cifrado', $user->getAttributes());
        $this->assertStringNotContainsString('USER@example.test', $attributes['correo_cifrado']);
    }
}
