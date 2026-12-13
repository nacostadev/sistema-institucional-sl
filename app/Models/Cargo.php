<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Puesto laboral de un empleado. No confundir con CargoAdicional (cobro) ni con Rol (permiso). */
class Cargo extends Model
{
    public const DOCENTE = 'DOCENTE';

    protected $table = 'cargo';
    protected $primaryKey = 'id_cargo';
    public $timestamps = true;
    protected $fillable = ['codigo', 'nombre', 'descripcion', 'es_docente', 'estado'];

    protected function casts(): array
    {
        return ['es_docente' => 'boolean'];
    }

    public function empleados(): HasMany
    {
        return $this->hasMany(Empleado::class, 'cargo_id', 'id_cargo');
    }

    public static function docente(): self
    {
        return static::query()->firstOrCreate(
            ['codigo' => self::DOCENTE],
            ['nombre' => 'Docente', 'descripcion' => 'Dictado de cursos', 'es_docente' => true, 'estado' => 'activo']
        );
    }
}
