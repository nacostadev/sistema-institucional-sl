<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\EsSubtipoDePersona;
use Illuminate\Database\Eloquent\Model;

/** Subtipo de persona: alumno de la institución. */
class Estudiante extends Model
{
    use EsSubtipoDePersona;

    protected $table = 'estudiante';
    public $timestamps = true;
    protected $fillable = ['usuario_id', 'id_persona', 'codigo_estudiante', 'fecha_ingreso', 'estado'];
    protected $attributes = ['tipo_persona' => Persona::ESTUDIANTE];

    public function matriculas(): HasMany
    {
        return $this->hasMany(Matricula::class, 'estudiante_id', 'id_persona');
    }
}
