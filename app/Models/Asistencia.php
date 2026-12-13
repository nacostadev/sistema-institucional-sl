<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Asistencia extends Model
{
    protected $table = 'asistencia';
    protected $primaryKey = 'id_asistencia';
    public $timestamps = false;
    protected $fillable = ['sesion_id', 'matricula_id', 'estado'];

    public function sesion(): BelongsTo
    {
        return $this->belongsTo(SesionClase::class, 'sesion_id', 'id_sesion');
    }

    public function matricula(): BelongsTo
    {
        return $this->belongsTo(Matricula::class, 'matricula_id', 'id_matricula');
    }
}
