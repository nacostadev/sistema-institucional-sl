<?php

use App\Models\Asistencia;
use App\Models\AuditLog;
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
use App\Models\Programa;
use App\Models\Rol;
use App\Models\Seccion;
use App\Models\SesionClase;
use App\Models\User;
use App\Models\UsuarioRol;

$active = ['activo' => 'Activo', 'inactivo' => 'Inactivo'];

return [
    'items' => [
        'programas' => [
            'model' => Programa::class, 'table' => 'programa', 'key' => 'id_programa',
            'title' => 'Programas', 'subtitle' => 'Oferta académica institucional', 'group' => 'Gestión académica', 'icon' => 'bx-grid-alt',
            'search' => ['nombre'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'nombre', 'label' => 'Nombre del programa', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'periodos' => [
            'model' => Periodo::class, 'table' => 'periodo', 'key' => 'id_periodo',
            'title' => 'Periodos', 'subtitle' => 'Calendarios lectivos y vigencia', 'group' => 'Gestión académica', 'icon' => 'bx-calendar-event',
            'search' => ['codigo'], 'delete_state' => 'cerrado',
            'fields' => [
                ['name' => 'codigo', 'label' => 'Código', 'required' => true],
                ['name' => 'fecha_inicio', 'label' => 'Fecha de inicio', 'type' => 'date', 'required' => true],
                ['name' => 'fecha_fin', 'label' => 'Fecha de fin', 'type' => 'date', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['planificado' => 'Planificado', 'activo' => 'Activo', 'cerrado' => 'Cerrado']],
            ],
        ],
        'cursos' => [
            'model' => Curso::class, 'table' => 'curso', 'key' => 'id_curso',
            'title' => 'Cursos', 'subtitle' => 'Cursos vinculados a programas y tarifas', 'group' => 'Gestión académica', 'icon' => 'bx-book-open',
            'search' => ['nombre'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'programa_id', 'label' => 'Programa', 'type' => 'relation', 'module' => 'programas', 'display' => 'nombre', 'required' => true],
                ['name' => 'costo_id', 'label' => 'Costo asociado', 'type' => 'relation', 'module' => 'costos', 'display' => 'display_label', 'picker_only' => true],
                ['name' => 'nombre', 'label' => 'Nombre del curso', 'required' => true],
                ['name' => 'descripcion', 'label' => 'Descripción', 'type' => 'textarea'],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'secciones' => [
            'model' => Seccion::class, 'table' => 'seccion', 'key' => 'id_seccion',
            'title' => 'Secciones', 'subtitle' => 'Grupos, docentes y cupos del periodo', 'group' => 'Gestión académica', 'icon' => 'bx-category',
            'search' => ['nombre'], 'delete_state' => 'cancelada',
            'fields' => [
                ['name' => 'curso_id', 'label' => 'Curso', 'type' => 'relation', 'module' => 'cursos', 'display' => 'nombre', 'required' => true],
                ['name' => 'periodo_id', 'label' => 'Periodo', 'type' => 'relation', 'module' => 'periodos', 'display' => 'codigo', 'required' => true],
                ['name' => 'docente_id', 'label' => 'Docente responsable', 'type' => 'relation', 'module' => 'docentes', 'display' => 'nombre_completo', 'required' => true],
                ['name' => 'nombre', 'label' => 'Sección', 'required' => true],
                ['name' => 'cupo_maximo', 'label' => 'Cupo máximo', 'type' => 'number', 'step' => '1', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['planificada' => 'Planificada', 'abierta' => 'Abierta', 'cerrada' => 'Cerrada', 'cancelada' => 'Cancelada']],
            ],
        ],
        'aulas' => [
            'model' => Aula::class, 'table' => 'aula', 'key' => 'id_aula',
            'title' => 'Aulas', 'subtitle' => 'Espacios físicos y virtuales', 'group' => 'Gestión académica', 'icon' => 'bx-building',
            'search' => ['nombre'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'nombre', 'label' => 'Nombre del aula', 'required' => true],
                ['name' => 'tipo', 'label' => 'Tipo', 'type' => 'select', 'options' => ['fisica' => 'Física', 'virtual' => 'Virtual'], 'required' => true],
                ['name' => 'capacidad', 'label' => 'Capacidad (5 a 60 estudiantes)', 'type' => 'number', 'step' => '1', 'min' => 5, 'max' => 60, 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'horarios' => [
            'model' => Horario::class, 'table' => 'horario', 'key' => 'id_horario',
            'title' => 'Horarios', 'subtitle' => 'Programación semanal sin cruces', 'group' => 'Gestión académica', 'icon' => 'bx-calendar',
            'search' => [], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'seccion_id', 'label' => 'Sección', 'type' => 'relation', 'module' => 'secciones', 'display' => 'display_label', 'required' => true],
                ['name' => 'aula_id', 'label' => 'Aula', 'type' => 'relation', 'module' => 'aulas', 'display' => 'nombre', 'required' => true],
                ['name' => 'dia_semana', 'label' => 'Día', 'type' => 'select', 'options' => [1 => 'Lunes', 2 => 'Martes', 3 => 'Miércoles', 4 => 'Jueves', 5 => 'Viernes', 6 => 'Sábado', 7 => 'Domingo'], 'required' => true],
                ['name' => 'hora_inicio', 'label' => 'Hora de inicio', 'type' => 'time', 'required' => true],
                ['name' => 'hora_fin', 'label' => 'Hora de fin', 'type' => 'time', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'matriculas' => [
            'model' => Matricula::class, 'table' => 'matricula', 'key' => 'id_matricula',
            'title' => 'Matrículas', 'subtitle' => 'Inscripción, cupo y precio aplicado', 'group' => 'Gestión académica', 'icon' => 'bx-clipboard',
            'search' => [], 'delete_state' => 'anulada',
            'fields' => [
                ['name' => 'estudiante_id', 'label' => 'Estudiante', 'type' => 'relation', 'module' => 'estudiantes', 'display' => 'nombre_completo', 'required' => true],
                ['name' => 'seccion_id', 'label' => 'Sección', 'type' => 'relation', 'module' => 'secciones', 'display' => 'display_label', 'required' => true],
                ['name' => 'fecha_matricula', 'label' => 'Fecha de matrícula (automática)', 'type' => 'date', 'readonly' => true],
                ['name' => 'precio_aplicado', 'label' => 'Precio aplicado (automático)', 'type' => 'number', 'step' => '0.01', 'readonly' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['formalizada' => 'Formalizada', 'retirada' => 'Retirada', 'anulada' => 'Anulada']],
            ],
        ],
        'evaluaciones' => [
            'model' => Evaluacion::class, 'table' => 'evaluacion', 'key' => 'id_evaluacion',
            'title' => 'Evaluaciones', 'subtitle' => 'Actividades y ponderaciones por sección', 'group' => 'Seguimiento académico', 'icon' => 'bx-edit',
            'search' => ['titulo'], 'delete_state' => 'anulada',
            'fields' => [
                ['name' => 'seccion_id', 'label' => 'Sección', 'type' => 'relation', 'module' => 'secciones', 'display' => 'display_label', 'required' => true],
                ['name' => 'titulo', 'label' => 'Título', 'required' => true],
                ['name' => 'ponderacion', 'label' => 'Ponderación (%)', 'type' => 'number', 'step' => '0.01', 'required' => true],
                ['name' => 'fecha_evaluacion', 'label' => 'Fecha', 'type' => 'date', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['activa' => 'Activa', 'anulada' => 'Anulada']],
            ],
        ],
        'notas' => [
            'model' => Nota::class, 'table' => 'nota', 'key' => 'id_nota',
            'title' => 'Calificaciones', 'subtitle' => 'Notas verificadas por matrícula y evaluación', 'group' => 'Seguimiento académico', 'icon' => 'bx-bar-chart-alt-2',
            'search' => [],
            'fields' => [
                ['name' => 'evaluacion_id', 'label' => 'Evaluación', 'type' => 'relation', 'module' => 'evaluaciones', 'display' => 'titulo', 'required' => true],
                ['name' => 'matricula_id', 'label' => 'Matrícula', 'type' => 'relation', 'module' => 'matriculas', 'display' => 'display_label', 'required' => true],
                ['name' => 'calificacion', 'label' => 'Calificación', 'type' => 'number', 'step' => '0.01', 'required' => true],
            ],
        ],
        'sesiones' => [
            'model' => SesionClase::class, 'table' => 'sesion_clase', 'key' => 'id_sesion',
            'title' => 'Sesiones de clase', 'subtitle' => 'Temas desarrollados por sección', 'group' => 'Seguimiento académico', 'icon' => 'bx-time-five',
            'search' => ['tema'],
            'fields' => [
                ['name' => 'seccion_id', 'label' => 'Sección', 'type' => 'relation', 'module' => 'secciones', 'display' => 'display_label', 'required' => true],
                ['name' => 'fecha', 'label' => 'Fecha', 'type' => 'date', 'required' => true],
                ['name' => 'tema', 'label' => 'Tema', 'type' => 'textarea', 'required' => true],
            ],
        ],
        'asistencias' => [
            'model' => Asistencia::class, 'table' => 'asistencia', 'key' => 'id_asistencia',
            'title' => 'Asistencia', 'subtitle' => 'Control por sesión y matrícula', 'group' => 'Seguimiento académico', 'icon' => 'bx-check-square',
            'search' => [],
            'fields' => [
                ['name' => 'sesion_id', 'label' => 'Sesión', 'type' => 'relation', 'module' => 'sesiones', 'display' => 'display_label', 'required' => true],
                ['name' => 'matricula_id', 'label' => 'Matrícula', 'type' => 'relation', 'module' => 'matriculas', 'display' => 'display_label', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['presente' => 'Presente', 'falta' => 'Falta', 'tardanza' => 'Tardanza', 'justificado' => 'Justificado'], 'required' => true],
            ],
        ],
        'empleados' => [
            'model' => Empleado::class, 'table' => 'empleado', 'key' => 'id_persona',
            'title' => 'Empleados', 'subtitle' => 'Personal de la institución y su cargo', 'group' => 'Comunidad', 'icon' => 'bx-id-card',
            'search' => ['codigo_empleado'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'usuario_id', 'label' => 'Usuario', 'type' => 'relation', 'module' => 'usuarios', 'display' => 'nombre_usuario', 'required' => true, 'picker_only' => true],
                ['name' => 'cargo_id', 'label' => 'Cargo', 'type' => 'relation', 'module' => 'cargos-laborales', 'display' => 'nombre', 'required' => true, 'picker_only' => true],
                ['name' => 'codigo_empleado', 'label' => 'Código de empleado', 'required' => true],
                ['name' => 'fecha_ingreso', 'label' => 'Fecha de ingreso', 'type' => 'date', 'required' => true],
                ['name' => 'fecha_cese', 'label' => 'Fecha de cese', 'type' => 'date'],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'docentes' => [
            'model' => Docente::class, 'table' => 'docente', 'key' => 'id_persona',
            'title' => 'Docentes', 'subtitle' => 'Empleados con cargo docente y su especialidad', 'group' => 'Comunidad', 'icon' => 'bx-user-voice',
            'search' => ['especialidad'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'usuario_id', 'label' => 'Usuario', 'type' => 'relation', 'module' => 'usuarios', 'display' => 'nombre_usuario', 'required' => true, 'picker_only' => true],
                ['name' => 'especialidad', 'label' => 'Especialidad', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'habilitaciones' => [
            'model' => DocenteHabilitacion::class, 'table' => 'docente_habilitacion', 'key' => 'id_habilitacion',
            'title' => 'Habilitaciones docentes', 'subtitle' => 'Cursos autorizados por docente', 'group' => 'Comunidad', 'icon' => 'bx-badge-check',
            'search' => [],
            'fields' => [
                ['name' => 'docente_id', 'label' => 'Docente', 'type' => 'relation', 'module' => 'docentes', 'display' => 'nombre_completo', 'required' => true],
                ['name' => 'curso_id', 'label' => 'Curso', 'type' => 'relation', 'module' => 'cursos', 'display' => 'nombre', 'required' => true],
                ['name' => 'habilitado', 'label' => 'Habilitado', 'type' => 'checkbox'],
            ],
        ],
        'estudiantes' => [
            'model' => Estudiante::class, 'table' => 'estudiante', 'key' => 'id_persona',
            'title' => 'Estudiantes', 'subtitle' => 'Registro académico del alumnado', 'group' => 'Comunidad', 'icon' => 'bx-group',
            'search' => ['codigo_estudiante'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'usuario_id', 'label' => 'Usuario', 'type' => 'relation', 'module' => 'usuarios', 'display' => 'nombre_usuario', 'required' => true, 'picker_only' => true],
                ['name' => 'codigo_estudiante', 'label' => 'Código de estudiante', 'required' => true],
                ['name' => 'fecha_ingreso', 'label' => 'Fecha de ingreso', 'type' => 'date'],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'costos' => [
            'model' => Costo::class, 'table' => 'costo', 'key' => 'id_costo',
            'title' => 'Costos', 'subtitle' => 'Tarifas y conceptos institucionales', 'group' => 'Finanzas', 'icon' => 'bx-purchase-tag',
            'search' => ['nombre_concepto'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'nombre_concepto', 'label' => 'Concepto', 'required' => true],
                ['name' => 'categoria', 'label' => 'Categoría', 'type' => 'select', 'options' => ['curso' => 'Curso', 'pension' => 'Pensión', 'tramite' => 'Trámite', 'otro' => 'Otro'], 'required' => true],
                ['name' => 'monto', 'label' => 'Monto', 'type' => 'number', 'step' => '0.01', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'cargos' => [
            'model' => CargoAdicional::class, 'table' => 'cargo_adicional', 'key' => 'id_cargo',
            'title' => 'Cargos económicos', 'subtitle' => 'Obligaciones económicas por estudiante', 'group' => 'Finanzas', 'icon' => 'bx-receipt',
            'search' => ['referencia_interna'], 'delete_state' => 'anulado',
            'fields' => [
                ['name' => 'estudiante_id', 'label' => 'Estudiante', 'type' => 'relation', 'module' => 'estudiantes', 'display' => 'nombre_completo', 'required' => true],
                ['name' => 'periodo_id', 'label' => 'Periodo', 'type' => 'relation', 'module' => 'periodos', 'display' => 'codigo', 'required' => true],
                ['name' => 'costo_id', 'label' => 'Concepto', 'type' => 'relation', 'module' => 'costos', 'display' => 'display_label', 'required' => true],
                ['name' => 'referencia_interna', 'label' => 'Referencia', 'required' => true],
                ['name' => 'monto_aplicado', 'label' => 'Monto', 'type' => 'number', 'step' => '0.01', 'required' => true],
                ['name' => 'fecha_cargo', 'label' => 'Fecha de cargo', 'type' => 'date', 'required' => true],
                ['name' => 'fecha_vencimiento', 'label' => 'Vencimiento', 'type' => 'date'],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['pendiente' => 'Pendiente', 'pagado' => 'Pagado', 'anulado' => 'Anulado']],
            ],
        ],
        'pagos' => [
            'model' => Pago::class, 'table' => 'pago', 'key' => 'id_pago',
            'title' => 'Pagos', 'subtitle' => 'Registro, validación y anulación', 'group' => 'Finanzas', 'icon' => 'bx-wallet',
            'search' => ['referencia_pago', 'serie_comprobante', 'numero_comprobante'],
            'fields' => [
                ['name' => 'matricula_id', 'label' => 'Matrícula', 'type' => 'relation', 'module' => 'matriculas', 'display' => 'display_label', 'required' => true],
                ['name' => 'cargo_id', 'label' => 'Cargo', 'type' => 'relation', 'module' => 'cargos', 'display' => 'display_label'],
                ['name' => 'monto', 'label' => 'Monto', 'type' => 'number', 'step' => '0.01', 'required' => true],
                ['name' => 'fecha_pago', 'label' => 'Fecha de pago', 'type' => 'datetime-local', 'required' => true],
                ['name' => 'serie_comprobante', 'label' => 'Serie', 'required' => true, 'table_label' => 'Comprobante', 'table_join' => 'numero_comprobante'],
                ['name' => 'numero_comprobante', 'label' => 'Número', 'required' => true, 'hide_table' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => ['pendiente' => 'Pendiente', 'validado' => 'Validado', 'rechazado' => 'Rechazado', 'anulado' => 'Anulado']],
                ['name' => 'motivo_anulacion', 'label' => 'Motivo de anulación', 'type' => 'textarea', 'hide_table' => true],
            ],
        ],
        'usuarios' => [
            'model' => User::class, 'table' => 'usuario', 'key' => 'id_usuario',
            'title' => 'Usuarios', 'subtitle' => 'Identidades y acceso al sistema', 'group' => 'Administración', 'icon' => 'bx-user',
            'search' => ['nombre_usuario'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'nombre_usuario', 'label' => 'Usuario', 'required' => true],
                ['name' => 'dni', 'label' => 'DNI', 'required' => true, 'sensitive' => true],
                ['name' => 'correo', 'label' => 'Correo', 'type' => 'email', 'required' => true, 'sensitive' => true],
                ['name' => 'nombres', 'label' => 'Nombres', 'required' => true, 'sensitive' => true],
                ['name' => 'apellidos', 'label' => 'Apellidos', 'required' => true, 'sensitive' => true],
                ['name' => 'rol_id', 'label' => 'Rol inicial del usuario', 'type' => 'relation', 'module' => 'roles', 'display' => 'nombre_rol', 'required' => true, 'hide_table' => true,
                    'hint' => 'Para cambiarlo más adelante use el enlace «Cambiar» de la columna Rol.'],
                ['name' => 'telefono', 'label' => 'Teléfono', 'type' => 'tel', 'maxlength' => 9, 'pattern' => '9[0-9]{8}', 'inputmode' => 'numeric', 'sensitive' => true],
                ['name' => 'password', 'label' => 'Contraseña', 'type' => 'password', 'hide_table' => true, 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'cargos-laborales' => [
            'model' => Cargo::class, 'table' => 'cargo', 'key' => 'id_cargo',
            'title' => 'Cargos laborales', 'subtitle' => 'Puestos que puede ocupar un empleado', 'group' => 'Administración', 'icon' => 'bx-briefcase',
            'search' => ['codigo', 'nombre'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'codigo', 'label' => 'Código', 'required' => true],
                ['name' => 'nombre', 'label' => 'Nombre del cargo', 'required' => true],
                ['name' => 'descripcion', 'label' => 'Descripción', 'type' => 'textarea'],
                ['name' => 'es_docente', 'label' => 'Permite registrar como docente', 'type' => 'checkbox'],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'roles' => [
            'model' => Rol::class, 'table' => 'rol', 'key' => 'id_rol',
            'title' => 'Roles', 'subtitle' => 'Perfiles de acceso institucional', 'group' => 'Administración', 'icon' => 'bx-shield-quarter',
            'search' => ['codigo', 'descripcion'], 'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'codigo', 'label' => 'Código', 'required' => true],
                ['name' => 'descripcion', 'label' => 'Descripción', 'type' => 'textarea', 'required' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'asignaciones-rol' => [
            'model' => UsuarioRol::class, 'table' => 'usuario_rol', 'key' => 'id_usuario_rol',
            'title' => 'Asignaciones de rol', 'subtitle' => 'Un rol activo por usuario', 'group' => 'Administración', 'icon' => 'bx-user-check',
            'search' => [], 'search_relations' => ['usuario' => 'nombre_usuario', 'rol' => 'codigo'], 'search_placeholder' => 'Buscar por usuario o rol',
            'delete_state' => 'inactivo',
            'fields' => [
                ['name' => 'usuario_id', 'label' => 'Usuario', 'type' => 'relation', 'module' => 'usuarios', 'display' => 'etiqueta_usuario', 'required' => true, 'create_only' => true,
                    'hint' => 'Si el usuario ya tiene un rol activo, ese rol se inactivará y quedará el nuevo.'],
                ['name' => 'rol_id', 'label' => 'Rol', 'type' => 'relation', 'module' => 'roles', 'display' => 'nombre_rol', 'required' => true],
                ['name' => 'asignado_en', 'label' => 'Asignado en', 'type' => 'datetime-local', 'readonly' => true],
                ['name' => 'estado', 'label' => 'Estado', 'type' => 'select', 'options' => $active],
            ],
        ],
        'auditoria' => [
            'model' => AuditLog::class, 'table' => 'audit_logs', 'key' => 'id_log',
            'title' => 'Auditoría', 'subtitle' => 'Eventos críticos de sólo lectura', 'group' => 'Administración', 'icon' => 'bx-history',
            'search' => ['tabla', 'accion', 'ip_origen'],
            'fields' => [
                ['name' => 'creado_en', 'label' => 'Fecha', 'type' => 'datetime', 'readonly' => true],
                ['name' => 'actor_usuario_id', 'label' => 'Actor', 'type' => 'relation', 'module' => 'usuarios', 'display' => 'nombre_usuario', 'readonly' => true],
                ['name' => 'tabla', 'label' => 'Recurso', 'readonly' => true],
                ['name' => 'registro_id', 'label' => 'Registro', 'readonly' => true],
                ['name' => 'accion', 'label' => 'Acción', 'readonly' => true],
                ['name' => 'ip_origen', 'label' => 'IP', 'readonly' => true],
                ['name' => 'valores_anteriores', 'label' => 'Antes', 'readonly' => true],
                ['name' => 'valores_nuevos', 'label' => 'Después', 'readonly' => true],
            ],
        ],
    ],

    'permissions' => [
        'ADMIN' => ['*' => ['view', 'create', 'update', 'delete'], 'pagos' => ['view', 'create', 'update', 'validar', 'anular'], 'auditoria' => ['view']],
        'ADMINISTRADOR' => ['*' => ['view', 'create', 'update', 'delete'], 'pagos' => ['view', 'create', 'update', 'validar', 'anular'], 'auditoria' => ['view']],
        'COORDINADOR' => [
            'programas' => ['view', 'create', 'update', 'delete'], 'periodos' => ['view', 'create', 'update', 'delete'],
            'cursos' => ['view', 'create', 'update', 'delete'], 'secciones' => ['view', 'create', 'update', 'delete'],
            'aulas' => ['view', 'create', 'update', 'delete'], 'horarios' => ['view', 'create', 'update', 'delete'],
            'matriculas' => ['view', 'create', 'update', 'delete'], 'evaluaciones' => ['view'], 'notas' => ['view'],
            'sesiones' => ['view'], 'asistencias' => ['view'], 'docentes' => ['view', 'create', 'update', 'delete'],
            'habilitaciones' => ['view', 'create', 'update', 'delete'], 'estudiantes' => ['view', 'create', 'update', 'delete'],
            'empleados' => ['view'], 'cargos-laborales' => ['view'],
        ],
        'DOCENTE' => [
            'cursos' => ['view'], 'secciones' => ['view'], 'horarios' => ['view'], 'matriculas' => ['view'],
            'estudiantes' => ['view'], 'evaluaciones' => ['view', 'create', 'update', 'delete'],
            'notas' => ['view', 'create', 'update'], 'sesiones' => ['view', 'create', 'update'],
            'asistencias' => ['view', 'create', 'update'],
        ],
        'ALUMNO' => [
            'cursos' => ['view'], 'secciones' => ['view'], 'horarios' => ['view'], 'matriculas' => ['view'],
            'evaluaciones' => ['view'], 'notas' => ['view'], 'sesiones' => ['view'], 'asistencias' => ['view'],
        ],
        'ESTUDIANTE' => [
            'cursos' => ['view'], 'secciones' => ['view'], 'horarios' => ['view'], 'matriculas' => ['view'],
            'evaluaciones' => ['view'], 'notas' => ['view'], 'sesiones' => ['view'], 'asistencias' => ['view'],
        ],
    ],
];
