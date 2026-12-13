<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Concerns\EsSubtipoDePersona;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Subtipo de empleado: personal que dicta clases. */
class Docente extends Model
{
    use EsSubtipoDePersona;

    protected $table = 'docente';
    public $timestamps = true;
    protected $fillable = ['usuario_id', 'id_persona', 'especialidad', 'estado'];

    protected static function booted(): void
    {
        // Herencia docente → empleado: el registro de empleado debe existir antes.
        static::creating(function (Docente $docente): void {
            if ($docente->id_persona) {
                Empleado::asegurarDocente((int) $docente->id_persona);
            }
        });
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'id_persona', 'id_persona');
    }

    public function secciones(): HasMany
    {
        return $this->hasMany(Seccion::class, 'docente_id', 'id_persona');
    }

    public function habilitaciones(): HasMany
    {
        return $this->hasMany(DocenteHabilitacion::class, 'docente_id', 'id_persona');
    }
}
