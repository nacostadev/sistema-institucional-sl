<?php

namespace App\Http\Requests;

use App\Models\Persona;
use App\Services\AutorizacionAcademicaService;
use App\Support\PoliticaContrasena;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

abstract class ModuleRequest extends FormRequest
{
    abstract protected function action(): string;

    public function authorize(): bool
    {
        return app(AutorizacionAcademicaService::class)->can(
            $this->user(),
            (string) $this->route('module'),
            $this->action()
        );
    }

    protected function prepareForValidation(): void
    {
        if ($this->route('module') === 'habilitaciones') {
            $this->merge(['habilitado' => $this->boolean('habilitado')]);
        }
        if ($this->route('module') === 'cargos-laborales') {
            $this->merge(['es_docente' => $this->boolean('es_docente')]);
        }
    }

    public function rules(): array
    {
        $module = (string) $this->route('module');
        $recordId = $this->route('id');
        $creating = $this->action() === 'create';

        return match ($module) {
            'programas' => [
                'nombre' => ['required', 'string', 'max:120', Rule::unique('programa', 'nombre')->ignore($recordId, 'id_programa')],
                'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'periodos' => [
                'codigo' => ['required', 'string', 'max:30', Rule::unique('periodo', 'codigo')->ignore($recordId, 'id_periodo')],
                'fecha_inicio' => ['required', 'date'], 'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
                'estado' => ['nullable', Rule::in(['planificado', 'activo', 'cerrado'])],
            ],
            'cursos' => [
                'programa_id' => ['required', 'integer', 'exists:programa,id_programa'],
                'costo_id' => ['nullable', 'integer', 'exists:costo,id_costo'],
                'nombre' => ['required', 'string', 'max:160'], 'descripcion' => ['nullable', 'string', 'max:1000'],
                'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'secciones' => [
                'curso_id' => ['required', 'integer', 'exists:curso,id_curso'], 'periodo_id' => ['required', 'integer', 'exists:periodo,id_periodo'],
                'docente_id' => ['required', 'integer', 'exists:docente,id_persona'], 'nombre' => ['required', 'string', 'max:80'],
                'cupo_maximo' => ['required', 'integer', 'between:1,200'],
                'estado' => ['nullable', Rule::in(['planificada', 'abierta', 'cerrada', 'cancelada'])],
            ],
            'aulas' => [
                'nombre' => ['required', 'string', 'max:100'], 'tipo' => ['required', Rule::in(['fisica', 'virtual'])],
                'capacidad' => ['required', 'integer', 'between:5,60'], 'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'horarios' => [
                'seccion_id' => ['required', 'integer', 'exists:seccion,id_seccion'], 'aula_id' => ['required', 'integer', 'exists:aula,id_aula'],
                'dia_semana' => ['required', 'integer', 'between:1,7'], 'hora_inicio' => ['required', 'date_format:H:i'],
                'hora_fin' => ['required', 'date_format:H:i', 'after:hora_inicio'], 'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'matriculas' => [
                'estudiante_id' => ['required', 'integer', 'exists:estudiante,id_persona'], 'seccion_id' => ['required', 'integer', 'exists:seccion,id_seccion'],
                'fecha_matricula' => ['prohibited'], 'precio_aplicado' => ['prohibited'],
                'estado' => ['nullable', Rule::in(['formalizada', 'retirada', 'anulada'])],
            ],
            'evaluaciones' => [
                'seccion_id' => ['required', 'integer', 'exists:seccion,id_seccion'], 'titulo' => ['required', 'string', 'max:160'],
                'ponderacion' => ['required', 'numeric', 'between:0.01,100'], 'fecha_evaluacion' => ['required', 'date'],
                'estado' => ['nullable', Rule::in(['activa', 'anulada'])],
            ],
            'notas' => [
                'evaluacion_id' => ['required', 'integer', 'exists:evaluacion,id_evaluacion'],
                'matricula_id' => ['required', 'integer', 'exists:matricula,id_matricula'], 'calificacion' => ['required', 'numeric', 'between:0,20'],
            ],
            'sesiones' => [
                'seccion_id' => ['required', 'integer', 'exists:seccion,id_seccion'], 'fecha' => ['required', 'date'],
                'tema' => ['required', 'string', 'max:1000'],
            ],
            'asistencias' => [
                'sesion_id' => ['required', 'integer', 'exists:sesion_clase,id_sesion'], 'matricula_id' => ['required', 'integer', 'exists:matricula,id_matricula'],
                'estado' => ['required', Rule::in(['presente', 'falta', 'tardanza', 'justificado'])],
            ],
            'docentes' => [
                'usuario_id' => ['required', 'integer', 'exists:usuario,id_usuario', $this->requireActiveRole(['DOCENTE']), $this->requirePersona('docente', Persona::EMPLEADO, $recordId)],
                'especialidad' => ['required', 'string', 'max:160'], 'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'empleados' => [
                'usuario_id' => ['required', 'integer', 'exists:usuario,id_usuario', $this->requirePersona('empleado', Persona::EMPLEADO, $recordId)],
                'cargo_id' => ['required', 'integer', Rule::exists('cargo', 'id_cargo')->where('estado', 'activo')],
                'codigo_empleado' => ['required', 'string', 'max:40', Rule::unique('empleado', 'codigo_empleado')->ignore($recordId, 'id_persona')],
                'fecha_ingreso' => ['required', 'date'], 'fecha_cese' => ['nullable', 'date', 'after_or_equal:fecha_ingreso'],
                'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'cargos-laborales' => [
                'codigo' => ['required', 'string', 'max:30', 'regex:/^[A-Z_]+$/', Rule::unique('cargo', 'codigo')->ignore($recordId, 'id_cargo')],
                'nombre' => ['required', 'string', 'max:120', Rule::unique('cargo', 'nombre')->ignore($recordId, 'id_cargo')],
                'descripcion' => ['nullable', 'string', 'max:255'], 'es_docente' => ['required', 'boolean'],
                'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'habilitaciones' => [
                'docente_id' => ['required', 'integer', 'exists:docente,id_persona'], 'curso_id' => ['required', 'integer', 'exists:curso,id_curso'],
                'habilitado' => ['required', 'boolean'],
            ],
            'estudiantes' => [
                'usuario_id' => ['required', 'integer', 'exists:usuario,id_usuario', $this->requireActiveRole(['ALUMNO', 'ESTUDIANTE']), $this->requirePersona('estudiante', Persona::ESTUDIANTE, $recordId)],
                'codigo_estudiante' => ['required', 'string', 'max:40', Rule::unique('estudiante', 'codigo_estudiante')->ignore($recordId, 'id_persona')],
                'fecha_ingreso' => ['nullable', 'date'],
                'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'costos' => [
                'nombre_concepto' => ['required', 'string', 'max:160'], 'categoria' => ['required', Rule::in(['curso', 'pension', 'tramite', 'otro'])],
                'monto' => ['required', 'numeric', 'between:0,999999.99'], 'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'cargos' => [
                'estudiante_id' => ['required', 'integer', 'exists:estudiante,id_persona'], 'periodo_id' => ['required', 'integer', 'exists:periodo,id_periodo'],
                'costo_id' => ['required', 'integer', 'exists:costo,id_costo'], 'referencia_interna' => ['required', 'string', 'max:100'],
                'monto_aplicado' => ['required', 'numeric', 'between:0.01,999999.99'], 'fecha_cargo' => ['required', 'date'],
                'fecha_vencimiento' => ['nullable', 'date', 'after_or_equal:fecha_cargo'],
                'estado' => ['nullable', Rule::in(['pendiente', 'pagado', 'anulado'])],
            ],
            'pagos' => [
                'matricula_id' => ['required', 'integer', 'exists:matricula,id_matricula'], 'cargo_id' => ['nullable', 'integer', 'exists:cargo_adicional,id_cargo'],
                'monto' => ['required', 'numeric', 'between:0.01,999999.99', 'regex:/^\d{1,6}(?:\.\d{1,2})?$/'], 'fecha_pago' => ['required', 'date'],
                'serie_comprobante' => ['required', 'string', 'max:20'], 'numero_comprobante' => ['required', 'string', 'max:30'],
                'estado' => ['nullable', Rule::in(['pendiente'])],
                // Validar y anular son acciones separadas, no campos editables.
                'motivo_anulacion' => ['prohibited'],
            ],
            'usuarios' => [
                'nombre_usuario' => ['required', 'string', 'min:3', 'max:80', Rule::unique('usuario', 'nombre_usuario')->ignore($recordId, 'id_usuario')],
                'dni' => ['required', 'string', 'regex:/^[0-9]{8,12}$/'], 'correo' => ['required', 'email:rfc', 'max:190'],
                'nombres' => ['required', 'string', 'max:120'], 'apellidos' => ['required', 'string', 'max:160'],
                'rol_id' => $creating
                    ? ['required', 'integer', Rule::exists('rol', 'id_rol')->where('estado', 'activo')]
                    : ['prohibited'],
                'telefono' => ['nullable', 'string', 'regex:/^9[0-9]{8}$/'],
                'password' => [$creating ? 'required' : 'nullable', 'confirmed', PoliticaContrasena::regla()],
                'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'roles' => [
                'codigo' => ['required', 'string', 'max:30', 'regex:/^[A-Z_]+$/', Rule::unique('rol', 'codigo')->ignore($recordId, 'id_rol')],
                'descripcion' => ['required', 'string', 'max:160'], 'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            'asignaciones-rol' => [
                // El usuario de una asignación no cambia al editar; la fecha la fija el servidor.
                'usuario_id' => $creating ? ['required', 'integer', 'exists:usuario,id_usuario'] : ['prohibited'],
                'rol_id' => ['required', 'integer', Rule::exists('rol', 'id_rol')->where('estado', 'activo')],
                'asignado_en' => ['prohibited'], 'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            ],
            default => [],
        };
    }

    /**
     * Herencia: el usuario elegido debe tener una persona del tipo correcto, que aún
     * no esté registrada en el subtipo. Al editar, la persona no puede cambiarse.
     */
    private function requirePersona(string $tablaSubtipo, string $tipoPersona, mixed $recordId): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($tablaSubtipo, $tipoPersona, $recordId): void {
            if (! is_numeric($value)) {
                return;
            }

            $persona = DB::table('usuario as u')
                ->join('persona as p', 'p.id_persona', '=', 'u.persona_id')
                ->where('u.id_usuario', (int) $value)
                ->first(['p.id_persona', 'p.tipo_persona', 'p.estado']);

            if (! $persona || $persona->estado !== 'activo') {
                $fail('El usuario no tiene una persona activa asociada.');
                return;
            }
            if ($persona->tipo_persona !== $tipoPersona) {
                $fail($tipoPersona === Persona::ESTUDIANTE
                    ? 'La persona del usuario no está registrada como estudiante.'
                    : 'La persona del usuario no está registrada como empleado.');
                return;
            }
            if ($recordId !== null) {
                if ((int) $persona->id_persona !== (int) $recordId) {
                    $fail('No se puede cambiar la persona de un registro existente.');
                }
                return;
            }
            if (DB::table($tablaSubtipo)->where('id_persona', $persona->id_persona)->exists()) {
                $fail('La persona de este usuario ya está registrada en este módulo.');
            }
        };
    }

