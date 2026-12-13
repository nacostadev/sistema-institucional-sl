<?php

namespace App\Services;

use App\Models\CargoAdicional;
use App\Models\DocenteHabilitacion;
use App\Models\Curso;
use App\Models\Docente;
use App\Models\Costo;
use App\Models\Estudiante;
use App\Models\Periodo;
use App\Models\Evaluacion;
use App\Models\Horario;
use App\Models\Matricula;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\Seccion;
use App\Models\SesionClase;
use App\Models\User;
use App\Models\UsuarioRol;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReglasAcademicasService
{
    public function __construct(private readonly IdentidadService $identidad)
    {
    }

    public function validate(string $module, array &$payload, ?Model $record = null): void
    {
        match ($module) {
            'usuarios' => $this->validateUser($payload, $record),
            'asignaciones-rol' => $this->validateRoleAssignment($payload, $record),
            'periodos' => $this->validatePeriod($payload),
            'secciones' => $this->validateSection($payload, $record),
            'matriculas' => $this->validateEnrollment($payload, $record),
            'horarios' => $this->validateSchedule($payload, $record),
            'evaluaciones' => $this->validateEvaluation($payload, $record),
            'sesiones' => $this->validateSession($payload, $record),
            'notas' => $this->validateGrade($payload, $record),
            'asistencias' => $this->validateAttendance($payload, $record),
            'pagos' => $this->validatePayment($payload, $record),
            'cargos' => $this->validateCharge($payload, $record),
            default => null,
        };
    }

    private function validateUser(array &$payload, ?Model $record): void
    {
        // El correo puede compartirse entre cuentas; el DNI identifica a una sola persona.
        if (isset($payload['correo'])) {
            $payload['correo'] = $this->identidad->normalizeCorreo($payload['correo']);
        }
        if (! isset($payload['dni'])) {
            return;
        }

        $payload['dni'] = $this->identidad->normalizeDni($payload['dni']);
        $query = Persona::where('dni_hash', $this->identidad->hashDni($payload['dni']));
        if ($record?->persona_id) {
            $query->whereKeyNot($record->persona_id);
        }
        if ($query->exists()) {
            $this->fail('dni', 'Dni ya se encuentra registrado.');
        }
    }

    private function validateRoleAssignment(array $payload, ?Model $record): void
    {
        if (($payload['estado'] ?? 'activo') !== 'activo') {
            return;
        }

        $query = UsuarioRol::where('usuario_id', $payload['usuario_id'] ?? $record?->getAttribute('usuario_id'))->where('estado', 'activo');
        if ($record) {
            $query->whereKeyNot($record->getKey());
        }
        if ($query->exists()) {
            $this->fail('usuario_id', 'El usuario ya tiene un rol activo. Inactive el anterior antes de asignar otro.');
        }
    }

    private function validatePeriod(array $payload): void
    {
        if (
            ($payload['fecha_inicio'] ?? null) && ($payload['fecha_fin'] ?? null)
            && $payload['fecha_fin'] < $payload['fecha_inicio']
        ) {
            $this->fail('fecha_fin', 'La fecha final no puede ser anterior a la fecha de inicio.');
        }
    }

    private function validateSection(array $payload, ?Model $record): void
    {
        $docenteId = (int) $payload['docente_id'];
        $cursoId = (int) $payload['curso_id'];
        $periodoId = (int) $payload['periodo_id'];
        $docente = Docente::query()->find($docenteId);
        if (! $docente || $docente->estado !== 'activo') {
            $this->fail('docente_id', 'Debe seleccionar un docente activo.');
        }
        $curso = Curso::query()->find($cursoId);
        if (! $curso || $curso->estado !== 'activo') {
            $this->fail('curso_id', 'Debe seleccionar un curso activo.');
        }
        $periodo = Periodo::query()->find($periodoId);
        if (! $periodo) {
            $this->fail('periodo_id', 'El periodo académico no existe.');
        }
        if ($periodo->estado === 'cerrado' && ($payload['estado'] ?? $record?->estado) === 'abierta') {
            $this->fail('periodo_id', 'No se puede abrir una sección en un periodo cerrado.');
        }

        $enabled = DocenteHabilitacion::query()
            ->where('docente_id', $docenteId)
            ->where('curso_id', $cursoId)
            ->where('habilitado', true)
            ->exists();
        if (! $enabled) {
            $this->fail('docente_id', 'El docente no está habilitado para dictar este curso.');
        }

        if ($record) {
            $matriculados = Matricula::query()->where('seccion_id', $record->getKey());
            if ($matriculados->exists()) {
                if ((int) $record->curso_id !== $cursoId) {
                    $this->fail('curso_id', 'No se puede cambiar el curso de una sección con matrículas.');
                }
                if ((int) $record->periodo_id !== $periodoId) {
                    $this->fail('periodo_id', 'No se puede cambiar el periodo de una sección con matrículas.');
                }
            }
            $ocupados = Matricula::query()->where('seccion_id', $record->getKey())
                ->where('estado', 'formalizada')->count();
            if ((int) $payload['cupo_maximo'] < $ocupados) {
                $this->fail('cupo_maximo', 'El cupo máximo no puede ser menor que las matrículas formalizadas.');
            }
        }
    }

    private function validateEnrollment(array &$payload, ?Model $record): void
    {
        $sectionId = (int) ($payload['seccion_id'] ?? $record?->seccion_id);
        $studentId = (int) ($payload['estudiante_id'] ?? $record?->estudiante_id);
        $section = Seccion::query()->whereKey($sectionId)->lockForUpdate()->firstOrFail();
        $targetState = $payload['estado'] ?? $record?->estado ?? 'formalizada';
        $newActiveEnrollment = $targetState === 'formalizada'
            && ($record === null || $record->estado !== 'formalizada');

        if ($record) {
            if ((int) $record->estudiante_id !== $studentId) {
                $this->fail('estudiante_id', 'No se puede cambiar el estudiante de una matrícula existente.');
            }
            if ((int) $record->seccion_id !== $sectionId) {
                $this->fail('seccion_id', 'No se puede cambiar la sección de una matrícula existente.');
            }
            $payload['precio_aplicado'] = $record->precio_aplicado;
        }

        if ($newActiveEnrollment) {
            if (! in_array($section->estado, ['abierta', 'planificada'], true)) {
                $this->fail('seccion_id', 'La sección no se encuentra disponible para matrícula.');
            }
            $duplicate = Matricula::query()->where('estudiante_id', $studentId)
                ->where('seccion_id', $sectionId)->where('estado', 'formalizada');
            if ($record) {
                $duplicate->whereKeyNot($record->getKey());
            }
            if ($duplicate->exists()) {
                $this->fail('estudiante_id', 'El estudiante ya tiene una matrícula vigente en esta sección.');
            }
            $occupied = Matricula::query()->where('seccion_id', $sectionId)->where('estado', 'formalizada');
            if ($record) {
                $occupied->whereKeyNot($record->getKey());
            }
            if ($occupied->count() >= (int) $section->cupo_maximo) {
                $this->fail('seccion_id', 'La sección ya alcanzó su cupo máximo.');
            }
            $this->validatePreviousPeriodDebt($studentId, $sectionId);
        }

        if ($record === null) {
            // El precio siempre sale de la tarifa vigente, nunca del formulario.
            $curso = $section->curso;
            $costo = $curso?->costo;
            if (
                ! $curso || $curso->estado !== 'activo' || ! $costo
                || $costo->estado !== 'activo' || $costo->categoria !== 'curso'
            ) {
                $this->fail('seccion_id', 'El curso no tiene una tarifa activa válida para matricular.');
            }
            $payload['precio_aplicado'] = $costo->monto;
        }
    }

    private function validatePreviousPeriodDebt(int $studentId, int $sectionId): void
    {
        // Bloqueamos el registro del estudiante durante la transacción.
        $student = DB::table('estudiante')
        ->where('id_persona', $studentId)
        ->lockForUpdate()
        ->first();

        if (! $student || $student->estado !== 'activo') {
            $this->fail('estudiante_id', 'El estudiante debe estar activo.');
        }

        // Identificamos el periodo de la nueva matrícula.
        $startDate = DB::table('seccion as s')
        ->join('periodo as p', 'p.id_periodo', '=', 's.periodo_id')
        ->where('s.id_seccion', $sectionId)
        ->value('p.fecha_inicio');

        if (! $startDate) {
            $this->fail('seccion_id', 'No se encontró el periodo académico.');
        }

        // Sumamos exclusivamente pagos validados de matrículas.
        $enrollmentPayments = DB::table('pago')
        ->select('matricula_id')
        ->selectRaw('SUM(monto) AS abonado')
        ->where('estado', 'validado')
        ->whereNull('cargo_id')
        ->groupBy('matricula_id');

        // Buscamos matrículas formalizadas con saldo anterior pendiente.
        $unpaidEnrollment = DB::table('matricula as m')
        ->join('seccion as s', 's.id_seccion', '=', 'm.seccion_id')
        ->join('periodo as p', 'p.id_periodo', '=', 's.periodo_id')
        ->leftJoinSub(
            $enrollmentPayments,
            'ab',
            'ab.matricula_id',
            '=',
            'm.id_matricula'
        )
        ->where('m.estudiante_id', $studentId)
        ->where('m.estado', 'formalizada')
        ->where('p.fecha_inicio', '<', $startDate)
        ->whereRaw('m.precio_aplicado > COALESCE(ab.abonado, 0)')
        ->exists();

        // Sumamos pagos validados de cargos adicionales por separado.
        $chargePayments = DB::table('pago')
        ->select('cargo_id')
        ->selectRaw('SUM(monto) AS abonado')
        ->where('estado', 'validado')
        ->whereNotNull('cargo_id')
        ->groupBy('cargo_id');

        // Buscamos cargos anteriores que todavía tengan saldo.
        $unpaidCharge = DB::table('cargo_adicional as ca')
        ->join('periodo as p', 'p.id_periodo', '=', 'ca.periodo_id')
        ->leftJoinSub(
            $chargePayments,
            'ab',
            'ab.cargo_id',
            '=',
            'ca.id_cargo'
        )
        ->where('ca.estudiante_id', $studentId)
        ->where('ca.estado', '<>', 'anulado')
        ->where('p.fecha_inicio', '<', $startDate)
        ->whereRaw('ca.monto_aplicado > COALESCE(ab.abonado, 0)')
        ->exists();

        if ($unpaidEnrollment || $unpaidCharge) {
            $this->fail(
                'estudiante_id',
                'El estudiante tiene deudas pendientes de periodos anteriores.'
            );
        }
    }
    /** Evita cruces solo cuando los calendarios académicos se superponen. */
    private function validateSchedule(array $payload, ?Model $record): void
    {
        if (($payload['hora_inicio'] ?? '') >= ($payload['hora_fin'] ?? '')) {
            $this->fail('hora_fin', 'La hora final debe ser posterior a la hora de inicio.');
        }

        // La duración institucional propuesta es entre 60 y 300 minutos.
        // Se valida en el servidor, incluso si se altera manualmente el formulario HTML.
        $inicio = substr((string) $payload['hora_inicio'], 0, 5);
        $fin = substr((string) $payload['hora_fin'], 0, 5);
        if (
            ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $inicio)
            || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $fin)
        ) {
            $this->fail('hora_inicio', 'Ingrese horas válidas en formato HH:MM.');
        }
        [$hi, $mi] = array_map('intval', explode(':', $inicio));
        [$hf, $mf] = array_map('intval', explode(':', $fin));
        $duracion = ($hf * 60 + $mf) - ($hi * 60 + $mi);
        if ($duracion < 60 || $duracion > 300) {
            $this->fail('hora_fin', 'La duración de una clase debe ser de 1 a 5 horas.');
        }

        $section = Seccion::query()->findOrFail($payload['seccion_id']);
        // Desactivar un horario no debe fallar por conflictos anteriores.
        $targetState = $payload['estado'] ?? $record?->estado ?? 'activo';
        if ($targetState !== 'activo') {
            return;
        }
        $aula = \App\Models\Aula::query()->findOrFail($payload['aula_id']);
        if ($aula->estado !== 'activo') {
            $this->fail('aula_id', 'Debe elegir un aula activa.');
        }
        if ((int) $aula->capacidad < (int) $section->cupo_maximo) {
            $this->fail('aula_id', 'La capacidad del aula es menor que el cupo de la sección.');
        }
        if (! in_array($section->estado, ['abierta', 'planificada'], true)) {
            $this->fail('seccion_id', 'No puede activar horarios para una sección cerrada o cancelada.');
        }

        $periodo = Periodo::query()->findOrFail($section->periodo_id);
        $periodosCoincidentes = Periodo::query()
            ->whereDate('fecha_inicio', '<=', $periodo->fecha_fin->toDateString())
            ->whereDate('fecha_fin', '>=', $periodo->fecha_inicio->toDateString())
            ->pluck('id_periodo');

        $overlaps = static function ($query) use ($payload, $record): void {
            $query->where('dia_semana', $payload['dia_semana'])
                ->where('estado', 'activo')
                ->where('hora_inicio', '<', $payload['hora_fin'])
                ->where('hora_fin', '>', $payload['hora_inicio']);
            if ($record) {
                $query->whereKeyNot($record->getKey());
            }
        };

        $roomConflict = Horario::query()
            ->where('aula_id', $payload['aula_id'])
            ->where($overlaps)
            ->whereHas('seccion', fn ($q) => $q->whereIn('periodo_id', $periodosCoincidentes))
            ->exists();
        if ($roomConflict) {
            $this->fail('aula_id', 'El aula ya está ocupada en ese horario y periodo académico.');
        }

        $teacherConflict = Horario::query()
            ->whereHas('seccion', fn ($q) => $q
                ->where('docente_id', $section->docente_id)
                ->whereIn('periodo_id', $periodosCoincidentes))
            ->where($overlaps)
            ->exists();
        if ($teacherConflict) {
            $this->fail('hora_inicio', 'El docente ya tiene otra clase en ese horario y periodo académico.');
        }
    }

    private function validateEvaluation(array $payload, ?Model $record): void
    {
        $seccion = Seccion::query()->findOrFail($payload['seccion_id']);
        $periodo = Periodo::query()->findOrFail($seccion->periodo_id);
        $fecha = substr((string) $payload['fecha_evaluacion'], 0, 10);
        if ($fecha < $periodo->fecha_inicio->toDateString() || $fecha > $periodo->fecha_fin->toDateString()) {
            $this->fail('fecha_evaluacion', 'La evaluación debe estar dentro de las fechas del periodo.');
        }
        if (
            $record && (int) $record->seccion_id !== (int) $payload['seccion_id']
            && \App\Models\Nota::query()->where('evaluacion_id', $record->getKey())->exists()
        ) {
            $this->fail('seccion_id', 'No se puede mover una evaluación a otra sección cuando ya tiene notas.');
        }
        if (($payload['estado'] ?? 'activa') !== 'activa') {
            return;
        }

        $query = Evaluacion::where('seccion_id', $payload['seccion_id'])->where('estado', 'activa');
        if ($record) {
            $query->whereKeyNot($record->getKey());
        }
        $total = (float) $query->sum('ponderacion') + (float) $payload['ponderacion'];
        if ($total > 100) {
            $this->fail('ponderacion', "La suma de ponderaciones activas sería {$total}%. No puede superar 100%.");
        }
    }

    private function validateGrade(array &$payload, ?Model $record): void
    {
        $evaluation = Evaluacion::findOrFail($payload['evaluacion_id']);
        $enrollment = Matricula::findOrFail($payload['matricula_id']);

        if ($evaluation->seccion_id !== $enrollment->seccion_id) {
            $this->fail('matricula_id', 'La matrícula y la evaluación pertenecen a secciones diferentes.');
        }
        if ($evaluation->estado !== 'activa' || $enrollment->estado !== 'formalizada') {
            $this->fail('evaluacion_id', 'La evaluación y la matrícula deben estar activas.');
        }

        $query = DB::table('nota')
            ->where('evaluacion_id', $evaluation->id_evaluacion)
            ->where('matricula_id', $enrollment->id_matricula);
        if ($record) {
            $query->where('id_nota', '<>', $record->getKey());
        }
        if ($query->exists()) {
            $this->fail('matricula_id', 'Ya existe una nota para esta matrícula y evaluación.');
        }

        $payload['seccion_id'] = $evaluation->seccion_id;
        $payload['actualizada_en'] = now();
    }

    private function validateSession(array $payload, ?Model $record): void
    {
        $seccion = Seccion::query()->findOrFail($payload['seccion_id']);
        $periodo = Periodo::query()->findOrFail($seccion->periodo_id);
        $fecha = substr((string) $payload['fecha'], 0, 10);
        if ($fecha < $periodo->fecha_inicio->toDateString() || $fecha > $periodo->fecha_fin->toDateString()) {
            $this->fail('fecha', 'La sesión debe ocurrir dentro del periodo académico.');
        }
        if (
            $record && ((int) $record->seccion_id !== (int) $payload['seccion_id']
            || substr((string) $record->getRawOriginal('fecha'), 0, 10) !== $fecha)
            && \App\Models\Asistencia::query()->where('sesion_id', $record->getKey())->exists()
        ) {
            $this->fail('fecha', 'No puede mover una sesión que ya tiene asistencias.');
        }
    }

    private function validateAttendance(array $payload, ?Model $record): void
    {
        $session = SesionClase::findOrFail($payload['sesion_id']);
        $enrollment = Matricula::findOrFail($payload['matricula_id']);
        if ((int) $session->seccion_id !== (int) $enrollment->seccion_id) {
            $this->fail('matricula_id', 'La matrícula no pertenece a la sección de esta sesión.');
        }
        if ($enrollment->estado !== 'formalizada') {
            $this->fail('matricula_id', 'Solo puede registrarse asistencia de matrículas formalizadas.');
        }
        if (
            substr((string) $enrollment->getRawOriginal('fecha_matricula'), 0, 10)
            > substr((string) $session->getRawOriginal('fecha'), 0, 10)
        ) {
            $this->fail('sesion_id', 'No se puede registrar asistencia anterior a la matrícula del alumno.');
        }

        $query = DB::table('asistencia')
            ->where('sesion_id', $session->id_sesion)
            ->where('matricula_id', $enrollment->id_matricula);
        if ($record) {
            $query->where('id_asistencia', '<>', $record->getKey());
        }
        if ($query->exists()) {
            $this->fail('matricula_id', 'La asistencia de esta matrícula ya fue registrada.');
        }
    }

    /** Una obligación adicional pagada conserva sus datos y nunca se anula con abonos validados. */
    private function validateCharge(array $payload, ?Model $record): void
    {
        $studentId = (int) $payload['estudiante_id'];
        $student = Estudiante::query()->find($studentId);
        if (! $student || $student->estado !== 'activo') {
            $this->fail('estudiante_id', 'Debe seleccionar un estudiante activo.');
        }
        if (! Periodo::query()->whereKey($payload['periodo_id'])->exists()) {
            $this->fail('periodo_id', 'Debe seleccionar un periodo válido.');
        }
        $cost = Costo::query()->find($payload['costo_id']);
        if (! $cost || ($record === null && $cost->estado !== 'activo')) {
            $this->fail('costo_id', 'Debe seleccionar una tarifa activa.');
        }

        $targetState = $payload['estado'] ?? $record?->estado ?? 'pendiente';
        if ($record && $record->estado === 'anulado') {
            $this->fail('estado', 'No puede reactivar ni editar un cargo anulado.');
        }

        $paid = $record
            ? Pago::query()->where('cargo_id', $record->getKey())->where('estado', 'validado')->sum('monto')
            : 0;
        $paidCents = (int) round(((float) $paid) * 100);
        $amountCents = (int) round(((float) $payload['monto_aplicado']) * 100);
        if ($record && $paidCents > 0) {
            foreach (['estudiante_id', 'periodo_id', 'costo_id', 'referencia_interna', 'monto_aplicado', 'fecha_cargo'] as $column) {
                $previous = $record->{$column};
                $incoming = $payload[$column];
                if ($column === 'monto_aplicado') {
                    $changed = $amountCents !== (int) round(((float) $previous) * 100);
                } elseif ($column === 'fecha_cargo') {
                    $changed = substr((string) $incoming, 0, 10) !== substr((string) $record->getRawOriginal($column), 0, 10);
                } else {
                    $changed = (string) $incoming !== (string) $previous;
                }
                if ($changed) {
                    $this->fail($column, 'No se puede modificar una obligación con pagos validados.');
                }
            }
        }
        if ($amountCents < $paidCents) {
            $this->fail('monto_aplicado', 'El monto del cargo no puede ser inferior a sus pagos validados.');
        }
        if ($targetState === 'pagado' && $paidCents < $amountCents) {
            $this->fail('estado', 'No puede marcar el cargo como pagado sin suficientes pagos validados.');
        }
        if ($targetState === 'anulado' && $paidCents > 0) {
            $this->fail('estado', 'Debe anular primero los pagos validados antes de anular este cargo.');
        }
    }

    public function validateCancellation(string $module, Model $record): void
    {
        if (
            $module === 'cargos' && Pago::query()->where('cargo_id', $record->getKey())
            ->where('estado', 'validado')->exists()
        ) {
            $this->fail('estado', 'El cargo tiene pagos validados. Anule los pagos antes de anular el cargo.');
        }
        if (
            $module === 'matriculas' && Pago::query()->where('matricula_id', $record->getKey())
            ->where('estado', 'validado')->exists()
        ) {
            $this->fail('estado', 'La matrícula tiene pagos validados. Anule los pagos formalmente antes de anular la matrícula.');
        }
        if (
            $module === 'secciones' && Matricula::query()->where('seccion_id', $record->getKey())
            ->where('estado', 'formalizada')->exists()
        ) {
            $this->fail('estado', 'La sección tiene matrículas formalizadas y no puede cancelarse.');
        }
    }

    private function validatePayment(array $payload, ?Model $record): void
    {
        app(FlujoPagosService::class)->validarRegistro($payload, $record);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
