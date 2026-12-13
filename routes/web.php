<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ModuleController;
use App\Http\Controllers\RecuperacionCuentaController;
use App\Http\Controllers\VerificacionCodigoController;
use App\Http\Middleware\EnsureActiveIdentity;
use Illuminate\Support\Facades\Route;

$modules = array_keys(config('modulos.items', []));

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');

    Route::get('/login/verificar', [VerificacionCodigoController::class, 'create'])->name('login.verificar');
    Route::post('/login/verificar', [VerificacionCodigoController::class, 'store'])->name('login.verificar.store');
    Route::post('/login/verificar/reenviar', [VerificacionCodigoController::class, 'reenviar'])->name('login.verificar.reenviar');

    Route::get('/recuperar-cuenta', [RecuperacionCuentaController::class, 'create'])->name('password.request');
    Route::post('/recuperar-cuenta', [RecuperacionCuentaController::class, 'store'])->name('password.email');
    Route::get('/recuperar-cuenta/{token}', [RecuperacionCuentaController::class, 'edit'])
        ->where('token', '[A-Za-z0-9]{64}')->name('password.reset');
    Route::post('/restablecer-contrasena', [RecuperacionCuentaController::class, 'update'])->name('password.update');
});

Route::middleware(['auth', EnsureActiveIdentity::class])->group(function () use ($modules): void {
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    Route::post('/pagos/{id}/validar', [ModuleController::class, 'validarPago'])
        ->whereNumber('id')->name('pagos.validar');
    Route::post('/pagos/{id}/anular', [ModuleController::class, 'anularPago'])
        ->whereNumber('id')->name('pagos.anular');

    Route::get('/modulos/{module}', [ModuleController::class, 'index'])
        ->whereIn('module', $modules)
        ->name('modules.show');
    Route::post('/modulos/{module}', [ModuleController::class, 'store'])
        ->whereIn('module', $modules)
        ->name('modules.store');
    Route::put('/modulos/{module}/{id}', [ModuleController::class, 'update'])
        ->whereIn('module', $modules)
        ->whereNumber('id')
        ->name('modules.update');
    Route::delete('/modulos/{module}/{id}', [ModuleController::class, 'destroy'])
        ->whereIn('module', $modules)
        ->whereNumber('id')
        ->name('modules.destroy');
});
