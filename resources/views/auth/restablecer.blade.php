@extends('layouts.auth')

@section('title', 'Nueva contraseña')
@section('eyebrow', 'Recuperación')
@section('heading', 'Define tu nueva contraseña')
@section('intro', 'Mínimo 12 caracteres con mayúscula, minúscula, número y carácter especial. Debe ser diferente a la anterior.')

@section('content')
    <form method="POST" action="{{ route('password.update') }}" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <div class="mb-3">
            <label class="form-label" for="password">Nueva contraseña</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bx bx-lock-alt"></i></span>
                <input class="form-control @error('password') is-invalid @enderror" type="password" id="password" name="password" autocomplete="new-password" minlength="12" maxlength="255" required autofocus>
                <button type="button" class="btn btn-outline-secondary" data-password-toggle="password" aria-label="Mostrar contraseña"><i class="bx bx-show"></i></button>
            </div>
            @error('password')
                @foreach ($errors->get('password') as $mensaje)<div class="invalid-feedback d-block">{{ $mensaje }}</div>@endforeach
            @enderror
        </div>
        <div class="mb-3">
            <label class="form-label" for="password_confirmation">Confirmar contraseña</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bx bx-lock"></i></span>
                <input class="form-control" type="password" id="password_confirmation" name="password_confirmation" autocomplete="new-password" maxlength="255" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-100"><span>Guardar contraseña</span><i class="bx bx-check"></i></button>
    </form>
@endsection
