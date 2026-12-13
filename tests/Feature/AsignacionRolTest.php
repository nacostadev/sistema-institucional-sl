<?php

namespace Tests\Feature;

use App\Http\Controllers\ModuleController;
use App\Http\Requests\ModuleRequest;
use App\Models\UsuarioRol;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use Tests\TestCase;

/** Reasignación de rol desde el módulo «Asignaciones de rol» (SQLite :memory:). */
class AsignacionRolTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['audit_logs', 'usuario_rol', 'rol'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
        Schema::create('rol', static function (Blueprint $t): void {
            $t->bigIncrements('id_rol');
            $t->string('codigo');
            $t->string('descripcion');
            $t->string('estado');
        });
        Schema::create('usuario_rol', static function (Blueprint $t): void {
            $t->bigIncrements('id_usuario_rol');
            $t->unsignedBigInteger('usuario_id');
            $t->unsignedBigInteger('rol_id');
            $t->string('estado');
            $t->dateTime('asignado_en')->nullable();
        });
        Schema::create('audit_logs', static function (Blueprint $t): void {
            $t->bigIncrements('id_log');
            $t->unsignedBigInteger('actor_usuario_id')->nullable();
            $t->string('tabla');
            $t->string('registro_id')->nullable();
            $t->string('accion');
            $t->text('valores_anteriores')->nullable();
            $t->text('valores_nuevos')->nullable();
            $t->string('ip_origen')->nullable();
            $t->text('user_agent')->nullable();
            $t->dateTime('creado_en')->nullable();
        });
        DB::table('rol')->insert([
            ['id_rol' => 3, 'codigo' => 'DOCENTE', 'descripcion' => 'Docente', 'estado' => 'activo'],
            ['id_rol' => 4, 'codigo' => 'ALUMNO', 'descripcion' => 'Alumno', 'estado' => 'activo'],
        ]);
    }

    private function invocar(string $metodo, array $args): mixed
    {
        $reflection = new ReflectionMethod(ModuleController::class, $metodo);

        return $reflection->invoke(app(ModuleController::class), ...$args);
    }

    public function test_nueva_asignacion_activa_inactiva_el_rol_anterior(): void
    {
        $anterior = UsuarioRol::query()->create(['usuario_id' => 50, 'rol_id' => 4, 'estado' => 'activo', 'asignado_en' => now()]);

        $nombre = $this->invocar('inactivarRolActivo', [50, ['usuario_id' => 50, 'rol_id' => 3, 'estado' => 'activo']]);

        $this->assertSame('Alumno', $nombre);
        $this->assertSame('inactivo', $anterior->fresh()->estado);
    }

    public function test_asignacion_inactiva_no_toca_el_rol_vigente(): void
    {
        $vigente = UsuarioRol::query()->create(['usuario_id' => 51, 'rol_id' => 4, 'estado' => 'activo', 'asignado_en' => now()]);

        $this->assertNull($this->invocar('inactivarRolActivo', [51, ['usuario_id' => 51, 'rol_id' => 3, 'estado' => 'inactivo']]));
        $this->assertSame('activo', $vigente->fresh()->estado);
    }

    public function test_reactivar_una_asignacion_inactiva_las_demas_pero_no_a_si_misma(): void
    {
        $vieja = UsuarioRol::query()->create(['usuario_id' => 52, 'rol_id' => 3, 'estado' => 'inactivo', 'asignado_en' => now()]);
        $actual = UsuarioRol::query()->create(['usuario_id' => 52, 'rol_id' => 4, 'estado' => 'activo', 'asignado_en' => now()]);

        $this->invocar('inactivarRolActivo', [52, ['rol_id' => 3, 'estado' => 'activo'], $vieja->getKey()]);

        $this->assertSame('inactivo', $actual->fresh()->estado);
        $this->assertSame('inactivo', $vieja->fresh()->estado); // su estado lo cambia luego el update
    }

    public function test_fecha_de_asignacion_la_fija_el_servidor(): void
    {
        $creado = $this->invocar('applyDefaults', [['usuario_id' => 1, 'rol_id' => 3], 'asignaciones-rol', true]);
        $this->assertNotNull($creado['asignado_en']);

        $editado = $this->invocar('applyDefaults', [['rol_id' => 3], 'asignaciones-rol', false]);
        $this->assertArrayNotHasKey('asignado_en', $editado);
    }

    public function test_formulario_no_acepta_fecha_ni_cambio_de_usuario_al_editar(): void
    {
        $this->assertContains('prohibited', $this->reglas('create')['asignado_en']);
        $this->assertContains('prohibited', $this->reglas('update')['usuario_id']);
        $this->assertContains('required', $this->reglas('create')['usuario_id']);
    }

    private function reglas(string $accion): array
    {
        $request = new class ($accion) extends ModuleRequest {
            public function __construct(private string $accionPrueba)
            {
                parent::__construct();
            }

            protected function action(): string
            {
                return $this->accionPrueba;
            }
        };
        $request->setRouteResolver(fn () => new class {
            public function parameter(string $key): mixed
            {
                return $key === 'module' ? 'asignaciones-rol' : null;
            }
        });

        return $request->rules();
    }
}
