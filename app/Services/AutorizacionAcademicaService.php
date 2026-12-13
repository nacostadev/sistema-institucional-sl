<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AutorizacionAcademicaService
{
    public function definition(string $module): array
    {
        $definition = config("modulos.items.$module");
        abort_unless(is_array($definition), 404, 'Módulo no encontrado.');

        return $definition;
    }

    public function roleCode(?User $user): string
    {
        if (! $user || $user->estado !== 'activo') {
            return '';
        }

        return strtoupper((string) ($user->rol?->codigo ?? ''));
    }

    public function can(?User $user, string $module, string $action): bool
    {
        if (! $user || ! isset(config('modulos.items')[$module])) {
            return false;
        }

        $permissions = config('modulos.permissions.' . $this->roleCode($user), []);
        $actions = $permissions[$module] ?? $permissions['*'] ?? [];

        return in_array($action, $actions, true);
    }

    public function authorizeModule(?User $user, string $module, string $action): void
    {
        $this->definition($module);
        abort_unless($this->can($user, $module, $action), 403, 'No tiene permiso para realizar esta acción.');
    }

    public function scopedQuery(Builder $query, string $module, User $user): Builder
    {
        $role = $this->roleCode($user);

        if (in_array($role, ['ADMIN', 'ADMINISTRADOR', 'COORDINADOR'], true)) {
            return $query;
        }

        if ($role === 'DOCENTE') {
            $docenteId = $user->docente?->getKey();
            if (! $docenteId) {
                return $this->denyAll($query);
            }

            return match ($module) {
                'cursos' => $query->whereHas('secciones', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                'secciones' => $query->where('docente_id', $docenteId),
                'horarios' => $query->whereHas('seccion', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                'matriculas' => $query->whereHas('seccion', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                'estudiantes' => $query->whereHas('matriculas.seccion', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                'evaluaciones' => $query->whereHas('seccion', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                'notas' => $query->whereHas('evaluacion.seccion', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                'sesiones' => $query->whereHas('seccion', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                'asistencias' => $query->whereHas('sesion.seccion', fn (Builder $q) => $q->where('docente_id', $docenteId)),
                default => $this->denyAll($query),
            };
        }

        if (in_array($role, ['ALUMNO', 'ESTUDIANTE'], true)) {
            $estudianteId = $user->estudiante?->getKey();
            if (! $estudianteId) {
                return $this->denyAll($query);
            }

            return match ($module) {
                'cursos' => $query->whereHas('secciones.matriculas', fn (Builder $q) => $q->where('estudiante_id', $estudianteId)),
                'secciones' => $query->whereHas('matriculas', fn (Builder $q) => $q->where('estudiante_id', $estudianteId)),
                'horarios' => $query->whereHas('seccion.matriculas', fn (Builder $q) => $q->where('estudiante_id', $estudianteId)),
                'matriculas' => $query->where('estudiante_id', $estudianteId),
                'evaluaciones' => $query->whereHas('seccion.matriculas', fn (Builder $q) => $q->where('estudiante_id', $estudianteId)),
                'notas' => $query->whereHas('matricula', fn (Builder $q) => $q->where('estudiante_id', $estudianteId)),
                'sesiones' => $query->whereHas('seccion.matriculas', fn (Builder $q) => $q->where('estudiante_id', $estudianteId)),
                'asistencias' => $query->whereHas('matricula', fn (Builder $q) => $q->where('estudiante_id', $estudianteId)),
                default => $this->denyAll($query),
            };
        }

        return $this->denyAll($query);
    }

    public function authorizeRecord(User $user, string $module, string $action, Model $record): void
    {
        $this->authorizeModule($user, $module, $action);
        $query = $this->scopedQuery($record->newQuery(), $module, $user);
        abort_unless($query->whereKey($record->getKey())->exists(), 403, 'El registro no pertenece a su ámbito de acceso.');
    }

    public function authorizePayload(User $user, string $module, array $payload): void
    {
        if ($this->roleCode($user) !== 'DOCENTE') {
            return;
        }

        $docenteId = $user->docente?->getKey();
        $allowed = match ($module) {
            'evaluaciones', 'sesiones' => isset($payload['seccion_id'])
                && \App\Models\Seccion::whereKey($payload['seccion_id'])->where('docente_id', $docenteId)->exists(),
            'notas' => isset($payload['evaluacion_id'])
                && \App\Models\Evaluacion::whereKey($payload['evaluacion_id'])
                    ->whereHas('seccion', fn (Builder $q) => $q->where('docente_id', $docenteId))->exists(),
            'asistencias' => isset($payload['sesion_id'])
                && \App\Models\SesionClase::whereKey($payload['sesion_id'])
                    ->whereHas('seccion', fn (Builder $q) => $q->where('docente_id', $docenteId))->exists(),
            default => true,
        };

        abort_unless($allowed, 403, 'No puede registrar información en una sección ajena.');
    }

    private function denyAll(Builder $query): Builder
    {
        return $query->whereRaw('1 = 0');
    }
}
