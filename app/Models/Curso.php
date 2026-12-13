<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Curso extends Model
{
    protected $table = 'curso';
    protected $primaryKey = 'id_curso';
    public $timestamps = false;
    protected $fillable = ['programa_id', 'costo_id', 'nombre', 'descripcion', 'estado'];

    public function programa(): BelongsTo
    {
        return $this->belongsTo(Programa::class, 'programa_id', 'id_programa');
    }
    public function costo(): BelongsTo
    {
        return $this->belongsTo(Costo::class, 'costo_id', 'id_costo');
    }
    public function secciones(): HasMany
    {
        return $this->hasMany(Seccion::class, 'curso_id', 'id_curso');
    }

    public function habilitaciones(): HasMany
    {
        return $this->hasMany(DocenteHabilitacion::class, 'curso_id', 'id_curso');
    }
}
