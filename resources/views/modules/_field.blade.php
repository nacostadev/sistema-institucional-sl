@php
    $type = $field['type'] ?? 'text';
    $name = $field['name'];
    $rowValue = isset($row) ? $row->{$name} : null;
    $formKey = $formKey ?? 'create';
    $formHasError = old('_form') === $formKey && $errors->has($name);
    $value = old('_form') === $formKey ? old($name, $rowValue) : $rowValue;
    if ($value instanceof \Carbon\CarbonInterface) {
        $value = $type === 'datetime-local' ? $value->format('Y-m-d\TH:i') : $value->format('Y-m-d');
    }
    if ($type === 'time' && is_string($value)) {
        $value = substr($value, 0, 5);
    }
    $inputId = ($prefix ?? 'field').'-'.$name;
    $required = ($field['required'] ?? false) && !($type === 'password' && isset($row));
@endphp

@if (!($field['readonly'] ?? false))
<div class="{{ $columnClass ?? 'mb-3' }}">
    @if (($field['create_only'] ?? false) && isset($row))
        {{-- Dato fijo del registro: se muestra, pero no se envía ni se puede cambiar. --}}
        @php
            $fixedText = $rowValue;
            if ($type === 'relation') {
                $relationKey = config("modulos.items.{$field['module']}.key");
                $fixedText = ($relations[$name] ?? collect())->firstWhere($relationKey, $rowValue)?->{$field['display']} ?? $rowValue;
            }
        @endphp
        <label class="form-label" for="{{ $inputId }}">{{ $field['label'] }}</label>
        <input class="form-control" type="text" id="{{ $inputId }}" value="{{ $fixedText }}" disabled>
        <small class="form-hint">No se puede cambiar. Para otro usuario cree una nueva asignación.</small>
    @elseif ($type === 'checkbox')
        <input type="hidden" name="{{ $name }}" value="0">
        <div class="form-check form-switch pt-4">
            <input class="form-check-input @if($formHasError)is-invalid @endif" type="checkbox" name="{{ $name }}" value="1" id="{{ $inputId }}" @checked((bool) $value)>
            <label class="form-check-label" for="{{ $inputId }}">{{ $field['label'] }}</label>
        </div>
        @if($formHasError)<div class="invalid-feedback d-block">{{ $errors->first($name) }}</div>@endif
    @else
        <label class="form-label" for="{{ $inputId }}">{{ $field['label'] }} @if($required)<span class="text-danger" aria-hidden="true">*</span>@endif</label>
        @if ($type === 'textarea')
            <textarea class="form-control @if($formHasError)is-invalid @endif" name="{{ $name }}" id="{{ $inputId }}" rows="3" maxlength="1000" @required($required)>{{ $value }}</textarea>
        @elseif ($type === 'select')
            <select class="form-select @if($formHasError)is-invalid @endif" name="{{ $name }}" id="{{ $inputId }}" @required($required)>
                <option value="">Seleccionar...</option>
                @foreach ($field['options'] as $optionValue => $optionLabel)
                    <option value="{{ $optionValue }}" @selected((string) $value === (string) $optionValue)>{{ $optionLabel }}</option>
                @endforeach
            </select>
        @elseif ($type === 'relation')
            @php($relationKey = config("modulos.items.{$field['module']}.key"))
            <select class="form-select @if($formHasError)is-invalid @endif" name="{{ $name }}" id="{{ $inputId }}" @required($required)>
                <option value="">Seleccionar...</option>
                @foreach ($relations[$name] ?? [] as $option)
                    <option value="{{ $option->{$relationKey} }}" @selected((string) $value === (string) $option->{$relationKey})>
                        {{ $option->{$field['display']} ?? $option->{$relationKey} }}
                    </option>
                @endforeach
            </select>
        @else
            <div class="{{ $type === 'password' ? 'input-group' : '' }}">
                <input class="form-control @if($formHasError)is-invalid @endif" type="{{ $type }}" name="{{ $name }}" id="{{ $inputId }}"
                    value="{{ $type === 'password' ? '' : $value }}" @if(isset($field['step'])) step="{{ $field['step'] }}" @endif @if(isset($field['min'])) min="{{ $field['min'] }}" @endif @if(isset($field['max'])) max="{{ $field['max'] }}" @endif @if(isset($field['maxlength'])) maxlength="{{ $field['maxlength'] }}" @endif @if(isset($field['pattern'])) pattern="{{ $field['pattern'] }}" @endif @if(isset($field['inputmode'])) inputmode="{{ $field['inputmode'] }}" @endif autocomplete="{{ $type === 'password' ? 'new-password' : 'off' }}" @required($required)>
                @if ($type === 'password')
                    <button type="button" class="btn btn-outline-secondary" data-password-toggle="{{ $inputId }}" aria-label="Mostrar contraseña"><i class="bx bx-show"></i></button>
                @endif
            </div>
        @endif
        @if($formHasError)<div class="invalid-feedback d-block">{{ $errors->first($name) }}</div>@endif
        @if(isset($field['hint']) && ! isset($row))<small class="form-hint">{{ $field['hint'] }}</small>@endif

        @if ($type === 'password')
            <label class="form-label mt-3" for="{{ $inputId }}-confirmation">Confirmar contraseña</label>
            <input class="form-control @if(old('_form') === $formKey && $errors->has('password_confirmation'))is-invalid @endif" type="password" name="password_confirmation" id="{{ $inputId }}-confirmation" autocomplete="new-password" @required($required)>
            @if(old('_form') === $formKey && $errors->has('password_confirmation'))<div class="invalid-feedback d-block">{{ $errors->first('password_confirmation') }}</div>@endif
            <small class="form-hint">Mínimo 12 caracteres, con mayúscula, minúscula, número y carácter especial (por ejemplo ! o #).</small>
        @endif
    @endif
</div>
@endif
