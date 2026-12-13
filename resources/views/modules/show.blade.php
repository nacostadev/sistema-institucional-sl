@extends('layouts.app')

@section('content')
<style>
    /* La columna de acciones queda fija a la derecha aunque la tabla tenga scroll horizontal. */
    .module-table .actions-col { position: sticky; right: 0; z-index: 1; width: 1%; min-width: 9.5rem; background: var(--surface-card, #fff); box-shadow: -8px 0 8px -8px rgba(0, 0, 0, .18); }
    .module-table thead .actions-col { z-index: 2; background: var(--table-header-bg, #f6f8fb); }
    @media (max-width: 1440px) { .module-table thead th, .module-table tbody td { padding-left: .8rem; padding-right: .8rem; } }
    .module-actions { flex-wrap: wrap; max-width: 12.5rem; margin-left: auto; }
    .module-actions .btn { display: inline-flex; align-items: center; gap: .3rem; white-space: nowrap; }
    /* Textos largos de relaciones en una sola línea, con el texto completo al pasar el mouse. */
    .module-table .cell-relation { display: block; max-width: 10.5rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .module-table .cell-nowrap { white-space: nowrap; }
    .module-actions .action-text { font-size: .78rem; }
</style>
<script>
    // Lleva la vista al primer campo con error y le da el foco.
    function enfocarPrimerError(contenedor) {
        const campo = contenedor.querySelector('.is-invalid');
        if (!campo) return;
        campo.scrollIntoView({ block: 'center' });
        campo.focus({ preventScroll: true });
    }
</script>
@if (session('message'))
    <div class="alert alert-success alert-dismissible d-flex align-items-center mb-4" role="status">
        <i class="bx bx-check-circle me-2 fs-5"></i><div>{{ session('message') }}</div>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif
@if (session('error'))
    <div class="alert alert-danger alert-dismissible d-flex align-items-center mb-4" role="alert">
        <i class="bx bx-error-circle me-2 fs-5"></i><div>{{ session('error') }}</div>
        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert" aria-label="Cerrar"></button>
    </div>
@endif
<div class="module-toolbar card mb-4">
    <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3">
            <span class="module-icon"><i class="bx {{ $definition['icon'] }}"></i></span>
            <div><strong class="d-block">{{ number_format($rows->total()) }} {{ $rows->total() === 1 ? 'registro' : 'registros' }}</strong><small class="text-muted">Página {{ $rows->currentPage() }} de {{ max(1, $rows->lastPage()) }}</small></div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
            @if (($definition['search'] ?? []) !== [] || ($definition['search_relations'] ?? []) !== [])
                <form method="GET" action="{{ route('modules.show', $module) }}" class="module-search" role="search">
                    <label class="visually-hidden" for="module-search">Buscar</label>
                    <i class="bx bx-search" aria-hidden="true"></i>
                    <input id="module-search" type="search" name="buscar" value="{{ request('buscar') }}" placeholder="{{ $definition['search_placeholder'] ?? 'Buscar en '.strtolower($title) }}" maxlength="80">
                    @if(request('buscar'))<a href="{{ route('modules.show', $module) }}" aria-label="Limpiar búsqueda"><i class="bx bx-x"></i></a>@endif
                </form>
            @endif
            @if ($canCreate)
                <button class="btn btn-primary" type="button" data-bs-toggle="offcanvas" data-bs-target="#createRecord">
                    <i class="bx bx-plus me-1"></i>Nuevo registro
                </button>
            @endif
        </div>
    </div>
</div>

<div class="card overflow-hidden">
    <div class="table-responsive">
        <table class="table table-hover align-middle module-table">
            <thead><tr>
                <th scope="col">ID</th>
                @foreach ($definition['fields'] as $field)
                    @unless($field['hide_table'] ?? false)<th scope="col">{{ $field['table_label'] ?? $field['label'] }}</th>@endunless
                @endforeach
                @if ($module === 'usuarios')<th scope="col">Rol</th>@endif
                @if ($canEdit || $canDelete || $canValidarPago || $canAnularPago)<th scope="col" class="text-end actions-col">Acciones</th>@endif
            </tr></thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td><span class="record-id">#{{ $row->{$definition['key']} }}</span></td>
                    @foreach ($definition['fields'] as $field)
                        @continue($field['hide_table'] ?? false)
                        @php
                            $type = $field['type'] ?? 'text';
                            $value = $row->{$field['name']};
                        @endphp
                        <td>
                            @if ($type === 'relation')
                                @php
                                    $relationKey = config("modulos.items.{$field['module']}.key");
                                    $related = ($relations[$field['name']] ?? collect())->firstWhere($relationKey, $value);
                                @endphp
                                @php($relatedText = (string) ($related?->{$field['display']} ?? '—'))
                                <span class="cell-relation" title="{{ $relatedText }}">{{ $relatedText }}</span>
                            @elseif ($type === 'checkbox')
                                <span class="badge bg-label-{{ $value ? 'success' : 'secondary' }}">{{ $value ? 'Sí' : 'No' }}</span>
                            @elseif ($field['name'] === 'estado')
                                @php($positive = in_array($value, ['activo', 'abierta', 'activa', 'formalizada', 'presente', 'validado', 'pagado'], true))
                                <span class="badge bg-label-{{ $positive ? 'success' : (in_array($value, ['anulado', 'cancelada', 'inactivo'], true) ? 'danger' : 'warning') }}" @if($module === 'pagos' && $row->motivo_anulacion) title="Motivo: {{ $row->motivo_anulacion }}" @endif>{{ ucfirst((string) $value) }}@if($module === 'pagos' && $row->motivo_anulacion) <i class="bx bx-info-circle"></i>@endif</span>
                            @elseif ($field['name'] === 'calificacion')
                                <span class="grade-pill {{ (float)$value >= 11 ? 'grade-pass' : 'grade-fail' }}">{{ number_format((float)$value, 2) }}</span>
                            @elseif (in_array($field['name'], ['dni', 'telefono'], true))
                                {{ $value ? \Illuminate\Support\Str::mask((string)$value, '•', 2, max(0, strlen((string)$value) - 4)) : '—' }}
                            @elseif ($field['name'] === 'correo')
                                @php($correoMask = $value ? \Illuminate\Support\Str::mask((string)$value, '•', 2, max(0, strpos((string)$value, '@') - 2)) : '—')
                                <span class="cell-relation" title="{{ $correoMask }}">{{ $correoMask }}</span>
                            @elseif (isset($field['table_join']))
                                <span class="cell-nowrap">{{ trim($value.'-'.$row->{$field['table_join']}, '-') ?: '—' }}</span>
                            @elseif ($value instanceof \Carbon\CarbonInterface)
                                {{ $value->format($type === 'datetime' || $type === 'datetime-local' ? 'd/m/Y H:i' : 'd/m/Y') }}
                            @else
                                @php($displayValue = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $value)
                                <span title="{{ $displayValue }}">{{ \Illuminate\Support\Str::limit($displayValue ?: '—', 48) }}</span>
                            @endif
                        </td>
                    @endforeach
                    @if ($module === 'usuarios')
                        <td>
                            {{ $row->roles->pluck('nombre_rol')->join(', ') ?: 'Sin rol' }}
                            @if ($canGestionarRoles)
                                <a class="d-block small text-nowrap" title="Cambiar el rol de {{ $row->nombre_usuario }}" href="{{ route('modules.show', ['asignaciones-rol', 'buscar' => $row->nombre_usuario]) }}"><i class="bx bx-transfer-alt"></i> Cambiar</a>
                            @endif
                        </td>
                    @endif
                    @if ($canEdit || $canDelete || $canValidarPago || $canAnularPago)
                        <td class="text-end actions-col">
                            <div class="module-actions justify-content-end">
                                @if ($canEdit && ($module !== 'pagos' || $row->estado === 'pendiente'))
                                    <button type="button" class="btn btn-sm btn-outline-primary" title="Editar registro #{{ $row->{$definition['key']} }}" data-bs-toggle="modal" data-bs-target="#edit-{{ $row->{$definition['key']} }}"><i class="bx bx-pencil"></i><span class="action-text">Editar</span></button>
                                @endif
                                @if ($module === 'pagos' && $canValidarPago && $row->estado === 'pendiente')
                                    <form method="POST" action="{{ route('pagos.validar', $row->getKey()) }}" data-confirm="¿Confirma la validación del pago después de verificar su comprobante?">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-success" type="submit" title="Validar pago #{{ $row->getKey() }}"><i class="bx bx-check"></i><span class="action-text">Validar</span></button>
                                    </form>
                                @endif
                                @if ($module === 'pagos' && $canAnularPago && in_array($row->estado, ['pendiente', 'validado'], true))
                                    <button class="btn btn-sm btn-outline-danger" type="button" title="Anular pago #{{ $row->getKey() }}" data-bs-toggle="modal" data-bs-target="#anular-pago-{{ $row->getKey() }}"><i class="bx bx-x-circle"></i><span class="action-text">Anular</span></button>
                                @endif
                                @if ($canDelete && ($row->estado ?? null) !== $definition['delete_state'])
                                    <form method="POST" action="{{ route('modules.destroy', [$module, $row->{$definition['key']}]) }}" data-confirm="¿Confirma que desea inactivar o anular este registro?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-outline-danger" title="Desactivar registro #{{ $row->{$definition['key']} }}"><i class="bx bx-block"></i><span class="action-text">Desactivar</span></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ collect($definition['fields'])->where('hide_table', '!=', true)->count() + ($canEdit || $canDelete || $canValidarPago || $canAnularPago ? 2 : 1) + ($module === 'usuarios' ? 1 : 0) }}">
                    <div class="empty-state"><span><i class="bx bx-folder-open"></i></span><h3>No hay registros</h3><p>{{ request('buscar') ? 'Pruebe con otro término de búsqueda.' : 'Todavía no se ha registrado información en este módulo.' }}</p></div>
                </td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    @if ($rows->hasPages())
        <div class="card-footer pagination-wrap">{{ $rows->onEachSide(1)->links() }}</div>
    @endif
</div>

@if ($canCreate)
<div class="offcanvas offcanvas-end create-panel" tabindex="-1" id="createRecord" aria-labelledby="createRecordTitle">
    <div class="offcanvas-header"><div><span class="eyebrow">{{ $title }}</span><h2 class="offcanvas-title" id="createRecordTitle">Nuevo registro</h2></div><button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button></div>
    <div class="offcanvas-body">
        <form method="POST" action="{{ route('modules.store', $module) }}" class="d-flex flex-column h-100">
            @csrf
            <input type="hidden" name="_form" value="create">
            @if (old('_form') === 'create' && $errors->any())
                <div class="alert alert-danger py-2 small" role="alert"><i class="bx bx-error-circle me-1"></i>Revise {{ $errors->count() === 1 ? 'el campo marcado' : 'los '.$errors->count().' campos marcados' }} en rojo.</div>
            @endif
            <div class="flex-grow-1">
                @foreach ($definition['fields'] as $field)
                    @continue($module === 'pagos' && in_array($field['name'], ['estado', 'motivo_anulacion'], true))
                    @include('modules._field', ['field' => $field, 'prefix' => 'new', 'row' => null, 'formKey' => 'create'])
                @endforeach
            </div>
            <div class="form-actions sticky-bottom"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="offcanvas">Cancelar</button><button class="btn btn-primary" type="submit"><i class="bx bx-save me-1"></i>Guardar</button></div>
        </form>
    </div>
</div>
<script>
    (() => {
        const panel = document.getElementById('createRecord');
        const hasCreateErrors = @json(old('_form') === 'create' && $errors->any());
        if (!panel) return;

        let preserveSubmittedValues = hasCreateErrors;
        panel.addEventListener('show.bs.offcanvas', (event) => {
            const form = event.currentTarget.querySelector('form');
            if (!(form instanceof HTMLFormElement)) return;
            if (preserveSubmittedValues) {
                preserveSubmittedValues = false;
                return;
            }

            form.reset();
            form.querySelectorAll('input:not([type="hidden"]):not([type="button"]):not([type="submit"]), textarea, select').forEach((field) => {
                if (field instanceof HTMLInputElement && ['checkbox', 'radio'].includes(field.type)) {
                    field.checked = false;
                } else {
                    field.value = '';
                }
                field.classList.remove('is-invalid');
            });
            form.querySelectorAll('.invalid-feedback').forEach((feedback) => feedback.remove());
        });

        if (hasCreateErrors) {
            panel.addEventListener('shown.bs.offcanvas', () => enfocarPrimerError(panel), { once: true });
            document.addEventListener('DOMContentLoaded', () => window.bootstrap?.Offcanvas.getOrCreateInstance(panel).show());
        }
    })();
</script>
@endif

@if ($canEdit)
    @foreach ($rows as $row)
    @continue($module === 'pagos' && $row->estado !== 'pendiente')
    <div class="modal fade" id="edit-{{ $row->{$definition['key']} }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
            <form method="POST" action="{{ route('modules.update', [$module, $row->{$definition['key']}]) }}">
                @csrf @method('PUT')
                <input type="hidden" name="_form" value="edit-{{ $row->{$definition['key']} }}">
                <div class="modal-header"><div><span class="eyebrow">Registro #{{ $row->{$definition['key']} }}</span><h2 class="modal-title fs-4">Editar {{ strtolower($title) }}</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button></div>
                <div class="modal-body">
                    @if (old('_form') === 'edit-'.$row->{$definition['key']} && $errors->any())
                        <div class="alert alert-danger py-2 small" role="alert"><i class="bx bx-error-circle me-1"></i>Revise {{ $errors->count() === 1 ? 'el campo marcado' : 'los '.$errors->count().' campos marcados' }} en rojo.</div>
                    @endif
                    <div class="row g-3">
                    @foreach ($definition['fields'] as $field)
                        @continue($module === 'usuarios' && $field['name'] === 'rol_id')
                        @continue($module === 'pagos' && in_array($field['name'], ['estado', 'motivo_anulacion'], true))
                        @include('modules._field', ['field' => $field, 'prefix' => 'edit-'.$row->{$definition['key']}, 'row' => $row, 'columnClass' => 'col-md-6', 'formKey' => 'edit-'.$row->{$definition['key']}])
                    @endforeach
                </div></div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button><button type="submit" class="btn btn-primary"><i class="bx bx-save me-1"></i>Guardar cambios</button></div>
            </form>
        </div></div>
    </div>
    @endforeach
@endif
@if ($module === 'pagos' && $canAnularPago)
    @foreach ($rows as $row)
        @continue(! in_array($row->estado, ['pendiente', 'validado'], true))
        <div class="modal fade" id="anular-pago-{{ $row->getKey() }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
                <form method="POST" action="{{ route('pagos.anular', $row->getKey()) }}">
                    @csrf
                    <input type="hidden" name="_form" value="anular-pago-{{ $row->getKey() }}">
                    <div class="modal-header"><h2 class="modal-title fs-5">Anular pago #{{ $row->getKey() }}</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p>El importe y comprobante originales se conservarán. Esta anulación quedará registrada en auditoría.</p>
                        <label class="form-label" for="motivo-pago-{{ $row->getKey() }}">Motivo de anulación (obligatorio)</label>
                        <textarea class="form-control @if(old('_form') === 'anular-pago-'.$row->getKey() && $errors->has('motivo_anulacion'))is-invalid @endif" id="motivo-pago-{{ $row->getKey() }}" name="motivo_anulacion" minlength="10" maxlength="500" rows="3" required>{{ old('_form') === 'anular-pago-'.$row->getKey() ? old('motivo_anulacion') : '' }}</textarea>
                        @if(old('_form') === 'anular-pago-'.$row->getKey() && $errors->has('motivo_anulacion'))<div class="invalid-feedback d-block">{{ $errors->first('motivo_anulacion') }}</div>@endif
                    </div>
                    <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancelar</button>
                        <button class="btn btn-danger" type="submit">Confirmar anulación</button>
                    </div>
                </form>
            </div></div>
        </div>
    @endforeach
@endif

<script>
    (() => {
        const failedForm = @json(old('_form'));
        if (typeof failedForm !== 'string' || (!failedForm.startsWith('edit-') && !failedForm.startsWith('anular-pago-'))) return;

        document.addEventListener('DOMContentLoaded', () => {
            const modal = document.getElementById(failedForm);
            if (!modal) return;
            modal.addEventListener('shown.bs.modal', () => enfocarPrimerError(modal), { once: true });
            window.bootstrap?.Modal.getOrCreateInstance(modal).show();
        });
    })();
</script>
@endsection
