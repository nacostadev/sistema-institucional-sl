<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Horario extends Model
{
    protected $table = 'horario';
    protected $primaryKey = 'id_horario';
    public $timestamps = false;
    protected $fillable = ['seccion_id', 'aula_id', 'dia_semana', 'hora_inicio', 'hora_fin', 'estado'];

    protected function casts(): array
    {
        return ['dia_semana' => 'integer'];
    }

    public function seccion(): BelongsTo
    {
        return $this->belongsTo(Seccion::class, 'seccion_id', 'id_seccion');
    }
    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class, 'aula_id', 'id_aula');
    }
}
