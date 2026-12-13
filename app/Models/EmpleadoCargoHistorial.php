<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Historial de cargos; lo alimentan los triggers de la base de datos (sólo lectura). */
class EmpleadoCargoHistorial extends Model
{
    protected $table = 'empleado_cargo_historial';
    protected $primaryKey = 'id_historial';
    public $timestamps = false;
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return ['vigente_desde' => 'datetime', 'vigente_hasta' => 'datetime'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'empleado_id', 'id_persona');
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(Cargo::class, 'cargo_id', 'id_cargo');
    }
}
