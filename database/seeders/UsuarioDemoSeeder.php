<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Aula;
use App\Models\Cargo;
use App\Models\CargoAdicional;
use App\Models\Costo;
use App\Models\Curso;
use App\Models\Docente;
use App\Models\DocenteHabilitacion;
use App\Models\Empleado;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Horario;
use App\Models\Matricula;
use App\Models\Nota;
use App\Models\Pago;
use App\Models\Periodo;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\Rol;
use App\Models\Seccion;
use App\Models\SesionClase;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Database\Seeder;

class UsuarioDemoSeeder extends Seeder
{
    public function run(): void
    {
        // usuario => [rol, DNI, correo, nombres, apellidos, tipo de persona, cargo laboral]
        $users = [
            'admin.demo' => ['ADMIN', '70000001', 'admin@sanluis.example.test', 'Alex', 'Administrador', Persona::EMPLEADO, 'SOPORTE_TI'],
            'coord.demo' => ['COORDINADOR', '70000002', 'coordinacion@sanluis.example.test', 'Camila', 'Coordinadora', Persona::EMPLEADO, 'COORDINADOR'],
            'docente.demo' => ['DOCENTE', '70000003', 'docente@sanluis.example.test', 'Daniel', 'Docente', Persona::EMPLEADO, 'DOCENTE'],
            'alumno.demo' => ['ALUMNO', '70000004', 'alumno@sanluis.example.test', 'Elena', 'Estudiante', Persona::ESTUDIANTE, null],
        ];

        foreach ($users as $username => [$roleCode, $dni, $email, $names, $surnames, $tipoPersona, $cargo]) {
            $user = User::updateOrCreate(
                ['nombre_usuario' => $username],
                ['tipo_persona' => $tipoPersona, 'dni' => $dni, 'correo' => $email, 'nombres' => $names, 'apellidos' => $surnames,
                    'telefono' => '900000000', 'password' => 'DemoSeguro2026', 'estado' => 'activo']
            );
            if ($cargo !== null) {
                Empleado::firstOrCreate(['id_persona' => $user->persona_id], [
                    'cargo_id' => Cargo::where('codigo', $cargo)->value('id_cargo'),
                    'codigo_empleado' => sprintf('EMP-%06d', $user->persona_id),
                    'fecha_ingreso' => '2026-01-05', 'estado' => 'activo',
                ]);
            }
            UsuarioRol::where('usuario_id', $user->id_usuario)->update(['estado' => 'inactivo']);
            UsuarioRol::updateOrCreate(
                ['usuario_id' => $user->id_usuario, 'rol_id' => Rol::where('codigo', $roleCode)->value('id_rol')],
                ['asignado_en' => now(), 'estado' => 'activo']
            );
        }

        $teacherUser = User::where('nombre_usuario', 'docente.demo')->firstOrFail();
        $studentUser = User::where('nombre_usuario', 'alumno.demo')->firstOrFail();
        $admin = User::where('nombre_usuario', 'admin.demo')->firstOrFail();
        $teacher = Docente::updateOrCreate(['id_persona' => $teacherUser->persona_id], ['especialidad' => 'Tecnología de la información', 'estado' => 'activo']);
        $student = Estudiante::updateOrCreate(['id_persona' => $studentUser->persona_id], ['codigo_estudiante' => 'SL-DEMO-001', 'estado' => 'activo']);
        $program = Programa::updateOrCreate(['nombre' => 'Tecnología de la Información'], ['estado' => 'activo']);
        $period = Periodo::updateOrCreate(['codigo' => 'DEMO-2026'], ['fecha_inicio' => '2026-03-01', 'fecha_fin' => '2026-12-15', 'estado' => 'activo']);
        $cost = Costo::updateOrCreate(['nombre_concepto' => 'Curso demostrativo'], ['categoria' => 'curso', 'monto' => 250, 'estado' => 'activo']);
        $course = Curso::updateOrCreate(
            ['programa_id' => $program->id_programa, 'nombre' => 'Seguridad de la Información'],
            ['costo_id' => $cost->id_costo, 'descripcion' => 'Curso de datos ficticios para pruebas locales.', 'estado' => 'activo']
        );
        DocenteHabilitacion::updateOrCreate(['docente_id' => $teacher->getKey(), 'curso_id' => $course->id_curso], ['habilitado' => true]);
        $room = Aula::updateOrCreate(['nombre' => 'Laboratorio Demo'], ['tipo' => 'fisica', 'capacidad' => 25, 'estado' => 'activo']);
        $section = Seccion::updateOrCreate(
            ['curso_id' => $course->id_curso, 'periodo_id' => $period->id_periodo, 'nombre' => 'A'],
            ['docente_id' => $teacher->getKey(), 'cupo_maximo' => 25, 'estado' => 'abierta']
        );
        Horario::updateOrCreate(
            ['seccion_id' => $section->id_seccion, 'dia_semana' => 1, 'hora_inicio' => '09:00:00'],
            ['aula_id' => $room->id_aula, 'hora_fin' => '11:00:00', 'estado' => 'activo']
        );
        $enrollment = Matricula::updateOrCreate(
            ['estudiante_id' => $student->getKey(), 'seccion_id' => $section->id_seccion],
            ['fecha_matricula' => '2026-03-02', 'precio_aplicado' => 250, 'estado' => 'formalizada', 'registrado_por' => $admin->id_usuario]
        );
        $evaluation = Evaluacion::updateOrCreate(
            ['seccion_id' => $section->id_seccion, 'titulo' => 'Evaluación diagnóstica'],
            ['ponderacion' => 20, 'fecha_evaluacion' => '2026-03-15', 'estado' => 'activa']
        );
        Nota::updateOrCreate(
            ['evaluacion_id' => $evaluation->id_evaluacion, 'matricula_id' => $enrollment->id_matricula],
            ['seccion_id' => $section->id_seccion, 'calificacion' => 16, 'registrada_por' => $teacherUser->id_usuario, 'actualizada_en' => now()]
        );
        $session = SesionClase::updateOrCreate(
            ['seccion_id' => $section->id_seccion, 'fecha' => '2026-03-08'],
            ['tema' => 'Principios de confidencialidad, integridad y disponibilidad', 'creada_por' => $teacherUser->id_usuario]
        );
        Asistencia::updateOrCreate(['sesion_id' => $session->id_sesion, 'matricula_id' => $enrollment->id_matricula], ['estado' => 'presente']);
        $charge = CargoAdicional::updateOrCreate(
            ['referencia_interna' => 'DEMO-CURSO-001'],
            ['estudiante_id' => $student->getKey(), 'periodo_id' => $period->id_periodo, 'costo_id' => $cost->id_costo,
                'monto_aplicado' => 250, 'fecha_cargo' => '2026-03-02', 'fecha_vencimiento' => '2026-03-31', 'estado' => 'pendiente', 'registrado_por' => $admin->id_usuario]
        );
        // firstOrCreate: un pago validado es inmutable, así que no se reescribe al volver a sembrar.
        Pago::firstOrCreate(
            ['serie_comprobante' => 'DEMO', 'numero_comprobante' => '000001'],
            ['matricula_id' => $enrollment->id_matricula, 'cargo_id' => null, 'monto' => 250,
                'fecha_pago' => '2026-03-05 10:00:00', 'estado' => 'validado', 'registrado_por' => $admin->id_usuario,
                'validado_por' => $admin->id_usuario, 'validado_en' => now(), 'creado_en' => now()]
        );
    }
}
