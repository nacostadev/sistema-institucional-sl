<?php

namespace App\Providers;

use App\Models\Aula;
use App\Models\Asistencia;
use App\Models\Cargo;
use App\Models\CargoAdicional;
use App\Models\Costo;
use App\Models\Curso;
use App\Models\Docente;
use App\Models\DocenteHabilitacion;
use App\Models\Empleado;
use App\Models\Estudiante;
use App\Models\Evaluacion;
use App\Models\Horario;
use App\Models\Matricula;
use App\Models\Nota;
use App\Models\Pago;
use App\Models\Periodo;
use App\Models\Persona;
use App\Models\Programa;
use App\Models\Rol;
use App\Models\Seccion;
use App\Models\SesionClase;
use App\Models\User;
use App\Models\UsuarioRol;
use App\Observers\AuditObserver;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        foreach (
            [
            Asistencia::class,
            Aula::class,
            Cargo::class,
            CargoAdicional::class,
            Costo::class,
            Curso::class,
            Docente::class,
            DocenteHabilitacion::class,
            Empleado::class,
            Estudiante::class,
            Evaluacion::class,
            Horario::class,
            Matricula::class,
            Nota::class,
            Pago::class,
            Periodo::class,
            Persona::class,
            Programa::class,
            Rol::class,
            Seccion::class,
            SesionClase::class,
            User::class,
            UsuarioRol::class,
            ] as $model
        ) {
            $model::observe(AuditObserver::class);
        }
    }
}
