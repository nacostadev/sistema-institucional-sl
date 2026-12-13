<?php

namespace App\Models;

use App\Models\Concerns\EsSubtipoDePersona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;

/** Subtipo de persona: trabajador de la institución con un cargo. */
class Empleado extends Model
{
    use EsSubtipoDePersona;

    protected $table = 'empleado';
    public $timestamps = true;
    protected $fillable = ['usuario_id', 'id_persona', 'cargo_id', 'codigo_empleado', 'fecha_ingreso', 'fecha_cese', 'estado'];
    protected $attributes = ['tipo_persona' => Persona::EMPLEADO];

    protected function casts(): array
    {
        return ['fecha_ingreso' => 'date', 'fecha_cese' => 'date'];
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class, 'cargo_id', 'id_cargo');
    }

    public function docente(): HasOne
    {
        return $this->hasOne(Docente::class, 'id_persona', 'id_persona');
    }

    public function historialCargos(): HasMany
    {
        return $this->hasMany(EmpleadoCargoHistorial::class, 'empleado_id', 'id_persona');
    }

    /**
     * Garantiza que la persona exista como empleado con un cargo docente.
     * Si aún no es empleado, se le registra con el cargo DOCENTE.
     */
    public static function asegurarDocente(int $personaId): self
    {
        $empleado = static::query()->with('cargo')->find($personaId);
        if (! $empleado) {
            return static::query()->create([
                'id_persona' => $personaId,
                'cargo_id' => Cargo::docente()->getKey(),
                'codigo_empleado' => sprintf('EMP-%06d', $personaId),
                'fecha_ingreso' => now()->toDateString(),
                'estado' => 'activo',
            ]);
        }

        if (! $empleado->cargo?->es_docente) {
            throw ValidationException::withMessages([
                'usuario_id' => 'El empleado tiene un cargo no docente. Cambie su cargo antes de registrarlo como docente.',
            ]);
        }

        return $empleado;
    }
}
