<?php

namespace Tests\Feature;

use App\Models\CargoAdicional;
use App\Models\Matricula;
use App\Models\Seccion;
use App\Services\ReglasAcademicasService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Base SQLite :memory: configurada en phpunit.xml. Nunca modifica MariaDB operativa. */
class IntegridadAcademicaYCargosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('estudiante', static function (Blueprint $t): void {
            $t->bigIncrements('id_persona');
            $t->string('estado');
        });
        Schema::create('docente', static function (Blueprint $t): void {
            $t->bigIncrements('id_persona');
            $t->string('estado');
        });
        Schema::create('costo', static function (Blueprint $t): void {
            $t->bigIncrements('id_costo');
            $t->string('estado');
            $t->string('categoria');
            $t->decimal('monto', 10, 2);
        });
        Schema::create('curso', static function (Blueprint $t): void {
            $t->bigIncrements('id_curso');
            $t->unsignedBigInteger('costo_id');
            $t->string('estado');
        });
        Schema::create('periodo', static function (Blueprint $t): void {
            $t->bigIncrements('id_periodo');
            $t->date('fecha_inicio');
            $t->string('estado');
        });
        Schema::create('docente_habilitacion', static function (Blueprint $t): void {
            $t->bigIncrements('id_habilitacion');
            $t->unsignedBigInteger('docente_id');
            $t->unsignedBigInteger('curso_id');
            $t->boolean('habilitado');
        });
        Schema::create('seccion', static function (Blueprint $t): void {
            $t->bigIncrements('id_seccion');
            $t->unsignedBigInteger('curso_id');
            $t->unsignedBigInteger('periodo_id');
            $t->unsignedBigInteger('docente_id');
            $t->string('estado');
            $t->unsignedSmallInteger('cupo_maximo');
        });
        Schema::create('matricula', static function (Blueprint $t): void {
            $t->bigIncrements('id_matricula');
            $t->unsignedBigInteger('estudiante_id');
            $t->unsignedBigInteger('seccion_id');
            $t->decimal('precio_aplicado', 10, 2);
            $t->string('estado');
        });
        Schema::create('cargo_adicional', static function (Blueprint $t): void {
            $t->bigIncrements('id_cargo');
            $t->unsignedBigInteger('estudiante_id');
            $t->unsignedBigInteger('periodo_id');
            $t->unsignedBigInteger('costo_id');
            $t->string('referencia_interna');
            $t->decimal('monto_aplicado', 10, 2);
            $t->date('fecha_cargo');
            $t->string('estado');
        });
        Schema::create('pago', static function (Blueprint $t): void {
            $t->bigIncrements('id_pago');
            $t->unsignedBigInteger('matricula_id');
            $t->unsignedBigInteger('cargo_id')->nullable();
            $t->decimal('monto', 10, 2);
            $t->string('estado');
        });

        DB::table('estudiante')->insert(['id_persona' => 1, 'estado' => 'activo']);
        DB::table('docente')->insert(['id_persona' => 1, 'estado' => 'activo']);
        DB::table('costo')->insert([
            ['id_costo' => 1,'estado' => 'activo','categoria' => 'curso','monto' => 250],
            ['id_costo' => 2,'estado' => 'inactivo','categoria' => 'otro','monto' => 60],
        ]);
        DB::table('curso')->insert([
            ['id_curso' => 1,'costo_id' => 1,'estado' => 'activo'],
            ['id_curso' => 2,'costo_id' => 1,'estado' => 'activo'],
        ]);
        DB::table('periodo')->insert(['id_periodo' => 1,'fecha_inicio' => '2026-03-01','estado' => 'activo']);
        DB::table('docente_habilitacion')->insert([
            ['id_habilitacion' => 1,'docente_id' => 1,'curso_id' => 1,'habilitado' => 1],
            ['id_habilitacion' => 2,'docente_id' => 1,'curso_id' => 2,'habilitado' => 1],
        ]);
        DB::table('seccion')->insert([
            'id_seccion' => 1,'curso_id' => 1,'periodo_id' => 1,'docente_id' => 1,
            'estado' => 'abierta','cupo_maximo' => 5,
        ]);
        DB::table('matricula')->insert([
            'id_matricula' => 1,'estudiante_id' => 1,'seccion_id' => 1,
            'precio_aplicado' => 250,'estado' => 'formalizada',
        ]);
        DB::table('cargo_adicional')->insert([
            'id_cargo' => 1,'estudiante_id' => 1,'periodo_id' => 1,'costo_id' => 1,
            'referencia_interna' => 'CARGO-1','monto_aplicado' => 100,
            'fecha_cargo' => '2026-03-05','estado' => 'pendiente',
        ]);
    }

    private function servicio(): ReglasAcademicasService
    {
        return app(ReglasAcademicasService::class);
    }

    private function datosSeccion(array $extra = []): array
    {
        return array_replace([
            'curso_id' => 1,'periodo_id' => 1,'docente_id' => 1,
            'nombre' => 'A','cupo_maximo' => 5,'estado' => 'abierta',
        ], $extra);
    }

    private function datosCargo(array $extra = []): array
    {
        return array_replace([
            'estudiante_id' => 1,'periodo_id' => 1,'costo_id' => 1,
            'referencia_interna' => 'CARGO-1','monto_aplicado' => 100,
            'fecha_cargo' => '2026-03-05','estado' => 'pendiente',
        ], $extra);
    }

    public function test_seccion_no_cambia_curso_con_matriculados(): void
    {
        $payload = $this->datosSeccion(['curso_id' => 2]);
        $this->expectException(ValidationException::class);
        $this->servicio()->validate('secciones', $payload, Seccion::findOrFail(1));
    }

    public function test_seccion_no_reduce_cupo_por_debajo_del_alumnado(): void
    {
        $payload = $this->datosSeccion(['cupo_maximo' => 0]);
        $this->expectException(ValidationException::class);
        $this->servicio()->validate('secciones', $payload, Seccion::findOrFail(1));
    }

    public function test_seccion_con_matriculas_vigentes_no_se_cancela_por_accion_generica(): void
    {
        $this->expectException(ValidationException::class);
        $this->servicio()->validateCancellation('secciones', Seccion::findOrFail(1));
    }

    public function test_docente_inactivo_no_se_asigna_a_seccion(): void
    {
        DB::table('docente')->where('id_persona', 1)->update(['estado' => 'inactivo']);
        $payload = $this->datosSeccion();
        $this->expectException(ValidationException::class);
        $this->servicio()->validate('secciones', $payload);
    }

    public function test_cargo_nuevo_exige_tarifa_activa(): void
    {
        $payload = $this->datosCargo(['costo_id' => 2]);
        $this->expectException(ValidationException::class);
        $this->servicio()->validate('cargos', $payload);
    }

    public function test_cargo_no_puede_marcarse_pagado_sin_pagos_validados(): void
    {
        $payload = $this->datosCargo(['estado' => 'pagado']);
        $this->expectException(ValidationException::class);
        $this->servicio()->validate('cargos', $payload, CargoAdicional::findOrFail(1));
    }

    public function test_cargo_no_cambia_importe_despues_de_recibir_pago_validado(): void
    {
        DB::table('pago')->insert(['id_pago' => 1,'matricula_id' => 1,'cargo_id' => 1,'monto' => 60,'estado' => 'validado']);
        $payload = $this->datosCargo(['monto_aplicado' => 120]);
        $this->expectException(ValidationException::class);
        $this->servicio()->validate('cargos', $payload, CargoAdicional::findOrFail(1));
    }

    public function test_cargo_con_pagos_validados_no_se_anula_por_accion_generica(): void
    {
        DB::table('pago')->insert(['id_pago' => 1,'matricula_id' => 1,'cargo_id' => 1,'monto' => 60,'estado' => 'validado']);
        $this->expectException(ValidationException::class);
        $this->servicio()->validateCancellation('cargos', CargoAdicional::findOrFail(1));
    }

    public function test_cargo_puede_marcarse_pagado_cuando_estan_abonados_los_100(): void
    {
        DB::table('pago')->insert(['id_pago' => 1,'matricula_id' => 1,'cargo_id' => 1,'monto' => 100,'estado' => 'validado']);
        $payload = $this->datosCargo(['estado' => 'pagado']);
        $this->servicio()->validate('cargos', $payload, CargoAdicional::findOrFail(1));
        $this->assertSame('pagado', $payload['estado']);
    }

    public function test_matricula_no_puede_anularse_por_eliminacion_generica_con_pagos(): void
    {
        DB::table('pago')->insert(['id_pago' => 1,'matricula_id' => 1,'cargo_id' => null,'monto' => 250,'estado' => 'validado']);
        $this->expectException(ValidationException::class);
        $this->servicio()->validateCancellation('matriculas', Matricula::findOrFail(1));
    }

    public function test_seccion_cerrada_permite_anular_matricula_sin_cambiar_precio(): void
    {
        DB::table('seccion')->where('id_seccion', 1)->update(['estado' => 'cerrada']);
        $payload = ['estudiante_id' => 1,'seccion_id' => 1,'estado' => 'anulada','precio_aplicado' => 10];
        $this->servicio()->validate('matriculas', $payload, Matricula::findOrFail(1));
        $this->assertEquals(250, $payload['precio_aplicado']);
    }

    public function test_nueva_matricula_aplica_precio_institucional_no_el_enviado(): void
    {
        DB::table('estudiante')->insert(['id_persona' => 2, 'estado' => 'activo']);
        $payload = ['estudiante_id' => 2,'seccion_id' => 1,'estado' => 'formalizada','precio_aplicado' => 1];
        $this->servicio()->validate('matriculas', $payload);
        $this->assertEquals(250, $payload['precio_aplicado']);
    }
}
