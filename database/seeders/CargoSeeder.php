<?php

namespace Database\Seeders;

use App\Models\Cargo;
use Illuminate\Database\Seeder;

/** Catálogo de cargos laborales (sin datos personales). Coincide con 001_instalacion_nueva.sql. */
class CargoSeeder extends Seeder
{
    public function run(): void
    {
        foreach (
            [
            'DIRECTOR' => ['Director(a)', 'Dirección general de la institución', false],
            'COORDINADOR' => ['Coordinador(a) académico', 'Coordinación de programas y secciones', false],
            'DOCENTE' => ['Docente', 'Dictado de cursos', true],
            'SECRETARIA' => ['Secretaría académica', 'Trámites y matrícula', false],
            'TESORERIA' => ['Tesorería', 'Registro y validación de pagos', false],
            'SOPORTE_TI' => ['Soporte TI', 'Administración de sistemas', false],
            ] as $codigo => [$nombre, $descripcion, $esDocente]
        ) {
            Cargo::firstOrCreate(['codigo' => $codigo], [
                'nombre' => $nombre, 'descripcion' => $descripcion, 'es_docente' => $esDocente, 'estado' => 'activo',
            ]);
        }
    }
}
