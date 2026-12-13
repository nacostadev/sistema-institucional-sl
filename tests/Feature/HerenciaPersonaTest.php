<?php

namespace Tests\Feature;

use App\Models\Cargo;
use App\Models\Docente;
use App\Models\Empleado;
use App\Models\Estudiante;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Herencia persona → empleado/estudiante → docente, en SQLite :memory:. */
class HerenciaPersonaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['seguridad.pii_hmac_key' => 'test-hmac-key']);

        foreach (['docente', 'estudiante', 'empleado', 'cargo', 'usuario', 'persona'] as $tabla) {
            Schema::dropIfExists($tabla);
        }

        Schema::create('persona', function (Blueprint $t) {
            $t->bigIncrements('id_persona');
            $t->string('tipo_persona', 20);
            $t->string('tipo_documento', 20)->default('DNI');
            $t->text('dni_cifrado')->nullable();
            $t->char('dni_hash', 64)->nullable()->unique();
            $t->text('correo_cifrado');
            $t->char('correo_hash', 64)->unique();
            $t->text('nombres_cifrados')->nullable();
            $t->text('apellidos_cifrados')->nullable();
            $t->text('telefono_cifrado')->nullable();
            $t->date('fecha_nacimiento')->nullable();
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        Schema::create('usuario', function (Blueprint $t) {
            $t->bigIncrements('id_usuario');
            $t->unsignedBigInteger('persona_id')->unique();
            $t->string('nombre_usuario', 80)->unique();
            $t->string('password');
            $t->rememberToken();
            $t->dateTime('ultimo_acceso_en')->nullable();
            $t->dateTime('password_actualizado_en')->nullable();
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        Schema::create('cargo', function (Blueprint $t) {
            $t->bigIncrements('id_cargo');
            $t->string('codigo', 30)->unique();
            $t->string('nombre', 120);
            $t->string('descripcion')->nullable();
            $t->boolean('es_docente')->default(false);
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        Schema::create('empleado', function (Blueprint $t) {
            $t->unsignedBigInteger('id_persona')->primary();
            $t->string('tipo_persona', 20)->default('EMPLEADO');
            $t->unsignedBigInteger('cargo_id');
            $t->string('codigo_empleado', 40)->unique();
            $t->date('fecha_ingreso');
            $t->date('fecha_cese')->nullable();
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        Schema::create('docente', function (Blueprint $t) {
            $t->unsignedBigInteger('id_persona')->primary();
            $t->string('especialidad', 160);
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        Schema::create('estudiante', function (Blueprint $t) {
            $t->unsignedBigInteger('id_persona')->primary();
            $t->string('tipo_persona', 20)->default('ESTUDIANTE');
            $t->string('codigo_estudiante', 40)->unique();
            $t->date('fecha_ingreso')->nullable();
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
    }

    private function usuario(string $nombre, string $correo, string $tipo = Persona::EMPLEADO): User
    {
        return User::create([
            'nombre_usuario' => $nombre, 'tipo_persona' => $tipo, 'dni' => '4' . substr(md5($nombre), 0, 7),
            'correo' => $correo, 'nombres' => 'Ana', 'apellidos' => 'Prueba',
            'password' => 'secret-password', 'estado' => 'activo',
        ]);
    }

    public function test_crear_usuario_crea_su_persona_con_los_datos_cifrados(): void
    {
        $user = $this->usuario('ana', 'ANA@example.test', Persona::ESTUDIANTE);

        $this->assertNotNull($user->persona_id);
        $persona = DB::table('persona')->where('id_persona', $user->persona_id)->first();
        $this->assertSame('ESTUDIANTE', $persona->tipo_persona);
        $this->assertStringNotContainsString('ana@example.test', $persona->correo_cifrado);
        $this->assertFalse(Schema::hasColumn('usuario', 'correo_cifrado'));

        $fresh = User::findOrFail($user->getKey());
        $this->assertSame('ana@example.test', $fresh->correo);
        $this->assertSame('Ana', $fresh->nombres);
        $this->assertTrue(User::conCorreo('Ana@Example.test')->whereKey($user->getKey())->exists());
    }

    public function test_editar_datos_del_usuario_actualiza_la_misma_persona(): void
    {
        $user = $this->usuario('ana', 'ana@example.test');
        $personaId = $user->persona_id;

        $fresh = User::findOrFail($user->getKey());
        $fresh->update(['correo' => 'nuevo@example.test', 'tipo_persona' => Persona::ESTUDIANTE]);

        $this->assertSame(1, DB::table('persona')->count());
        $this->assertSame($personaId, User::findOrFail($user->getKey())->persona_id);
        $this->assertSame('nuevo@example.test', User::findOrFail($user->getKey())->correo);
        // El tipo de persona no cambia después del alta.
        $this->assertSame('EMPLEADO', DB::table('persona')->value('tipo_persona'));
    }

    public function test_registrar_docente_crea_el_empleado_con_cargo_docente(): void
    {
        $user = $this->usuario('profe', 'profe@example.test');

        $docente = Docente::create(['usuario_id' => $user->getKey(), 'especialidad' => 'Redes', 'estado' => 'activo']);

        $this->assertSame($user->persona_id, $docente->getKey());
        $empleado = Empleado::with('cargo')->findOrFail($user->persona_id);
        $this->assertSame(Cargo::DOCENTE, $empleado->cargo->codigo);
        $this->assertTrue($empleado->cargo->es_docente);
        $this->assertSame('Ana Prueba', $docente->fresh()->nombre_completo);
        $this->assertSame($user->getKey(), $docente->fresh()->usuario_id);
        $this->assertSame($docente->getKey(), $user->fresh()->docente->getKey());
    }

    public function test_empleado_con_cargo_no_docente_no_puede_ser_docente(): void
    {
        $user = $this->usuario('tesorero', 'tes@example.test');
        $cargo = Cargo::create(['codigo' => 'TESORERIA', 'nombre' => 'Tesorería', 'es_docente' => false, 'estado' => 'activo']);
        Empleado::create([
            'usuario_id' => $user->getKey(), 'cargo_id' => $cargo->getKey(),
            'codigo_empleado' => 'EMP-T', 'fecha_ingreso' => '2026-01-01', 'estado' => 'activo',
        ]);

        $this->expectException(ValidationException::class);
        Docente::create(['usuario_id' => $user->getKey(), 'especialidad' => 'x', 'estado' => 'activo']);
    }

    public function test_estudiante_comparte_la_clave_de_su_persona_y_no_puede_reasignarse(): void
    {
        $alumno = $this->usuario('alumno', 'alumno@example.test', Persona::ESTUDIANTE);
        $otro = $this->usuario('otro', 'otro@example.test', Persona::ESTUDIANTE);

        $estudiante = Estudiante::create(['usuario_id' => $alumno->getKey(), 'codigo_estudiante' => 'E-1', 'estado' => 'activo']);
        $this->assertSame($alumno->persona_id, $estudiante->getKey());

        $estudiante->update(['usuario_id' => $otro->getKey(), 'codigo_estudiante' => 'E-2']);
        $this->assertSame($alumno->persona_id, $estudiante->fresh()->getKey());
        $this->assertSame('E-2', $estudiante->fresh()->codigo_estudiante);
    }
}
