<?php

namespace Tests\Feature;

use App\Models\Matricula;
use App\Models\User;
use App\Services\AutorizacionAcademicaService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PermisosYAccesoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tablas efímeras en SQLite :memory:, nunca sobre MariaDB operativa.
        foreach (
            ['nota', 'evaluacion', 'matricula', 'seccion', 'estudiante', 'docente',
                  'usuario_rol', 'rol', 'usuario', 'persona'] as $name
        ) {
            Schema::dropIfExists($name);
        }
        Schema::create('persona', function (Blueprint $t): void {
            $t->bigIncrements('id_persona');
            $t->string('tipo_persona');
            $t->string('estado')->default('activo');
            $t->timestamps();
        });
        Schema::create('usuario', function (Blueprint $t): void {
            $t->bigIncrements('id_usuario');
            $t->unsignedBigInteger('persona_id')->unique();
            $t->string('nombre_usuario');
            $t->string('password');
            $t->string('estado');
            $t->timestamps();
        });
        Schema::create('rol', function (Blueprint $t): void {
            $t->bigIncrements('id_rol');
            $t->string('codigo');
            $t->string('descripcion');
            $t->string('estado');
        });
        Schema::create('usuario_rol', function (Blueprint $t): void {
            $t->bigIncrements('id_usuario_rol');
            $t->unsignedBigInteger('usuario_id');
            $t->unsignedBigInteger('rol_id');
            $t->string('estado');
            $t->dateTime('asignado_en')->nullable();
        });
        Schema::create('docente', function (Blueprint $t): void {
            $t->unsignedBigInteger('id_persona')->primary();
            $t->string('especialidad')->nullable();
            $t->string('estado')->default('activo');
        });
        Schema::create('estudiante', function (Blueprint $t): void {
            $t->unsignedBigInteger('id_persona')->primary();
            $t->string('codigo_estudiante')->nullable();
            $t->string('estado')->default('activo');
        });
        Schema::create('seccion', function (Blueprint $t): void {
            $t->bigIncrements('id_seccion');
            $t->unsignedBigInteger('docente_id');
        });
        Schema::create('matricula', function (Blueprint $t): void {
            $t->bigIncrements('id_matricula');
            $t->unsignedBigInteger('estudiante_id');
            $t->unsignedBigInteger('seccion_id');
        });
        Schema::create('evaluacion', function (Blueprint $t): void {
            $t->bigIncrements('id_evaluacion');
            $t->unsignedBigInteger('seccion_id');
        });
        Schema::create('nota', function (Blueprint $t): void {
            $t->bigIncrements('id_nota');
            $t->unsignedBigInteger('evaluacion_id');
            $t->unsignedBigInteger('matricula_id');
            $t->unsignedBigInteger('seccion_id');
            $t->decimal('calificacion', 5, 2);
        });

        DB::table('rol')->insert([
            ['id_rol' => 1, 'codigo' => 'ADMIN', 'descripcion' => 'Admin', 'estado' => 'activo'],
            ['id_rol' => 2, 'codigo' => 'DOCENTE', 'descripcion' => 'Docente', 'estado' => 'activo'],
            ['id_rol' => 3, 'codigo' => 'ALUMNO', 'descripcion' => 'Alumno', 'estado' => 'activo'],
        ]);
        foreach ([1 => 1, 2 => 2, 3 => 2, 4 => 3, 5 => 3] as $userId => $roleId) {
            // Herencia: cada usuario tiene su persona (mismo id para simplificar la prueba).
            DB::table('persona')->insert([
                'id_persona' => $userId, 'tipo_persona' => $roleId === 3 ? 'ESTUDIANTE' : 'EMPLEADO', 'estado' => 'activo',
            ]);
            DB::table('usuario')->insert([
                'id_usuario' => $userId, 'persona_id' => $userId, 'nombre_usuario' => 'demo' . $userId,
                'password' => 'dummy-password-hash', 'estado' => 'activo',
            ]);
            DB::table('usuario_rol')->insert([
                'usuario_id' => $userId, 'rol_id' => $roleId, 'estado' => 'activo',
            ]);
        }
        DB::table('docente')->insert([
            ['id_persona' => 2],['id_persona' => 3],
        ]);
        DB::table('estudiante')->insert([
            ['id_persona' => 4],['id_persona' => 5],
        ]);
        DB::table('seccion')->insert([
            ['id_seccion' => 1,'docente_id' => 2],['id_seccion' => 2,'docente_id' => 3],
        ]);
        DB::table('matricula')->insert([
            ['id_matricula' => 1,'seccion_id' => 1,'estudiante_id' => 4],
            ['id_matricula' => 2,'seccion_id' => 2,'estudiante_id' => 5],
        ]);
        DB::table('evaluacion')->insert([
            ['id_evaluacion' => 1,'seccion_id' => 1],['id_evaluacion' => 2,'seccion_id' => 2],
        ]);
        DB::table('nota')->insert([
            ['id_nota' => 1,'evaluacion_id' => 1,'matricula_id' => 1,'seccion_id' => 1,'calificacion' => 16],
            ['id_nota' => 2,'evaluacion_id' => 2,'matricula_id' => 2,'seccion_id' => 2,'calificacion' => 14],
        ]);
    }

    public function test_usuario_desactivado_pierde_sesion(): void
    {
        $this->actingAs(User::findOrFail(1));
        DB::table('usuario')->where('id_usuario', 1)->update(['estado' => 'inactivo']);
        $this->get('/modulos/roles')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_rol_desactivado_pierde_sesion(): void
    {
        $this->actingAs(User::findOrFail(1));
        DB::table('rol')->where('id_rol', 1)->update(['estado' => 'inactivo']);
        $this->get('/modulos/roles')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_rol_inactivo_no_otorga_permisos(): void
    {
        $user = User::findOrFail(1);
        DB::table('rol')->where('id_rol', 1)->update(['estado' => 'inactivo']);
        $user->unsetRelation('roles');
        $this->assertFalse(app(AutorizacionAcademicaService::class)->can($user, 'roles', 'view'));
    }

    public function test_selector_de_docentes_solo_ofrece_usuarios_docentes(): void
    {
        $this->actingAs(User::findOrFail(1));
        $this->get('/modulos/docentes')->assertOk()
            ->assertViewHas('relations', function (array $rels): bool {
                $ids = $rels['usuario_id']->pluck('id_usuario')->all();
                return in_array(2, $ids, true) && in_array(3, $ids, true)
                    && ! in_array(1, $ids, true) && ! in_array(4, $ids, true);
            });
    }

    public function test_selector_de_estudiantes_solo_ofrece_usuarios_alumnos(): void
    {
        $this->actingAs(User::findOrFail(1));
        $this->get('/modulos/estudiantes')->assertOk()
            ->assertViewHas('relations', function (array $rels): bool {
                $ids = $rels['usuario_id']->pluck('id_usuario')->all();
                return in_array(4, $ids, true) && in_array(5, $ids, true)
                    && ! in_array(1, $ids, true) && ! in_array(2, $ids, true);
            });
    }

    public function test_servidor_rechaza_crear_docente_con_usuario_alumno(): void
    {
        $this->actingAs(User::findOrFail(1));
        $this->post('/modulos/docentes', ['usuario_id' => 4,'especialidad' => 'Prueba', 'estado' => 'activo'])
            ->assertSessionHasErrors('usuario_id');
        $this->assertSame(2, DB::table('docente')->count());
    }

    public function test_servidor_rechaza_crear_estudiante_con_usuario_docente(): void
    {
        $this->actingAs(User::findOrFail(1));
        $this->post('/modulos/estudiantes', ['usuario_id' => 2,'codigo_estudiante' => 'PRUEBA-1', 'estado' => 'activo'])
            ->assertSessionHasErrors('usuario_id');
        $this->assertSame(2, DB::table('estudiante')->count());
    }

    public function test_docente_no_puede_modificar_nota_de_otra_seccion(): void
    {
        $this->actingAs(User::findOrFail(2));
        $this->put('/modulos/notas/2', [
            'evaluacion_id' => 2,'matricula_id' => 2,'calificacion' => 20,
        ])->assertForbidden();
        $this->assertEquals(14, DB::table('nota')->where('id_nota', 2)->value('calificacion'));
    }

    public function test_alumno_no_puede_editar_notas_ajenas(): void
    {
        $this->actingAs(User::findOrFail(4));
        $this->put('/modulos/notas/2', [
            'evaluacion_id' => 2,'matricula_id' => 2,'calificacion' => 20,
        ])->assertForbidden();
    }

    public function test_alumno_solo_consulta_sus_matriculas(): void
    {
        $user = User::findOrFail(4);
        $query = app(AutorizacionAcademicaService::class)
            ->scopedQuery(Matricula::query(), 'matriculas', $user);
        $this->assertSame([1], $query->pluck('id_matricula')->all());
    }

    public function test_docente_solo_consulta_matriculas_de_sus_secciones(): void
    {
        $user = User::findOrFail(2);
        $query = app(AutorizacionAcademicaService::class)
            ->scopedQuery(Matricula::query(), 'matriculas', $user);
        $this->assertSame([1], $query->pluck('id_matricula')->all());
    }
}
