<?php

namespace Tests\Feature;

use App\Http\Controllers\ModuleController;
use App\Http\Requests\ModuleRequest;
use App\Services\ReglasAcademicasService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

/** Pruebas en SQLite :memory: configurado en phpunit.xml. */
class ReglasFormularioLabTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('periodo', static function (Blueprint $t) {
            $t->bigIncrements('id_periodo');
            $t->date('fecha_inicio');
            $t->date('fecha_fin');
        });
        Schema::create('aula', static function (Blueprint $t) {
            $t->bigIncrements('id_aula');
            $t->unsignedSmallInteger('capacidad');
            $t->string('estado');
        });
        Schema::create('seccion', static function (Blueprint $t) {
            $t->bigIncrements('id_seccion');
            $t->unsignedBigInteger('periodo_id');
            $t->unsignedBigInteger('docente_id');
            $t->string('estado');
            $t->unsignedSmallInteger('cupo_maximo');
        });
        Schema::create('horario', static function (Blueprint $t) {
            $t->bigIncrements('id_horario');
            $t->unsignedBigInteger('seccion_id');
            $t->unsignedBigInteger('aula_id');
            $t->unsignedTinyInteger('dia_semana');
            $t->time('hora_inicio');
            $t->time('hora_fin');
            $t->string('estado');
        });
        DB::table('periodo')->insert(['id_periodo' => 1, 'fecha_inicio' => '2026-08-01', 'fecha_fin' => '2026-12-18']);
        DB::table('aula')->insert(['id_aula' => 1, 'capacidad' => 35, 'estado' => 'activo']);
        DB::table('seccion')->insert(['id_seccion' => 1, 'periodo_id' => 1, 'docente_id' => 1, 'estado' => 'abierta', 'cupo_maximo' => 25]);
    }

    private function horario(string $inicio, string $fin): void
    {
        $data = ['seccion_id' => 1, 'aula_id' => 1, 'dia_semana' => 1,
            'hora_inicio' => $inicio, 'hora_fin' => $fin, 'estado' => 'activo'];
        app(ReglasAcademicasService::class)->validate('horarios', $data);
    }

    public function test_rechaza_horario_de_un_minuto(): void
    {
        $this->expectException(ValidationException::class);
        $this->horario('07:00', '07:01');
    }

    public function test_acepta_una_hora_exacta(): void
    {
        $this->horario('07:00', '08:00');
        $this->assertTrue(true);
    }

    public function test_rechaza_horario_de_mas_de_cinco_horas(): void
    {
        $this->expectException(ValidationException::class);
        $this->horario('07:00', '12:01');
    }

    public function test_acepta_cinco_horas_exactas(): void
    {
        $this->horario('07:00', '12:00');
        $this->assertTrue(true);
    }

    private function rulesFor(string $module): array
    {
        $request = new class extends ModuleRequest {
            protected function action(): string
            {
                return 'create';
            }
        };
        $request->setRouteResolver(fn () => new class ($module) {
            public function __construct(private string $module)
            {
            }
            public function parameter(string $key): ?string
            {
                return $key === 'module' ? $this->module : null;
            }
        });
        return $request->rules();
    }

    public function test_aula_fuera_de_rango_rechazada(): void
    {
        $rules = $this->rulesFor('aulas');
        foreach ([1, 61] as $capacity) {
            $this->assertTrue(Validator::make([
                'nombre' => 'Aula Prueba', 'tipo' => 'fisica', 'capacidad' => $capacity,
            ], $rules)->fails());
        }
    }

    public function test_aula_en_rango_aceptada(): void
    {
        $rules = $this->rulesFor('aulas');
        foreach ([5, 30, 60] as $capacity) {
            $this->assertFalse(Validator::make([
                'nombre' => 'Aula Prueba', 'tipo' => 'fisica', 'capacidad' => $capacity,
            ], $rules)->fails());
        }
    }

    public function test_fecha_matricula_enviada_por_el_usuario_es_rechazada(): void
    {
        $rules = $this->rulesFor('matriculas');
        // Solo se comprueba la regla; faltan las tablas relacionadas en esta prueba.
        $this->assertContains('prohibited', $rules['fecha_matricula']);
        $this->assertContains('prohibited', $rules['precio_aplicado']);
    }

    public function test_matricula_nueva_usa_fecha_del_servidor(): void
    {
        $reflection = new ReflectionMethod(ModuleController::class, 'applyDefaults');
        $controller = app(ModuleController::class);
        $output = $reflection->invoke($controller, ['fecha_matricula' => '2010-01-01'], 'matriculas', true);
        $this->assertSame(now()->toDateString(), $output['fecha_matricula']);
    }

    public function test_usuario_nuevo_elige_rol_en_el_formulario(): void
    {
        $field = collect(config('modulos.items.usuarios.fields'))->firstWhere('name', 'rol_id');
        $this->assertSame('relation', $field['type']);
        $this->assertSame('roles', $field['module']);
    }
}
