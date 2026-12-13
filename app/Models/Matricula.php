<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class Matricula extends Model
{
    protected $table = 'matricula';
    protected $primaryKey = 'id_matricula';
    public $timestamps = false;
    protected $fillable = [
        'estudiante_id',
        'seccion_id',
        'fecha_matricula',
        'precio_aplicado',
        'estado',
        'registrado_por',
    ];
    protected $appends = ['display_label'];

    public function getDisplayLabelAttribute(): string
    {
        return sprintf(
            '#%s · %s · %s',
            $this->id_matricula ?? '—',
            $this->estudiante?->nombre_completo ?: 'Estudiante',
            $this->seccion?->display_label ?: 'Sección'
        );
    }

    protected function casts(): array
    {
        return [
            'fecha_matricula' => 'datetime',
            'precio_aplicado' => 'decimal:2',
        ];
    }
    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id', 'id_persona');
    }
    public function seccion(): BelongsTo
    {
        return $this->belongsTo(Seccion::class, 'seccion_id', 'id_seccion');
    }
    public function notas(): HasMany
    {
        return $this->hasMany(Nota::class, 'matricula_id', 'id_matricula');
    }
    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'matricula_id', 'id_matricula');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por', 'id_usuario');
    }
}
