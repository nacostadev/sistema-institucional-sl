<?php

namespace App\Models;

use App\Services\IdentidadService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Supertipo de la herencia: guarda los datos personales (cifrados) comunes a
 * empleados y estudiantes. Los subtipos comparten su clave primaria id_persona.
 */
class Persona extends Model
{
    public const EMPLEADO = 'EMPLEADO';
    public const ESTUDIANTE = 'ESTUDIANTE';

    protected $table = 'persona';
    protected $primaryKey = 'id_persona';
    public $timestamps = true;

    protected $fillable = [
        'tipo_persona',
        'tipo_documento',
        'dni',
        'correo',
        'nombres',
        'apellidos',
        'telefono',
        'fecha_nacimiento',
        'estado',
    ];

    protected $hidden = [
        'dni_cifrado',
        'dni_hash',
        'correo_cifrado',
        'correo_hash',
        'nombres_cifrados',
        'apellidos_cifrados',
        'telefono_cifrado',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    public function usuario(): HasOne
    {
        return $this->hasOne(User::class, 'persona_id', 'id_persona');
    }

    public function empleado(): HasOne
    {
        return $this->hasOne(Empleado::class, 'id_persona', 'id_persona');
    }

    public function estudiante(): HasOne
    {
        return $this->hasOne(Estudiante::class, 'id_persona', 'id_persona');
    }

    public function scopeConCorreo(Builder $query, string $correo): Builder
    {
        return $query->where('correo_hash', app(IdentidadService::class)->hashCorreo($correo));
    }

    public function scopeConDni(Builder $query, string $dni): Builder
    {
        return $query->where('dni_hash', app(IdentidadService::class)->hashDni($dni));
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim(implode(' ', array_filter([$this->nombres, $this->apellidos])));
    }

    public function getDniAttribute(): ?string
    {
        return $this->decryptAttribute('dni_cifrado');
    }

    public function setDniAttribute(?string $dni): void
    {
        $this->setEncryptedPii('dni_cifrado', 'dni_hash', $dni, 'dni');
    }

    public function getCorreoAttribute(): ?string
    {
        return $this->decryptAttribute('correo_cifrado');
    }

    public function setCorreoAttribute(?string $correo): void
    {
        $this->setEncryptedPii('correo_cifrado', 'correo_hash', $correo, 'correo');
    }

    public function getNombresAttribute(): ?string
    {
        return $this->decryptAttribute('nombres_cifrados');
    }

    public function setNombresAttribute(?string $nombres): void
    {
        $this->setEncrypted('nombres_cifrados', $nombres);
    }

    public function getApellidosAttribute(): ?string
    {
        return $this->decryptAttribute('apellidos_cifrados');
    }

    public function setApellidosAttribute(?string $apellidos): void
    {
        $this->setEncrypted('apellidos_cifrados', $apellidos);
    }

    public function getTelefonoAttribute(): ?string
    {
        return $this->decryptAttribute('telefono_cifrado');
    }

    public function setTelefonoAttribute(?string $telefono): void
    {
        $this->setEncrypted('telefono_cifrado', $telefono);
    }

    private function decryptAttribute(string $attribute): ?string
    {
        $value = $this->attributes[$attribute] ?? null;

        return $value === null ? null : app(IdentidadService::class)->descifrar($value);
    }

    private function setEncrypted(string $column, ?string $value): void
    {
        $this->attributes[$column] = $value === null
            ? null
            : app(IdentidadService::class)->cifrar(trim($value));
    }

    private function setEncryptedPii(string $encryptedColumn, string $hashColumn, ?string $value, string $kind): void
    {
        if ($value === null) {
            $this->attributes[$encryptedColumn] = null;
            $this->attributes[$hashColumn] = null;

            return;
        }

        $identity = app(IdentidadService::class);
        $normalized = $kind === 'correo'
            ? $identity->normalizeCorreo($value)
            : $identity->normalizeDni($value);

        // Evita reescribir el cifrado (y generar un UPDATE) si el valor no cambió.
        $hash = $kind === 'correo' ? $identity->hashCorreo($normalized) : $identity->hashDni($normalized);
        if (($this->attributes[$hashColumn] ?? null) === $hash) {
            return;
        }

        $this->attributes[$encryptedColumn] = $identity->cifrar($normalized);
        $this->attributes[$hashColumn] = $hash;
    }
}
