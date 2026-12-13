<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Seccion extends Model
{
    protected $table = 'seccion';
    protected $primaryKey = 'id_seccion';
    public $timestamps = false;
    protected $fillable = ['curso_id', 'periodo_id', 'docente_id', 'nombre', 'cupo_maximo', 'estado'];
    protected $appends = ['display_label'];

    public function getDisplayLabelAttribute(): string
    {
        return sprintf('%s · %s', $this->nombre, $this->curso?->nombre ?? 'Curso');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id', 'id_periodo');
    }
    public function curso(): BelongsTo
    {
        return $this->belongsTo(Curso::class, 'curso_id', 'id_curso');
    }
    public function docente(): BelongsTo
    {
        return $this->belongsTo(Docente::class, 'docente_id', 'id_persona');
    }
    public function horarios(): HasMany
    {
        return $this->hasMany(Horario::class, 'seccion_id', 'id_seccion');
    }
    public function matriculas(): HasMany
    {
        return $this->hasMany(Matricula::class, 'seccion_id', 'id_seccion');
    }
    public function evaluaciones(): HasMany
    {
        return $this->hasMany(Evaluacion::class, 'seccion_id', 'id_seccion');
    }

    public function notas(): HasMany
    {
        return $this->hasMany(Nota::class, 'seccion_id', 'id_seccion');
    }

    public function sesiones(): HasMany
    {
        return $this->hasMany(SesionClase::class, 'seccion_id', 'id_seccion');
    }
}
