<?php

namespace Database\Seeders;

use App\Models\Asistencia;
use App\Models\Aula;
use App\Models\CargoAdicional;
use App\Models\Costo;
use App\Models\Curso;
use App\Models\Docente;
use App\Models\DocenteHabilitacion;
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
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Conjunto FICTICIO para uso local. No borra ni actualiza registros existentes.
 * Las cuentas usan un dominio no enrutable (.example.test).
 * Solo ejecutar después del respaldo, la auditoría y las pruebas completas.
 */
class CatalogoInstitucionalRealistaSeeder extends Seeder
{
    private const PASSWORD = 'AulaSeguraLocal2026!';

    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('La carga de registros ficticios solo está disponible en APP_ENV=local.');
        }
        if (! config('seguridad.pii_hmac_key')) {
            throw new RuntimeException('Falta la configuración de cifrado PII_HMAC_KEY.');
        }
        if (DB::table('usuario')->where('nombre_usuario', 'sl.2026.est001')->exists()) {
            // La semilla es idempotente, pero no debe mezclarse a ciegas con un catálogo parcial.
            // firstOrCreate conserva los datos iniciales; no modifica credenciales ni estados.
            $this->command?->warn('Existen cuentas del catálogo. Se conservarán los valores existentes.');
        }

        DB::transaction(function (): void {
            $roles = [];
            foreach (['DOCENTE', 'ALUMNO'] as $codigo) {
                $roles[$codigo] = Rol::where('codigo', $codigo)->where('estado', 'activo')->firstOrFail();
            }
            $admin = User::where('nombre_usuario', 'admin.demo')->where('estado', 'activo')->firstOrFail();
            $adminId = (int) $admin->getKey();

            $programas = [];
            $plan = [
                'Desarrollo de Sistemas de Información' => [
                    'Algoritmos y Programación', 'Bases de Datos', 'Desarrollo de Aplicaciones Web',
                    'Administración de Servidores', 'Ciberseguridad Aplicada', 'Gestión de Proyectos de Software',
                ],
                'Administración de Empresas' => [
                    'Fundamentos de Administración', 'Gestión del Talento Humano', 'Marketing y Ventas',
                    'Logística y Abastecimiento', 'Planeamiento Estratégico', 'Gestión de Operaciones',
                ],
                'Contabilidad' => [
                    'Contabilidad General', 'Contabilidad de Costos', 'Tributación Empresarial',
                    'Auditoría Financiera', 'Presupuestos Empresariales', 'Análisis de Estados Financieros',
                ],
                'Enfermería Técnica' => [
                    'Anatomía Humana', 'Primeros Auxilios', 'Farmacología Básica',
                    'Salud Comunitaria', 'Cuidados del Adulto Mayor', 'Bioseguridad Clínica',
                ],
                'Mecatrónica Industrial' => [
                    'Electricidad Industrial', 'Electrónica Digital', 'Automatización y PLC',
                    'Neumática e Hidráulica', 'Mantenimiento Industrial', 'Instrumentación y Control',
                ],
                'Diseño Gráfico Digital' => [
                    'Fundamentos del Diseño', 'Tipografía y Composición', 'Diseño Vectorial',
                    'Edición de Imagen', 'Producción Audiovisual', 'Diseño de Interfaces',
                ],
            ];
            foreach (array_keys($plan) as $nombre) {
                $programas[] = Programa::firstOrCreate(['nombre' => $nombre], ['estado' => 'activo']);
            }
            Programa::firstOrCreate(['nombre' => 'Gestión Documental y Archivo'], ['estado' => 'inactivo']);
            Programa::firstOrCreate(['nombre' => 'Telecomunicaciones Aplicadas'], ['estado' => 'inactivo']);

            $periodos = [];
            foreach (
                [
                '2026-I' => ['2026-03-02','2026-07-17','cerrado'],
                '2026-II' => ['2026-08-03','2026-12-18','activo'],
                '2027-I' => ['2027-03-01','2027-07-16','planificado'],
                '2027-II' => ['2027-08-02','2027-12-17','planificado'],
                ] as $codigo => [$inicio,$fin,$estado]
            ) {
                $periodos[$codigo] = Periodo::firstOrCreate(['codigo' => $codigo], [
                    'fecha_inicio' => $inicio, 'fecha_fin' => $fin, 'estado' => $estado,
                ]);
                if (
                    $periodos[$codigo]->fecha_inicio->toDateString() !== $inicio
                    || $periodos[$codigo]->fecha_fin->toDateString() !== $fin
                ) {
                    throw new RuntimeException('El periodo ' . $codigo . ' ya existe con otras fechas. No se modifica.');
                }
            }

            $nombres = [
                'Claudia','Renato','Mónica','Héctor','Rosa','David','Elena','Julio','Patricia','Sergio',
                'Lucía','Martín','Carmen','Miguel','Verónica','Carlos','Daniela','Jorge','Mariana','Luis',
                'Andrea','José','Gabriela','Víctor','Fiorella','Paolo','Silvia','Raúl','Beatriz','Oscar',
            ];
            $apellidos = [
                'Salazar','Quispe','Mendoza','Flores','Rojas','Castillo','Vargas','Huamán','Paredes','Torres',
                'Soto','Campos','Medina','Chávez','Valdivia','Ramírez','Cáceres','Espinoza','Navarro','Aguilar',
            ];
            $docentes = [];
            $usuariosDocentes = [];
            for ($i = 0; $i < 14; $i++) {
                $n = $i + 1;
                $activo = $i < 12;
                $usuario = $this->usuario(
                    sprintf('sl.2026.prof%02d', $n),
                    sprintf('prof%02d@academia.example.test', $n),
                    sprintf('94%06d', 100000 + $n),
                    $nombres[$i],
                    $apellidos[$i],
                    $activo,
                    Persona::EMPLEADO
                );
                $this->asignarRol($usuario, $roles['DOCENTE']);
                $usuariosDocentes[$i] = $usuario;
                $docentes[$i] = Docente::firstOrCreate(['id_persona' => $usuario->persona_id], [
                    'especialidad' => array_keys($plan)[intdiv($i, 2) % 6], 'estado' => $activo ? 'activo' : 'inactivo',
                ]);
            }
            $estudiantes = [];
            for ($i = 0; $i < 60; $i++) {
                $n = $i + 1;
                $activo = $i < 52;
                $usuario = $this->usuario(
                    sprintf('sl.2026.est%03d', $n),
                    sprintf('est%03d@academia.example.test', $n),
                    sprintf('95%06d', 100000 + $n),
                    $nombres[$i % count($nombres)],
                    $apellidos[(($i * 7) + intdiv($i, 20)) % count($apellidos)],
                    $activo,
                    Persona::ESTUDIANTE
                );
                $this->asignarRol($usuario, $roles['ALUMNO']);
                $estudiantes[$i] = Estudiante::firstOrCreate(['id_persona' => $usuario->persona_id], [
                    'codigo_estudiante' => sprintf('2026-%04d', $n), 'estado' => $activo ? 'activo' : 'inactivo',
                ]);
            }

            $aulas = [];
            for ($i = 0; $i < 24; $i++) {
                $tipo = $i >= 18 && $i < 20 ? 'virtual' : 'fisica';
                $activo = $i < 20;
                $nombre = $tipo === 'virtual'
                    ? sprintf('Sala virtual %02d', $i - 17)
                    : sprintf('%s %02d', $i % 4 === 0 ? 'Laboratorio' : 'Aula', $i + 1);
                $aulas[$i] = Aula::firstOrCreate(['nombre' => $nombre], [
                    'tipo' => $tipo, 'capacidad' => 30 + (($i % 6) * 5), 'estado' => $activo ? 'activo' : 'inactivo',
                ]);
                if ($activo && ($aulas[$i]->estado !== 'activo' || (int) $aulas[$i]->capacidad < 24)) {
                    throw new RuntimeException('El aula ' . $nombre . ' ya existe, pero no tiene el estado/cupo esperado.');
                }
            }

            $cursos = [];
            $tarifas = [];
            $indice = 0;
            foreach (array_values($plan) as $p => $materias) {
                foreach ($materias as $j => $nombre) {
                    $activo = $indice < 32;
                    $tarifas[$indice] = Costo::firstOrCreate([
                        'nombre_concepto' => 'Tarifa de ' . $nombre,
                    ], ['categoria' => 'curso', 'monto' => 200 + ($indice % 9) * 15, 'estado' => $activo ? 'activo' : 'inactivo']);
                    $cursos[$indice] = Curso::firstOrCreate([
                        'programa_id' => $programas[$p]->getKey(), 'nombre' => $nombre,
                    ], ['costo_id' => $tarifas[$indice]->getKey(),
                        'descripcion' => 'Unidad didáctica del plan formativo de ' . $programas[$p]->nombre . '.',
                        'estado' => $activo ? 'activo' : 'inactivo']);
                    if (
                        (int) $cursos[$indice]->costo_id !== (int) $tarifas[$indice]->getKey()
                        || ($activo && $cursos[$indice]->estado !== 'activo')
                    ) {
                        throw new RuntimeException('El curso ' . $nombre . ' ya existe con tarifa/estado incompatible.');
                    }
                    $indice++;
                }
            }

            $seccionesActuales = [];
            $programasDocentes = [];
            for ($p = 0; $p < 6; $p++) {
                $programasDocentes[$p] = [$docentes[($p * 2) % 12], $docentes[(($p * 2) + 1) % 12]];
            }
            // 32 grupos del periodo activo; 12 futuros; 6 históricos cerrados.
            for ($i = 0; $i < 50; $i++) {
                $futuro = $i >= 32 && $i < 44;
                $pasado = $i >= 44;
                $cursoIndex = $i < 32 ? $i : ($futuro ? $i - 32 : $i - 44);
                $programaIndex = intdiv($cursoIndex, 6);
                $docente = $programasDocentes[$programaIndex][$cursoIndex % 2];
                $curso = $cursos[$cursoIndex];
                $periodo = $periodos[$pasado ? '2026-I' : ($futuro ? '2027-I' : '2026-II')];
                $seccion = Seccion::firstOrCreate([
                    'curso_id' => $curso->getKey(),
                    'periodo_id' => $periodo->getKey(),
                    'nombre' => $futuro ? 'B' : 'A',
                ], ['docente_id' => $docente->getKey(), 'cupo_maximo' => 24,
                    'estado' => $pasado ? 'cerrada' : ($futuro ? 'planificada' : ($i < 28 ? 'abierta' : 'cerrada')),
                ]);
                if ($i < 32) {
                    $seccionesActuales[$i] = $seccion;
                }
                $aula = $aulas[($i + intdiv($i, 20)) % 20];
                $dia = ($i % 5) + 1;
                $hora = [
                    ['08:00:00','10:00:00'], ['10:15:00','12:15:00'],
                    ['13:00:00','15:00:00'], ['15:15:00','17:15:00'],
                ][intdiv($i, 5) % 4];
                Horario::firstOrCreate([
                    'seccion_id' => $seccion->getKey(), 'dia_semana' => $dia, 'hora_inicio' => $hora[0],
                ], ['aula_id' => $aula->getKey(), 'hora_fin' => $hora[1], 'estado' => $pasado ? 'inactivo' : 'activo']);
                if ($i < 44) {
                    DocenteHabilitacion::firstOrCreate([
                        'docente_id' => $docente->getKey(), 'curso_id' => $curso->getKey(),
                    ], ['habilitado' => 1]);
                }
            }

            // Matrículas del ciclo activo, sin obligaciones previas pendientes.
            $matriculas = [];
            for ($i = 0; $i < 28; $i++) {
                $seccion = $seccionesActuales[$i];
                $matriculas[$i] = Matricula::firstOrCreate([
                    'estudiante_id' => $estudiantes[$i]->getKey(), 'seccion_id' => $seccion->getKey(),
                ], ['fecha_matricula' => '2026-08-06', 'precio_aplicado' => $tarifas[$i]->monto,
                    'estado' => 'formalizada', 'registrado_por' => $adminId]);
            }
            // Historial legítimo de retiros sin pagos asociados.
            for ($i = 0; $i < 5; $i++) {
                Matricula::firstOrCreate([
                    'estudiante_id' => $estudiantes[35 + $i]->getKey(),
                    'seccion_id' => $seccionesActuales[($i + 1) % 28]->getKey(),
                ], ['fecha_matricula' => '2026-08-11',
                    'precio_aplicado' => $tarifas[($i + 1) % 28]->monto,
                    'estado' => $i % 2 ? 'anulada' : 'retirada', 'registrado_por' => $adminId]);
            }
            // Grupos con notas y asistencias, distribuidos entre estados válidos.
            $asistencias = ['presente','presente','tardanza','falta','justificado'];
            for ($i = 0; $i < 18; $i++) {
                $seccion = $seccionesActuales[$i];
                $matricula = $matriculas[$i];
                foreach ([['Evaluación parcial',40,'2026-09-18'],['Evaluación final',60,'2026-10-23']] as $j => [$titulo,$peso,$fecha]) {
                    $evaluacion = Evaluacion::firstOrCreate([
                        'seccion_id' => $seccion->getKey(),'titulo' => $titulo,
                    ], ['ponderacion' => $peso,'fecha_evaluacion' => $fecha,'estado' => 'activa']);
                    Nota::firstOrCreate([
                        'evaluacion_id' => $evaluacion->getKey(),'matricula_id' => $matricula->getKey(),
                    ], ['seccion_id' => $seccion->getKey(),
                        'calificacion' => 10 + (($i + $j * 3) % 11),
                        'registrada_por' => $usuariosDocentes[(intdiv($i, 6) * 2 + ($i % 2)) % 12]->getKey(),
                        'actualizada_en' => '2026-10-24 09:00:00']);
                }
                $dia = ($i % 5) + 1;
                $fechaSesion = CarbonImmutable::parse('2026-10-01')->next($dia)->toDateString();
                $sesion = SesionClase::firstOrCreate([
                    'seccion_id' => $seccion->getKey(),'fecha' => $fechaSesion,
                ], ['tema' => ['Introducción y objetivos de aprendizaje',
                    'Resolución de casos aplicados', 'Práctica guiada y retroalimentación'][$i % 3],
                    'creada_por' => $usuariosDocentes[(intdiv($i, 6) * 2 + ($i % 2)) % 12]->getKey()]);
                Asistencia::firstOrCreate([
                    'sesion_id' => $sesion->getKey(),'matricula_id' => $matricula->getKey(),
                ], ['estado' => $asistencias[$i % count($asistencias)]]);
            }

            // Pagos de matrículas: validados completos, parciales y algunos pendientes.
            foreach ($matriculas as $i => $matricula) {
                $importe = (float) $matricula->precio_aplicado;
                $estado = $i % 4 === 0 ? 'validado' : ($i % 4 === 1 ? 'pendiente' : 'validado');
                $abono = $i % 4 === 0 ? $importe : round($importe * 0.50, 2);
                $this->pago($matricula, null, $abono, $estado, $adminId, sprintf('MAT%06d', $i + 1));
            }
            $tarifaTramite = Costo::firstOrCreate(['nombre_concepto' => 'Constancia de estudios'], [
                'categoria' => 'tramite','monto' => 35,'estado' => 'activo',
            ]);
            Costo::firstOrCreate(['nombre_concepto' => 'Servicio de biblioteca (periodo anterior)'], [
                'categoria' => 'otro','monto' => 25,'estado' => 'inactivo',
            ]);
            for ($i = 0; $i < 10; $i++) {
                $estado = $i < 4 ? 'pagado' : ($i < 8 ? 'pendiente' : 'anulado');
                $cargo = CargoAdicional::firstOrCreate([
                    'referencia_interna' => sprintf('CONST-2026-%04d', $i + 1),
                ], ['estudiante_id' => $estudiantes[$i]->getKey(),
                    'periodo_id' => $periodos['2026-II']->getKey(),
                    'costo_id' => $tarifaTramite->getKey(),
                    'monto_aplicado' => 35, 'fecha_cargo' => '2026-10-02',
                    'fecha_vencimiento' => '2026-11-02', 'estado' => $estado, 'registrado_por' => $adminId]);
                if ($i < 4) {
                    $this->pago($matriculas[$i], $cargo, 35, 'validado', $adminId, sprintf('CAR%06d', $i + 1));
                }
            }
        }, 3);

        $this->command?->info('Catálogo académico ficticio incorporado sin modificar ni borrar registros previos.');
        $this->command?->warn('Las cuentas sl.2026.* son ficticias y solo deben usarse en local.');
    }

    private function usuario(string $nombre, string $correo, string $dni, string $nombres, string $apellidos, bool $activo, string $tipoPersona): User
    {
        $usuario = User::firstOrCreate(['nombre_usuario' => $nombre], [
            'tipo_persona' => $tipoPersona, 'dni' => $dni,'correo' => $correo,'nombres' => $nombres,'apellidos' => $apellidos,
            'password' => self::PASSWORD,'estado' => $activo ? 'activo' : 'inactivo',
        ]);
        if ($usuario->correo !== $correo) {
            throw new RuntimeException('Colisión del usuario ' . $nombre . ' con correo distinto. No se modifica.');
        }
        return $usuario;
    }

    private function asignarRol(User $usuario, Rol $rol): void
    {
        UsuarioRol::firstOrCreate(['usuario_id' => $usuario->getKey(),'rol_id' => $rol->getKey()], [
            'asignado_en' => '2026-07-20 09:00:00','estado' => 'activo',
        ]);
    }

    private function pago(Matricula $matricula, ?CargoAdicional $cargo, float $monto, string $estado, int $actor, string $numero): void
    {
        $pago = Pago::firstOrCreate(['serie_comprobante' => 'ACA26','numero_comprobante' => $numero], [
            'matricula_id' => $matricula->getKey(),
            'cargo_id' => $cargo?->getKey(),
            'monto' => round($monto, 2), 'fecha_pago' => '2026-10-26 10:00:00',
            'estado' => $estado, 'registrado_por' => $actor,
            'validado_por' => $estado === 'validado' ? $actor : null,
            'validado_en' => $estado === 'validado' ? '2026-10-26 11:00:00' : null,
            'creado_en' => '2026-10-26 10:00:00',
        ]);
        if (
            (int) $pago->matricula_id !== (int) $matricula->getKey()
            || ($pago->cargo_id === null ? null : (int) $pago->cargo_id)
                !== ($cargo?->getKey() === null ? null : (int) $cargo->getKey())
        ) {
            throw new RuntimeException('Colisión del comprobante ' . $numero . ' con otro destino.');
        }
    }
}
