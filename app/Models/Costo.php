<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Model;

class Costo extends Model
{
    protected $table = 'costo';
    protected $primaryKey = 'id_costo';
    public $timestamps = true;
    public const CREATED_AT = null;
    public const UPDATED_AT = 'updated_at';
    protected $fillable = ['nombre_concepto', 'categoria', 'monto', 'estado', 'updated_at'];
    protected $appends = ['display_label'];

    public function getDisplayLabelAttribute(): string
    {
        return sprintf('%s · S/ %s', $this->nombre_concepto, number_format((float) $this->monto, 2));
    }

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'updated_at' => 'datetime',
        ];
    }
    public function cursos(): HasMany
    {
        return $this->hasMany(Curso::class, 'costo_id', 'id_costo');
    }
    public function cargos(): HasMany
    {
        return $this->hasMany(CargoAdicional::class, 'costo_id', 'id_costo');
    }
}
