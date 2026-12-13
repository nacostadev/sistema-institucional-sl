<?php

namespace Tests\Feature;

use App\Models\Evaluacion;
use App\Models\SesionClase;
use App\Services\ReglasAcademicasService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Suite SQLite en memoria: no escribe en la BD institucional. */
class IntegridadSeguimientoCompletoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('periodo', static function (Blueprint $t): void {
            $t->bigIncrements('id_periodo');
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
        });
        Schema::create('seccion', static function (Blueprint $t): void {
            $t->bigIncrements('id_seccion');
            $t->unsignedBigInteger('periodo_id');
            $t->unsignedBigInteger('docente_id');
            $t->unsignedSmallInteger('cupo_maximo');
            $t->string('estado');
        });
        Schema::create('aula', static function (Blueprint $t): void {
            $t->bigIncrements('id_aula');
            $t->unsignedSmallInteger('capacidad');
            $t->string('estado');
        });
        Schema::create('horario', static function (Blueprint $t): void {
            $t->bigIncrements('id_horario');
            $t->unsignedBigInteger('seccion_id');
            $t->unsignedBigInteger('aula_id');
            $t->unsignedTinyInteger('dia_semana');
            $t->time('hora_inicio');
            $t->time('hora_fin');
            $t->string('estado');
        });
        Schema::create('evaluacion', static function (Blueprint $t): void {
            $t->bigIncrements('id_evaluacion');
            $t->unsignedBigInteger('seccion_id');
            $t->string('titulo');
            $t->decimal('ponderacion', 5, 2);
            $t->date('fecha_evaluacion');
            $t->string('estado');
        });
        Schema::create('matricula', static function (Blueprint $t): void {
            $t->bigIncrements('id_matricula');
            $t->unsignedBigInteger('estudiante_id');
            $t->unsignedBigInteger('seccion_id');
            $t->date('fecha_matricula');
            $t->string('estado');
        });
        Schema::create('nota', static function (Blueprint $t): void {
            $t->bigIncrements('id_nota');
            $t->unsignedBigInteger('evaluacion_id');
            $t->unsignedBigInteger('matricula_id');
            $t->unsignedBigInteger('seccion_id');
            $t->decimal('calificacion', 5, 2);
        });
        Schema::create('sesion_clase', static function (Blueprint $t): void {
            $t->bigIncrements('id_sesion');
            $t->unsignedBigInteger('seccion_id');
            $t->date('fecha');
            $t->text('tema');
        });
        Schema::create('asistencia', static function (Blueprint $t): void {
            $t->bigIncrements('id_asistencia');
            $t->unsignedBigInteger('sesion_id');
            $t->unsignedBigInteger('matricula_id');
            $t->string('estado');
        });
        DB::table('periodo')->insert(['id_periodo' => 1,'fecha_inicio' => '2026-08-01','fecha_fin' => '2026-12-18']);
        DB::table('seccion')->insert([
            ['id_seccion' => 1,'periodo_id' => 1,'docente_id' => 1,'cupo_maximo' => 25,'estado' => 'abierta'],
            ['id_seccion' => 2,'periodo_id' => 1,'docente_id' => 2,'cupo_maximo' => 20,'estado' => 'abierta'],
        ]);
        DB::table('aula')->insert([
            ['id_aula' => 1,'capacidad' => 30,'estado' => 'activo'],
            ['id_aula' => 2,'capacidad' => 15,'estado' => 'activo'],
            ['id_aula' => 3,'capacidad' => 30,'estado' => 'inactivo'],
        ]);
        DB::table('evaluacion')->insert([
            'id_evaluacion' => 1,'seccion_id' => 1,'titulo' => 'Parcial','ponderacion' => 30,
            'fecha_evaluacion' => '2026-10-15','estado' => 'activa',
        ]);
        DB::table('matricula')->insert([
            ['id_matricula' => 1,'estudiante_id' => 1,'seccion_id' => 1,'fecha_matricula' => '2026-08-05','estado' => 'formalizada'],
            ['id_matricula' => 2,'estudiante_id' => 2,'seccion_id' => 1,'fecha_matricula' => '2026-08-05','estado' => 'retirada'],
            ['id_matricula' => 3,'estudiante_id' => 3,'seccion_id' => 1,'fecha_matricula' => '2026-10-20','estado' => 'formalizada'],
        ]);
        DB::table('nota')->insert(['id_nota' => 1,'evaluacion_id' => 1,'matricula_id' => 1,'seccion_id' => 1,'calificacion' => 16]);
        DB::table('sesion_clase')->insert(['id_sesion' => 1,'seccion_id' => 1,'fecha' => '2026-10-10','tema' => 'Fundamentos']);
        DB::table('asistencia')->insert(['id_asistencia' => 1,'sesion_id' => 1,'matricula_id' => 1,'estado' => 'presente']);
    }

    private function revisar(string $modulo, array $datos, $record = null): void
    {
        app(ReglasAcademicasService::class)->validate($modulo, $datos, $record);
    }

    public function test_no_permite_aula_inactiva_en_un_horario_activo(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('horarios', ['seccion_id' => 1,'aula_id' => 3,'dia_semana' => 1,
            'hora_inicio' => '08:00','hora_fin' => '10:00','estado' => 'activo']);
    }
    public function test_no_permite_aula_con_capacidad_insuficiente(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('horarios', ['seccion_id' => 1,'aula_id' => 2,'dia_semana' => 1,
            'hora_inicio' => '08:00','hora_fin' => '10:00','estado' => 'activo']);
    }
    public function test_permite_aula_activa_con_cupo_suficiente(): void
    {
        $this->revisar('horarios', ['seccion_id' => 1,'aula_id' => 1,'dia_semana' => 1,
            'hora_inicio' => '08:00','hora_fin' => '10:00','estado' => 'activo']);
        $this->assertTrue(true);
    }
    public function test_no_permite_evaluacion_fuera_del_periodo(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('evaluaciones', ['seccion_id' => 1,'titulo' => 'Parcial 2',
            'ponderacion' => 40,'fecha_evaluacion' => '2027-01-15','estado' => 'activa']);
    }
    public function test_no_permite_mover_evaluacion_con_notas_a_otra_seccion(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('evaluaciones', ['seccion_id' => 2,'titulo' => 'Parcial',
            'ponderacion' => 30,'fecha_evaluacion' => '2026-10-15','estado' => 'activa'], Evaluacion::findOrFail(1));
    }
    public function test_permite_nueva_evaluacion_en_periodo(): void
    {
        $this->revisar('evaluaciones', ['seccion_id' => 1,'titulo' => 'Final',
            'ponderacion' => 40,'fecha_evaluacion' => '2026-11-15','estado' => 'activa']);
        $this->assertTrue(true);
    }
    public function test_no_permite_sesion_fuera_del_periodo(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('sesiones', ['seccion_id' => 1,'fecha' => '2027-01-15','tema' => 'Cierre']);
    }
    public function test_no_permite_cambiar_fecha_de_sesion_con_asistencias(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('sesiones', ['seccion_id' => 1,'fecha' => '2026-10-12','tema' => 'Cambio'], SesionClase::findOrFail(1));
    }
    public function test_no_permite_asistencia_de_matricula_retirada(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('asistencias', ['sesion_id' => 1,'matricula_id' => 2,'estado' => 'presente']);
    }
    public function test_no_permite_asistencia_anterior_a_la_fecha_de_matricula(): void
    {
        $this->expectException(ValidationException::class);
        $this->revisar('asistencias', ['sesion_id' => 1,'matricula_id' => 3,'estado' => 'presente']);
    }
}
