<?php

namespace App\Models\Concerns;

use App\Models\Persona;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Comportamiento común de los subtipos de persona (empleado, docente, estudiante).
 *
 * La clave primaria es id_persona (compartida con el supertipo). Los formularios
 * siguen trabajando con "usuario_id": al crear el registro se traduce a la
 * persona dueña de esa cuenta. Una vez creado, la persona no puede cambiarse.
 */
trait EsSubtipoDePersona
{
    public function initializeEsSubtipoDePersona(): void
    {
        $this->primaryKey = 'id_persona';
        $this->incrementing = false;
        $this->keyType = 'int';
        if (! in_array('nombre_completo', $this->appends, true)) {
            $this->appends[] = 'nombre_completo';
        }
    }

    public function persona(): BelongsTo
    {
        return $this->belongsTo(Persona::class, 'id_persona', 'id_persona');
    }

    public function usuario(): HasOne
    {
        return $this->hasOne(User::class, 'persona_id', 'id_persona');
    }

    public function getUsuarioIdAttribute(): ?int
    {
        $id = $this->usuario?->id_usuario;

        return $id === null ? null : (int) $id;
    }

    public function setUsuarioIdAttribute(mixed $usuarioId): void
    {
        if ($this->exists || $usuarioId === null || $usuarioId === '') {
            return; // La persona de un subtipo existente es inmutable.
        }

        $personaId = User::query()->whereKey((int) $usuarioId)->value('persona_id');
        if ($personaId !== null) {
            $this->attributes['id_persona'] = (int) $personaId;
        }
    }

    public function getNombreCompletoAttribute(): string
    {
        return $this->persona?->nombre_completo ?? '';
    }
}
