@extends('layouts.app')

@section('content')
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
            <div><strong class="d-block">{{ number_format($rows->total()) }} registros</strong><small class="text-muted">Página {{ $rows->currentPage() }} de {{ max(1, $rows->lastPage()) }}</small></div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 ms-auto">
            @if (($definition['search'] ?? []) !== [])
                <form method="GET" action="{{ route('modules.show', $module) }}" class="module-search" role="search">
                    <label class="visually-hidden" for="module-search">Buscar</label>
                    <i class="bx bx-search" aria-hidden="true"></i>
                    <input id="module-search" type="search" name="buscar" value="{{ request('buscar') }}" placeholder="Buscar en {{ strtolower($title) }}" maxlength="80">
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
                    @unless($field['hide_table'] ?? false)<th scope="col">{{ $field['label'] }}</th>@endunless
                @endforeach
                @if ($module === 'usuarios')<th scope="col">Rol activo</th>@endif
                @if ($canEdit || $canDelete || $canValidarPago || $canAnularPago)<th scope="col" class="text-end">Acciones</th>@endif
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
                                {{ $related?->{$field['display']} ?? '—' }}
                            @elseif ($type === 'checkbox')
                                <span class="badge bg-label-{{ $value ? 'success' : 'secondary' }}">{{ $value ? 'Sí' : 'No' }}</span>
                            @elseif ($field['name'] === 'estado')
                                @php($positive = in_array($value, ['activo', 'abierta', 'activa', 'formalizada', 'presente', 'validado', 'pagado'], true))
                                <span class="badge bg-label-{{ $positive ? 'success' : (in_array($value, ['anulado', 'cancelada', 'inactivo'], true) ? 'danger' : 'warning') }}">{{ ucfirst((string) $value) }}</span>
                            @elseif ($field['name'] === 'calificacion')
                                <span class="grade-pill {{ (float)$value >= 11 ? 'grade-pass' : 'grade-fail' }}">{{ number_format((float)$value, 2) }}</span>
                            @elseif (in_array($field['name'], ['dni', 'telefono'], true))
                                {{ $value ? \Illuminate\Support\Str::mask((string)$value, '•', 2, max(0, strlen((string)$value) - 4)) : '—' }}
                            @elseif ($field['name'] === 'correo')
                                {{ $value ? \Illuminate\Support\Str::mask((string)$value, '•', 2, max(0, strpos((string)$value, '@') - 2)) : '—' }}
                            @elseif ($value instanceof \Carbon\CarbonInterface)
                                {{ $value->format($type === 'datetime' || $type === 'datetime-local' ? 'd/m/Y H:i' : 'd/m/Y') }}
                            @else
                                @php($displayValue = is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $value)
                                <span title="{{ $displayValue }}">{{ \Illuminate\Support\Str::limit($displayValue ?: '—', 48) }}</span>
                            @endif
                        </td>
                    @endforeach
                    @if ($module === 'usuarios')
                        <td>{{ $row->roles->pluck('nombre_rol')->join(', ') ?: 'Sin rol' }}</td>
                    @endif
                    @if ($canEdit || $canDelete || $canValidarPago || $canAnularPago)
                        <td class="text-end">
                            <div class="module-actions justify-content-end">
                                @if ($canEdit && ($module !== 'pagos' || $row->estado === 'pendiente'))
                                    <button type="button" class="btn btn-sm btn-icon btn-outline-primary" title="Editar" data-bs-toggle="modal" data-bs-target="#edit-{{ $row->{$definition['key']} }}"><i class="bx bx-pencil"></i></button>
                                @endif
                                @if ($module === 'pagos' && $canValidarPago && $row->estado === 'pendiente')
                                    <form method="POST" action="{{ route('pagos.validar', $row->getKey()) }}" data-confirm="¿Confirma la validación del pago después de verificar su comprobante?">
                                        @csrf
                                        <button class="btn btn-sm btn-outline-success" type="submit" title="Validar pago">Validar</button>
                                    </form>
                                @endif
                                @if ($module === 'pagos' && $canAnularPago && in_array($row->estado, ['pendiente', 'validado'], true))
                                    <button class="btn btn-sm btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#anular-pago-{{ $row->getKey() }}">Anular</button>
                                @endif
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('modules.destroy', [$module, $row->{$definition['key']}]) }}" data-confirm="¿Confirma que desea inactivar o anular este registro?">
                                        @csrf @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-icon btn-outline-danger" title="Inactivar o anular"><i class="bx bx-block"></i></button>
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
            <div class="flex-grow-1">
                @foreach ($definition['fields'] as $field)
                    @continue($module === 'pagos' && in_array($field['name'], ['estado', 'motivo_anulacion'], true))
                    @include('modules._field', ['field' => $field, 'prefix' => 'new', 'formKey' => 'create'])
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
                <div class="modal-body"><div class="row g-3">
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
            if (modal) window.bootstrap?.Modal.getOrCreateInstance(modal).show();
        });
    })();
</script>
@endsection
