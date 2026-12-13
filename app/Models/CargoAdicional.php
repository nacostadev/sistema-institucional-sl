<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class CargoAdicional extends Model
{
    protected $table = 'cargo_adicional';
    protected $primaryKey = 'id_cargo';
    public $timestamps = false;

    protected $fillable = [
        'estudiante_id',
        'periodo_id',
        'costo_id',
        'referencia_interna',
        'monto_aplicado',
        'fecha_cargo',
        'fecha_vencimiento',
        'estado',
        'registrado_por',
    ];
    protected $appends = ['display_label'];

    public function getDisplayLabelAttribute(): string
    {
        return sprintf('%s · S/ %s', $this->referencia_interna, number_format((float) $this->monto_aplicado, 2));
    }

    protected function casts(): array
    {
        return [
            'monto_aplicado' => 'decimal:2',
            'fecha_cargo' => 'date',
            'fecha_vencimiento' => 'date',
        ];
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id', 'id_persona');
    }

    public function periodo(): BelongsTo
    {
        return $this->belongsTo(Periodo::class, 'periodo_id', 'id_periodo');
    }

    public function costo(): BelongsTo
    {
        return $this->belongsTo(Costo::class, 'costo_id', 'id_costo');
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(Pago::class, 'cargo_id', 'id_cargo');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por', 'id_usuario');
    }
}
