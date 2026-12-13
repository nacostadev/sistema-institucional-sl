@extends('layouts.auth')

@section('title', 'Verificación')
@section('eyebrow', 'Paso 2 de 2')
@section('heading', 'Verifica tu identidad')
@section('intro')Ingresa el código de 6 dígitos enviado a <strong>{{ $correo }}</strong>.@endsection

@section('content')
    <form method="POST" action="{{ route('login.verificar.store') }}" novalidate>
        @csrf
        <div class="mb-3">
            <label class="form-label" for="codigo">Código de verificación</label>
            <div class="input-group input-group-lg">
                <span class="input-group-text"><i class="bx bx-key"></i></span>
                <input class="form-control @error('codigo') is-invalid @enderror" type="text" id="codigo" name="codigo" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" placeholder="000000" required autofocus>
            </div>
            @error('codigo')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
        </div>
        <button type="submit" class="btn btn-primary btn-lg w-100"><span>Verificar e ingresar</span><i class="bx bx-right-arrow-alt"></i></button>
    </form>

    <div class="d-flex justify-content-between align-items-center mt-3">
        <form method="POST" action="{{ route('login.verificar.reenviar') }}">
            @csrf
            <button type="submit" class="btn btn-link p-0">Reenviar código</button>
        </form>
        <a href="{{ route('login') }}">Volver al inicio</a>
    </div>
@endsection
