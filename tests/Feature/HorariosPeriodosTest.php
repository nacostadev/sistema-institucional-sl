<?php

namespace Tests\Feature;

use App\Models\Horario;
use App\Services\ReglasAcademicasService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Solo SQLite :memory:; nunca altera el MariaDB del instituto. */
class HorariosPeriodosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('periodo', static function (Blueprint $t): void {
            $t->bigIncrements('id_periodo');
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
        });
        Schema::create('aula', static function (Blueprint $t): void {
            $t->bigIncrements('id_aula');
            $t->unsignedSmallInteger('capacidad');
            $t->string('estado');
        });
        Schema::create('seccion', static function (Blueprint $t): void {
            $t->bigIncrements('id_seccion');
            $t->unsignedBigInteger('periodo_id');
            $t->unsignedBigInteger('docente_id');
            $t->string('estado');
            $t->unsignedSmallInteger('cupo_maximo');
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

        DB::table('periodo')->insert([
            ['id_periodo' => 1,'fecha_inicio' => '2026-03-01','fecha_fin' => '2026-06-30'],
            ['id_periodo' => 2,'fecha_inicio' => '2026-07-01','fecha_fin' => '2026-12-15'],
            ['id_periodo' => 3,'fecha_inicio' => '2026-05-01','fecha_fin' => '2026-08-31'],
        ]);
        DB::table('aula')->insert([
            ['id_aula' => 1,'capacidad' => 35,'estado' => 'activo'],
            ['id_aula' => 2,'capacidad' => 35,'estado' => 'activo'],
        ]);
        DB::table('seccion')->insert([
            ['id_seccion' => 1,'periodo_id' => 1,'docente_id' => 1,'estado' => 'abierta','cupo_maximo' => 25],
            ['id_seccion' => 2,'periodo_id' => 2,'docente_id' => 1,'estado' => 'abierta','cupo_maximo' => 25],
            ['id_seccion' => 3,'periodo_id' => 3,'docente_id' => 2,'estado' => 'abierta','cupo_maximo' => 25],
            ['id_seccion' => 4,'periodo_id' => 3,'docente_id' => 1,'estado' => 'abierta','cupo_maximo' => 25],
        ]);
        DB::table('horario')->insert([
            'id_horario' => 1,'seccion_id' => 1,'aula_id' => 1,
            'dia_semana' => 1,'hora_inicio' => '09:00:00','hora_fin' => '11:00:00','estado' => 'activo',
        ]);
    }

    private function datos(array $cambios = []): array
    {
        return array_replace([
            'seccion_id' => 2,'aula_id' => 1,'dia_semana' => 1,
            'hora_inicio' => '09:00','hora_fin' => '11:00','estado' => 'activo',
        ], $cambios);
    }

    public function test_permite_misma_aula_y_docente_en_periodos_que_no_se_cruzan(): void
    {
        $datos = $this->datos();
        app(ReglasAcademicasService::class)->validate('horarios', $datos);
        $this->assertSame(2, $datos['seccion_id']);
    }

    public function test_bloquea_cruce_de_aula_en_periodos_superpuestos(): void
    {
        $datos = $this->datos(['seccion_id' => 3]);
        $this->expectException(ValidationException::class);
        app(ReglasAcademicasService::class)->validate('horarios', $datos);
    }

    public function test_bloquea_cruce_de_docente_en_periodos_superpuestos(): void
    {
        $datos = $this->datos(['seccion_id' => 4,'aula_id' => 2]);
        $this->expectException(ValidationException::class);
        app(ReglasAcademicasService::class)->validate('horarios', $datos);
    }

    public function test_permite_guardar_horario_sin_cruzarse_con_el_mismo_registro(): void
    {
        $datos = $this->datos(['seccion_id' => 1]);
        app(ReglasAcademicasService::class)->validate('horarios', $datos, Horario::findOrFail(1));
        $this->assertSame(1, $datos['seccion_id']);
    }

    public function test_desactivacion_no_bloqueada_por_un_cruce_anterior(): void
    {
        $datos = $this->datos(['seccion_id' => 3,'estado' => 'inactivo']);
        app(ReglasAcademicasService::class)->validate('horarios', $datos);
        $this->assertSame('inactivo', $datos['estado']);
    }

    public function test_rechaza_hora_final_anterior_a_la_inicial(): void
    {
        $datos = $this->datos(['hora_inicio' => '11:00','hora_fin' => '09:00']);
        $this->expectException(ValidationException::class);
        app(ReglasAcademicasService::class)->validate('horarios', $datos);
    }
}