    /** Valida en servidor que el usuario escogido tenga el perfil exigido y esté activo. */
    private function requireActiveRole(array $roles): \Closure
    {
        return static function (string $attribute, mixed $value, \Closure $fail) use ($roles): void {
            if (! is_numeric($value)) {
                return; // Las reglas required/integer ya notificarán el problema.
            }

            $isAllowed = DB::table('usuario as u')
                ->join('usuario_rol as ur', 'ur.usuario_id', '=', 'u.id_usuario')
                ->join('rol as r', 'r.id_rol', '=', 'ur.rol_id')
                ->where('u.id_usuario', (int) $value)
                ->where('u.estado', 'activo')
                ->where('ur.estado', 'activo')
                ->where('r.estado', 'activo')
                ->whereIn('r.codigo', $roles)
                ->exists();

            if (! $isAllowed) {
                $fail('Seleccione un usuario activo con el rol correspondiente.');
            }
        };
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'required_if' => 'El campo :attribute es obligatorio.',
            'prohibited' => 'No se permite ingresar el campo :attribute.',
            'string' => 'El campo :attribute debe ser texto.',
            'integer' => 'El campo :attribute debe ser un número entero.',
            'numeric' => 'El campo :attribute debe ser numérico.',
            'boolean' => 'El valor de :attribute no es válido.',
            'email' => 'Ingrese un correo electrónico válido.',
            'date' => 'Ingrese una fecha válida para :attribute.',
            'date_format' => 'El formato de :attribute no es válido.',
            'after' => 'El campo :attribute debe ser posterior a :date.',
            'after_or_equal' => 'El campo :attribute debe ser igual o posterior a :date.',
            'before' => 'El campo :attribute debe ser anterior a :date.',
            'before_or_equal' => 'El campo :attribute debe ser igual o anterior a :date.',
            'min' => 'El campo :attribute debe tener al menos :min caracteres o unidades.',
            'max' => 'El campo :attribute no debe superar :max caracteres o unidades.',
            'between' => 'El campo :attribute debe estar entre :min y :max.',
            'confirmed' => 'La confirmación de :attribute no coincide.',
            'exists' => 'La opción seleccionada para :attribute ya no está disponible.',
            'unique' => 'El valor de :attribute ya está registrado.',
            'in' => 'Seleccione una opción válida para :attribute.',
            'regex' => 'El formato del campo :attribute no es válido.',
            'dni.regex' => 'El DNI debe contener entre 8 y 12 dígitos.',
            'telefono.regex' => 'El teléfono debe tener exactamente 9 dígitos y comenzar con 9.',
            'codigo.regex' => 'El código solo puede contener letras mayúsculas y guiones bajos.',
            'monto.regex' => 'Ingrese un monto válido con hasta dos decimales.',
        ] + PoliticaContrasena::mensajes();
    }

    public function attributes(): array
    {
        $module = (string) $this->route('module');
        $fields = config("modulos.items.{$module}.fields", []);

        return collect($fields)
            ->mapWithKeys(static fn (array $field): array => [$field['name'] => mb_strtolower($field['label'])])
            ->all() + [
                'password_confirmation' => 'confirmación de contraseña',
            ];
    }
}
