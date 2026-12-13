@extends('layouts.auth')

@section('eyebrow', 'Bienvenido')
@section('heading', 'Inicia sesión')
@section('intro', 'Usa tus credenciales institucionales; te enviaremos un código de verificación a tu correo.')

@section('content')
    <form method="POST" action="{{ route('login.store') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label class="form-label" for="usuario">Usuario o correo</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bx bx-user"></i></span>
                <input class="form-control @error('usuario') is-invalid @enderror" type="text" id="usuario" name="usuario" value="{{ old('usuario') }}" placeholder="Usuario o correo registrado" maxlength="190" autocomplete="username" required autofocus>
            </div>
            @error('usuario')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <div class="mb-2">
            <label class="form-label" for="clave">Contraseña</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bx bx-lock-alt"></i></span>
                <input class="form-control @error('clave') is-invalid @enderror" type="password" id="clave" name="clave" placeholder="Ingresa tu contraseña" autocomplete="current-password" maxlength="255" required>
                <button type="button" class="btn btn-outline-secondary" data-password-toggle="clave" aria-label="Mostrar contraseña"><i class="bx bx-show"></i></button>
            </div>
            @error('clave')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <p class="login-help"><i class="bx bx-info-circle"></i> <a href="{{ route('password.request') }}">¿Olvidaste tu contraseña?</a></p>
        <button type="submit" class="btn btn-primary btn-lg w-100"><span>Continuar</span><i class="bx bx-right-arrow-alt"></i></button>
    </form>
@endsection
