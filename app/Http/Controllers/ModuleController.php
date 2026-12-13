<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreModuleRequest;
use App\Http\Requests\UpdateModuleRequest;
use App\Models\User;
use App\Services\AutorizacionAcademicaService;
use App\Services\FlujoPagosService;
use App\Services\ReglasAcademicasService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ModuleController extends Controller
{
    public function __construct(
        private readonly AutorizacionAcademicaService $authorization,
        private readonly ReglasAcademicasService $rules,
    ) {
    }

    public function index(Request $request, string $module)
    {
        /** @var User $user */
        $user = Auth::user();
        $this->authorization->authorizeModule($user, $module, 'view');
        $definition = $this->authorization->definition($module);
        $model = $this->newModel($definition);
        $query = $this->authorization->scopedQuery($model->newQuery(), $module, $user);
        if ($module === 'usuarios') {
            $query->with(['roles', 'persona']);
        } elseif (in_array($module, ['docentes', 'estudiantes', 'empleados'], true)) {
            $query->with(['persona', 'usuario']);
        } elseif ($module === 'asignaciones-rol') {
            $query->with(['usuario.persona', 'rol']);
        }

        $term = Str::of((string) $request->query('buscar'))->trim()->limit(80, '')->toString();
        if ($term !== '' && ($definition['search'] ?? []) !== []) {
            $query->where(function (Builder $search) use ($definition, $term): void {
                foreach ($definition['search'] as $index => $field) {
                    $index === 0
                        ? $search->where($field, 'like', '%' . $term . '%')
                        : $search->orWhere($field, 'like', '%' . $term . '%');
                }
            });
        } elseif ($term !== '' && ($definition['search_relations'] ?? []) !== []) {
            // Búsqueda por columnas de tablas relacionadas (p. ej. usuario o rol de una asignación).
            $query->where(function (Builder $search) use ($definition, $term): void {
                foreach ($definition['search_relations'] as $relation => $column) {
                    $search->orWhereHas($relation, fn (Builder $related) => $related->where($column, 'like', '%' . $term . '%'));
                }
            });
        }

        $rows = $query->orderByDesc($definition['key'])->paginate(20)->withQueryString();

        return view('modules.show', [
            'module' => $module,
            'definition' => $definition,
            'title' => $this->roleTitle($definition['title'], $user),
            'subtitle' => $definition['subtitle'],
            'rows' => $rows,
            'relations' => $this->relations($definition, $user),
            'canCreate' => $this->authorization->can($user, $module, 'create'),
            'canEdit' => $this->authorization->can($user, $module, 'update'),
            'canDelete' => $module !== 'pagos' && isset($definition['delete_state']) && $this->authorization->can($user, $module, 'delete'),
            'canValidarPago' => $module === 'pagos' && $this->authorization->can($user, 'pagos', 'validar'),
            'canAnularPago' => $module === 'pagos' && $this->authorization->can($user, 'pagos', 'anular'),
            'canGestionarRoles' => $module === 'usuarios' && $this->authorization->can($user, 'asignaciones-rol', 'create'),
            'userRole' => $user->rol?->nombre_rol ?? 'Invitado',
        ]);
    }

    public function store(StoreModuleRequest $request, string $module)
    {
        $definition = $this->authorization->definition($module);
        $payload = $this->applyDefaults($request->validated(), $module, true);
        /** @var User $user */
        $user = $request->user();
        $this->authorization->authorizePayload($user, $module, $payload);

        $rolAnterior = null;
        try {
            DB::transaction(function () use ($definition, $module, &$payload, &$rolAnterior): void {
                if ($module === 'asignaciones-rol') {
                    $rolAnterior = $this->inactivarRolActivo((int) $payload['usuario_id'], $payload);
                }
                $this->rules->validate($module, $payload);
                if ($module === 'usuarios') {
                    // El rol inicial se asigna dentro de la misma transacción que el usuario.
                    $roleId = (int) $payload['rol_id'];
                    unset($payload['rol_id']); // No es columna de usuario.
                    // Herencia: la persona del usuario será estudiante o empleado según su rol inicial.
                    $roleCode = strtoupper((string) \App\Models\Rol::query()->whereKey($roleId)->value('codigo'));
                    $payload['tipo_persona'] = in_array($roleCode, ['ALUMNO', 'ESTUDIANTE'], true)
                        ? \App\Models\Persona::ESTUDIANTE
                        : \App\Models\Persona::EMPLEADO;
                    $created = $this->newModel($definition)->newQuery()->create($payload);
                    \App\Models\UsuarioRol::query()->create([
                        'usuario_id' => $created->getKey(),
                        'rol_id' => $roleId,
                        'asignado_en' => now(),
                        'estado' => 'activo',
                    ]);
                } else {
                    $this->newModel($definition)->newQuery()->create($payload);
                }
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withInput()->with('error', 'No se pudo crear el registro. Revise los datos o contacte al administrador.');
        }

        if ($module === 'asignaciones-rol') {
            return back()->with('message', $rolAnterior
                ? "Rol asignado correctamente. El rol anterior ({$rolAnterior}) quedó inactivo."
                : 'Rol asignado correctamente.');
        }

        return back()->with('message', 'Registro creado correctamente.');
    }

    public function update(UpdateModuleRequest $request, string $module, int $id)
    {
        $definition = $this->authorization->definition($module);
        $record = $this->newModel($definition)->newQuery()->where($definition['key'], $id)->firstOrFail();
        /** @var User $user */
        $user = $request->user();
        $this->authorization->authorizeRecord($user, $module, 'update', $record);
        $payload = $this->applyDefaults($request->validated(), $module, false);
        if ($module === 'usuarios' && empty($payload['password'])) {
            unset($payload['password']);
        }
        $this->authorization->authorizePayload($user, $module, $payload);

        try {
            DB::transaction(function () use ($record, $module, &$payload): void {
                if ($module === 'asignaciones-rol') {
                    $this->inactivarRolActivo((int) $record->getAttribute('usuario_id'), $payload, (int) $record->getKey());
                }
                $this->rules->validate($module, $payload, $record);
                $record->update($payload);
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            return back()->withInput()->with('error', 'No se pudo actualizar el registro. Revise los datos o contacte al administrador.');
        }

        return back()->with('message', 'Registro actualizado correctamente.');
    }

    /** Confirma un pago pendiente; autorización y saldo se verifican en el servidor. */
    public function validarPago(Request $request, int $id, FlujoPagosService $pagos)
    {
        /** @var User $actor */
        $actor = $request->user();
        $pago = \App\Models\Pago::query()->findOrFail($id);
        $this->authorization->authorizeRecord($actor, 'pagos', 'validar', $pago);
        $pagos->validar($id, $actor);

        return back()->with('message', 'Pago validado correctamente.');
    }

    /** Anulación administrativa: conserva importe, destino y comprobante. */
    public function anularPago(Request $request, int $id, FlujoPagosService $pagos)
    {
        /** @var User $actor */
        $actor = $request->user();
        $pago = \App\Models\Pago::query()->findOrFail($id);
        $this->authorization->authorizeRecord($actor, 'pagos', 'anular', $pago);
        $datos = $request->validate([
            'motivo_anulacion' => ['required', 'string', 'min:10', 'max:500'],
        ], [
            'required' => 'El campo :attribute es obligatorio.',
            'string' => 'El campo :attribute debe ser texto.',
            'min' => 'La justificación debe tener al menos :min caracteres.',
            'max' => 'La justificación no debe superar :max caracteres.',
        ], [
            'motivo_anulacion' => 'motivo de anulación',
        ]);
        $pagos->anular($id, $datos['motivo_anulacion']);

        return back()->with('message', 'Pago anulado con justificación y registro de auditoría.');
    }

    public function destroy(Request $request, string $module, int $id)
    {
        $definition = $this->authorization->definition($module);
        abort_if($module === 'pagos', 422, 'Utilice la acción de anulación formal de pagos.');
        abort_unless(isset($definition['delete_state']), 422, 'Este registro no admite eliminación o anulación directa.');
        $record = $this->newModel($definition)->newQuery()->where($definition['key'], $id)->firstOrFail();
        /** @var User $user */
        $user = $request->user();
        $this->authorization->authorizeRecord($user, $module, 'delete', $record);

        DB::transaction(function () use ($record, $module, $definition): void {
            // La acción genérica no puede saltarse las reglas de integridad académica/financiera.
            $locked = $record->newQuery()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
            $this->rules->validateCancellation($module, $locked);
            $locked->update(['estado' => $definition['delete_state']]);
        });

        return back()->with('message', 'Registro inactivado o anulado correctamente.');
    }

    private function newModel(array $definition): Model
    {
        return app($definition['model']);
    }

    private function relations(array $definition, User $user): array
    {
        $relations = [];
        foreach ($definition['fields'] as $field) {
            if (($field['type'] ?? null) !== 'relation') {
                continue;
            }

            $relationDefinition = $this->authorization->definition($field['module']);
            $query = $this->newModel($relationDefinition)->newQuery();
            $canViewRelation = $this->authorization->can($user, $field['module'], 'view');
            if (! $canViewRelation && ! ($field['picker_only'] ?? false)) {
                $relations[$field['name']] = collect();
                continue;
            }
            if ($canViewRelation) {
                $query = $this->authorization->scopedQuery($query, $field['module'], $user);
            } elseif ($field['picker_only'] ?? false) {
                $query->where('estado', 'activo');
            }

            // Los selectores de docente/estudiante no pueden ofrecer usuarios con otro perfil.
            if (
                $field['name'] === 'usuario_id' && $field['module'] === 'usuarios'
                && in_array($definition['table'], ['docente', 'estudiante', 'empleado'], true)
            ) {
                $tipo = $definition['table'] === 'estudiante' ? \App\Models\Persona::ESTUDIANTE : \App\Models\Persona::EMPLEADO;
                $query->where('estado', 'activo')
                    ->whereHas('persona', fn (Builder $persona) => $persona->where('tipo_persona', $tipo));
                if ($definition['table'] !== 'empleado') {
                    $codes = $definition['table'] === 'docente' ? ['DOCENTE'] : ['ALUMNO', 'ESTUDIANTE'];
                    $query->whereHas('roles', fn (Builder $roles) => $roles->whereIn('rol.codigo', $codes));
                }
            }

            if ($field['module'] === 'cargos-laborales') {
                $query->where('estado', 'activo');
            }

            if ($field['module'] === 'roles' && $field['name'] === 'rol_id') {
                $query->where('estado', 'activo');
            }
            if ($field['module'] === 'usuarios') {
                $query->with('persona');
            }
            $relations[$field['name']] = $query->orderBy($relationDefinition['key'])->limit(500)->get();
        }

        return $relations;
    }

    private function applyDefaults(array $payload, string $module, bool $creating): array
    {
        if ($creating && ! array_key_exists('estado', $payload)) {
            $payload['estado'] = match ($module) {
                'periodos' => 'planificado', 'secciones' => 'planificada', 'matriculas' => 'formalizada',
                'evaluaciones' => 'activa', 'cargos', 'pagos' => 'pendiente',
                'programas', 'cursos', 'aulas', 'horarios', 'docentes', 'estudiantes', 'empleados', 'cargos-laborales', 'costos', 'usuarios', 'roles', 'asignaciones-rol' => 'activo',
                default => null,
            };
        }

        if ($module === 'matriculas') {
            if ($creating) {
                $payload['fecha_matricula'] = now()->toDateString();
                $payload['registrado_por'] = Auth::id();
            }
        } elseif ($module === 'notas') {
            $payload['registrada_por'] = Auth::id();
        } elseif ($module === 'sesiones') {
            $payload['creada_por'] = Auth::id();
        } elseif ($module === 'cargos') {
            $payload['registrado_por'] = Auth::id();
        } elseif ($module === 'pagos') {
            if ($creating) {
                $payload['registrado_por'] = Auth::id();
                $payload['creado_en'] ??= now();
            }
        } elseif ($module === 'asignaciones-rol' && $creating) {
            // La fecha la fija el servidor; no se escribe a mano.
            $payload['asignado_en'] = now();
        }

        $limpio = array_filter($payload, static fn ($value) => $value !== null);
        // Un cargo opcional debe poder retirarse al editar un pago pendiente.
        if ($module === 'pagos' && array_key_exists('cargo_id', $payload)) {
            $limpio['cargo_id'] = $payload['cargo_id'];
        }

        return $limpio;
    }

    /**
     * Reasignación: si la asignación queda activa, el rol activo previo del usuario se
     * inactiva en la misma transacción (cada cambio pasa por el observador de auditoría).
     * Devuelve el nombre del rol inactivado, si lo había.
     */
    private function inactivarRolActivo(int $usuarioId, array $payload, ?int $exceptoId = null): ?string
    {
        if (($payload['estado'] ?? 'activo') !== 'activo') {
            return null;
        }

        $anteriores = \App\Models\UsuarioRol::query()->with('rol')
            ->where('usuario_id', $usuarioId)->where('estado', 'activo')
            ->when($exceptoId, fn (Builder $q) => $q->whereKeyNot($exceptoId))
            ->lockForUpdate()->get();

        foreach ($anteriores as $anterior) {
            $anterior->update(['estado' => 'inactivo']);
        }

        return $anteriores->map(fn (Model $a) => $a->getRelation('rol')?->getAttribute('nombre_rol'))->filter()->join(', ') ?: null;
    }

    private function roleTitle(string $title, User $user): string
    {
        return match ($this->authorization->roleCode($user)) {
            'DOCENTE' => in_array($title, ['Cursos', 'Secciones', 'Horarios', 'Estudiantes'], true) ? 'Mis ' . $title : $title,
            'ALUMNO', 'ESTUDIANTE' => in_array($title, ['Cursos', 'Secciones', 'Horarios', 'Matrículas', 'Calificaciones'], true) ? 'Mis ' . $title : $title,
            default => $title,
        };
    }
}
