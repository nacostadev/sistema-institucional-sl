<?php

namespace Database\Seeders;

use App\Models\Rol;
use Illuminate\Database\Seeder;

class RolSeeder extends Seeder
{
    public function run(): void
    {
        foreach (
            [
            'ADMIN' => 'Administrador del sistema',
            'COORDINADOR' => 'Coordinación académica',
            'DOCENTE' => 'Personal docente',
            'ALUMNO' => 'Estudiante',
            ] as $code => $description
        ) {
            Rol::updateOrCreate(['codigo' => $code], ['descripcion' => $description, 'estado' => 'activo']);
        }
    }
}
