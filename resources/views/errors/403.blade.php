@extends('layouts.app')

@section('content')
    <div class="card mx-auto text-center" style="max-width: 42rem;">
        <div class="card-body py-5 px-4 px-md-5">
            <span class="module-icon mx-auto mb-4"><i class="bx bx-lock-alt"></i></span>
            <span class="eyebrow">Acceso restringido</span>
            <h2 class="display-6 fw-semibold mt-2">No se puede realizar esta acción</h2>
            <p class="text-muted mt-3 mb-4">{{ $exception->getMessage() ?: 'No tiene permiso para realizar esta acción.' }}</p>
            <a class="btn btn-primary" href="{{ route('dashboard') }}">
                <i class="bx bx-home me-1"></i>Volver al inicio
            </a>
        </div>
    </div>
@endsection
