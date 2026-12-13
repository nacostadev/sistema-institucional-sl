<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Aula;
use App\Models\Costo;
use App\Models\Curso;
use App\Models\Docente;
use App\Models\DocenteHabilitacion;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Horario;
use App\Models\Matricula;
use App\Models\Nota;
use App\Models\Periodo;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\Rol;
use App\Models\Seccion;
use App\Models\SesionClase;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Catálogo de práctica: no borra ni modifica datos anteriores.
 * Se ejecuta por separado, NUNCA desde DatabaseSeeder.
 * Los registros se identifican por nombres/códigos LAB- y demo.lab.*.
 */
class CatalogoPracticaSanLuisSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new \RuntimeException('El catálogo de práctica solo se permite con APP_ENV=local.');
        }
        if (! config('seguridad.pii_hmac_key')) {
            throw new \RuntimeException('Falta PII_HMAC_KEY. No se cargarán usuarios de ejemplo.');
        }

        DB::transaction(function (): void {
            $roles = [];
            foreach (['DOCENTE', 'ALUMNO'] as $code) {
                $roles[$code] = Rol::query()->where('codigo', $code)
                    ->where('estado', 'activo')->firstOrFail();
            }
            $adminId = User::query()->where('nombre_usuario', 'admin.demo')->value('id_usuario');

            $programNames = [
                'LAB - Tecnología de la Información',
                'LAB - Administración de Empresas',
                'LAB - Contabilidad',
            ];
            $programs = [];
            foreach ($programNames as $name) {
                $programs[] = Programa::firstOrCreate(['nombre' => $name], ['estado' => 'activo']);
            }

            $period = Periodo::firstOrCreate(['codigo' => 'LAB-2026-II'], [
                'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2026-12-18', 'estado' => 'activo',
            ]);
            Periodo::firstOrCreate(['codigo' => 'LAB-2027-I'], [
                'fecha_inicio' => '2027-03-01', 'fecha_fin' => '2027-07-20', 'estado' => 'planificado',
            ]);

            // Cuentas ficticias. Eloquent cifra correo, DNI y nombres y calcula sus HMAC.
            $teachers = [];
            $teacherUserIds = [];
            foreach (range(1, 4) as $i) {
                $user = User::firstOrCreate(['nombre_usuario' => sprintf('demo.lab.docente%02d', $i)], [
                    'dni' => sprintf('8101%04d', $i),
                    'correo' => sprintf('lab.docente%02d@sanluis.example.test', $i),
                    'tipo_persona' => Persona::EMPLEADO,
                    'nombres' => ['Julia', 'Marco', 'Teresa', 'Luis'][$i - 1],
                    'apellidos' => ['Prueba Uno', 'Prueba Dos', 'Prueba Tres', 'Prueba Cuatro'][$i - 1],
                    'password' => 'DemoSeguro2026',
                    'estado' => 'activo',
                ]);
                UsuarioRol::firstOrCreate([
                    'usuario_id' => $user->id_usuario, 'rol_id' => $roles['DOCENTE']->id_rol,
                ], ['asignado_en' => now(), 'estado' => 'activo']);
                $teachers[] = Docente::firstOrCreate(['id_persona' => $user->persona_id], [
                    'especialidad' => 'Docencia de demostración ' . $i, 'estado' => 'activo',
                ]);
                $teacherUserIds[] = $user->id_usuario;
            }

            $students = [];
            foreach (range(1, 10) as $i) {
                $user = User::firstOrCreate(['nombre_usuario' => sprintf('demo.lab.alumno%02d', $i)], [
                    'dni' => sprintf('8102%04d', $i),
                    'correo' => sprintf('lab.alumno%02d@sanluis.example.test', $i),
                    'tipo_persona' => Persona::ESTUDIANTE,
                    'nombres' => 'Alumno',
                    'apellidos' => sprintf('Demostración %02d', $i),
                    'password' => 'DemoSeguro2026',
                    'estado' => 'activo',
                ]);
                UsuarioRol::firstOrCreate([
                    'usuario_id' => $user->id_usuario, 'rol_id' => $roles['ALUMNO']->id_rol,
                ], ['asignado_en' => now(), 'estado' => 'activo']);
                $students[] = Estudiante::firstOrCreate(['id_persona' => $user->persona_id], [
                    'codigo_estudiante' => sprintf('SL-LAB-%03d', $i), 'estado' => 'activo',
                ]);
            }

            $courses = [
                ['Fundamentos de Programación', 0, 240],
                ['Bases de Datos I', 0, 260],
                ['Redes y Comunicaciones', 0, 280],
                ['Seguridad Informática', 0, 290],
                ['Desarrollo Web', 0, 270],
                ['Sistemas Operativos', 0, 250],
                ['Gestión de Proyectos', 1, 230],
                ['Administración General', 1, 210],
                ['Contabilidad Básica', 2, 220],
                ['Costos y Presupuestos', 2, 230],
            ];

            foreach ($courses as $index => [$subject, $programIndex, $price]) {
                $num = $index + 1;
                $cost = Costo::firstOrCreate(
                    ['nombre_concepto' => 'LAB - Tarifa de ' . $subject],
                    ['categoria' => 'curso', 'monto' => $price, 'estado' => 'activo']
                );
                $course = Curso::firstOrCreate([
                    'programa_id' => $programs[$programIndex]->id_programa,
                    'nombre' => 'LAB - ' . $subject,
                ], ['costo_id' => $cost->id_costo,
                    'descripcion' => 'Material académico ficticio para pruebas locales.',
                    'estado' => 'activo']);
                $room = Aula::firstOrCreate(['nombre' => sprintf('LAB - Aula %02d', $num)], [
                    'tipo' => 'fisica', 'capacidad' => 25 + $num, 'estado' => 'activo',
                ]);
                $teacher = $teachers[$index % count($teachers)];
                DocenteHabilitacion::firstOrCreate([
                    'docente_id' => $teacher->getKey(), 'curso_id' => $course->id_curso,
                ], ['habilitado' => true]);
                $section = Seccion::firstOrCreate([
                    'curso_id' => $course->id_curso,
                    'periodo_id' => $period->id_periodo,
                    'nombre' => 'LAB-A',
                ], [
                    'docente_id' => $teacher->getKey(),
                    'cupo_maximo' => 25,
                    'estado' => 'abierta',
                ]);
                $day = 1 + ($index % 5);
                $start = $index < 5 ? '08:00:00' : '15:00:00';
                $finish = $index < 5 ? '10:00:00' : '17:00:00';
                Horario::firstOrCreate([
                    'seccion_id' => $section->id_seccion,
                    'dia_semana' => $day,
                    'hora_inicio' => $start,
                ], ['aula_id' => $room->id_aula, 'hora_fin' => $finish, 'estado' => 'activo']);

                // Primeros 5 estudiantes: una matrícula, evaluación, nota y asistencia.
                // Últimos 5: libres para crear matrículas manualmente en el navegador.
                if ($index >= 5) {
                    continue;
                }
                $enrollment = Matricula::firstOrCreate([
                    'estudiante_id' => $students[$index]->getKey(),
                    'seccion_id' => $section->id_seccion,
                ], [
                    'fecha_matricula' => now()->toDateString(),
                    'precio_aplicado' => $cost->monto,
                    'estado' => 'formalizada',
                    'registrado_por' => $adminId,
                ]);
                $evaluation = Evaluacion::firstOrCreate([
                    'seccion_id' => $section->id_seccion,
                    'titulo' => 'LAB - Prueba diagnóstica',
                ], ['ponderacion' => 20, 'fecha_evaluacion' => '2026-10-29', 'estado' => 'activa']);
                Nota::firstOrCreate([
                    'evaluacion_id' => $evaluation->id_evaluacion,
                    'matricula_id' => $enrollment->id_matricula,
                ], [
                    'seccion_id' => $section->id_seccion,
                    'calificacion' => 12 + $index,
                    'registrada_por' => $teacherUserIds[$index % count($teacherUserIds)],
                    'actualizada_en' => now(),
                ]);
                $session = SesionClase::firstOrCreate([
                    'seccion_id' => $section->id_seccion,
                    'fecha' => '2026-10-28',
                ], [
                    'tema' => 'LAB - Introducción al curso y normas de clase',
                    'creada_por' => $teacherUserIds[$index % count($teacherUserIds)],
                ]);
                Asistencia::firstOrCreate([
                    'sesion_id' => $session->id_sesion,
                    'matricula_id' => $enrollment->id_matricula,
                ], ['estado' => 'presente']);
            }
        });

        $this->command?->info('Catálogo LAB creado o conservado. No se alteraron pagos ni cargos existentes.');
    }
}
