<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class SesionClase extends Model
{
    protected $table = 'sesion_clase';
    protected $primaryKey = 'id_sesion';
    public $timestamps = false;

    protected $fillable = ['seccion_id', 'fecha', 'tema', 'creada_por'];
    protected $appends = ['display_label'];

    protected function casts(): array
    {
        return ['fecha' => 'date'];
    }

    public function getDisplayLabelAttribute(): string
    {
        return sprintf('%s · %s', $this->fecha?->format('d/m/Y') ?? 'Sin fecha', $this->tema);
    }

    public function seccion(): BelongsTo
    {
        return $this->belongsTo(Seccion::class, 'seccion_id', 'id_seccion');
    }

    public function asistencias(): HasMany
    {
        return $this->hasMany(Asistencia::class, 'sesion_id', 'id_sesion');
    }
}
