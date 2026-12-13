@extends('layouts.auth')

@section('title', 'Recuperar cuenta')
@section('eyebrow', 'Recuperación')
@section('heading', 'Recupera tu cuenta')
@section('intro', 'Ingresa tu correo registrado y te enviaremos un enlace para restablecer tu contraseña.')

@section('content')
    <form method="POST" action="{{ route('password.email') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label class="form-label" for="correo">Correo registrado</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bx bx-envelope"></i></span>
                <input class="form-control @error('correo') is-invalid @enderror" type="email" id="correo" name="correo" value="{{ old('correo') }}" placeholder="Correo registrado" maxlength="190" autocomplete="email" required autofocus>
            </div>
            @error('correo')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-100"><span>Enviar enlace</span><i class="bx bx-send"></i></button>
    </form>
    <p class="login-help mt-3"><i class="bx bx-arrow-back"></i> <a href="{{ route('login') }}">Volver al inicio de sesión</a></p>
@endsection
