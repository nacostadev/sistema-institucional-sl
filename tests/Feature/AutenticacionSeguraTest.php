<?php

namespace Tests\Feature;

use App\Console\Commands\AsignarCorreosUsuarios;
use App\Http\Controllers\AuthController;
use App\Mail\CodigoAccesoMail;
use App\Mail\RecuperacionCuentaMail;
use App\Models\Persona;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** 2FA por correo, recuperación de cuenta y asignación de correos, en SQLite :memory:. */
class AutenticacionSeguraTest extends TestCase
{
    private const CLAVE = 'Clave-Segura-2026';
    private const CORREO = 'nacostapl@ucvvirtual.edu.pe';

    protected function setUp(): void
    {
        parent::setUp();
        config(['seguridad.pii_hmac_key' => 'test-hmac-key']);
        Artisan::call('migrate:fresh');

        Schema::create('rol', function (Blueprint $t): void {
            $t->bigIncrements('id_rol');
            $t->string('codigo', 30)->unique();
            $t->string('descripcion', 160);
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        Schema::create('usuario_rol', function (Blueprint $t): void {
            $t->bigIncrements('id_usuario_rol');
            $t->unsignedBigInteger('usuario_id');
            $t->unsignedBigInteger('rol_id');
            $t->dateTime('asignado_en')->nullable();
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        DB::table('rol')->insert(['codigo' => 'ADMIN', 'descripcion' => 'Administrador', 'estado' => 'activo']);
        Mail::fake();
    }

    private function usuario(string $nombre, string $correo = self::CORREO, string $clave = self::CLAVE): User
    {
        $user = User::create([
            'nombre_usuario' => $nombre, 'tipo_persona' => Persona::EMPLEADO, 'dni' => '4' . substr(md5($nombre), 0, 7),
            'correo' => $correo, 'nombres' => 'Ana', 'apellidos' => 'Prueba',
            'password' => $clave, 'estado' => 'activo',
        ]);
        DB::table('usuario_rol')->insert([
            'usuario_id' => $user->id_usuario, 'rol_id' => 1, 'estado' => 'activo', 'asignado_en' => now(),
        ]);

        return $user;
    }

    private function iniciarSesion(string $usuario, string $clave = self::CLAVE): ?string
    {
        $this->post(route('login.store'), ['usuario' => $usuario, 'clave' => $clave]);
        $codigo = null;
        Mail::assertSent(CodigoAccesoMail::class, function (CodigoAccesoMail $mail) use (&$codigo): bool {
            $codigo = $mail->codigo;

            return true;
        });

        return $codigo;
    }

    public function test_credenciales_validas_envian_codigo_y_no_autentican_todavia(): void
    {
        $user = $this->usuario('ana');

        $this->post(route('login.store'), ['usuario' => 'ana', 'clave' => self::CLAVE])
            ->assertRedirect(route('login.verificar'))
            ->assertSessionHas(AuthController::SESION_PENDIENTE, $user->id_usuario);

        $this->assertGuest();
        Mail::assertSent(CodigoAccesoMail::class, fn (CodigoAccesoMail $mail) => $mail->hasTo(self::CORREO)
            && preg_match('/^\d{6}$/', $mail->codigo) === 1);
        $this->assertNotSame($user->fresh()->login_codigo_hash, Mail::sent(CodigoAccesoMail::class)->first()->codigo);
    }

    public function test_codigo_correcto_completa_el_inicio_de_sesion(): void
    {
        $user = $this->usuario('ana');
        $codigo = $this->iniciarSesion('ana');

        $this->get(route('login.verificar'))->assertOk()->assertSee('na*******@ucvvirtual.edu.pe');
        $this->post(route('login.verificar.store'), ['codigo' => $codigo])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->fresh()->login_codigo_hash);
    }

    public function test_codigo_incorrecto_no_autentica_y_se_bloquea_al_agotar_intentos(): void
    {
        $this->usuario('ana');
        $codigo = $this->iniciarSesion('ana');
        $erroneo = $codigo === '000000' ? '111111' : '000000';

        for ($i = 1; $i < 5; $i++) {
            $this->post(route('login.verificar.store'), ['codigo' => $erroneo])->assertSessionHasErrors('codigo');
        }
        $this->post(route('login.verificar.store'), ['codigo' => $erroneo])
            ->assertRedirect(route('login'))->assertSessionHasErrors('usuario');

        $this->post(route('login.verificar.store'), ['codigo' => $codigo])->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_codigo_vencido_es_rechazado(): void
    {
        $this->usuario('ana');
        $codigo = $this->iniciarSesion('ana');
        $this->travel(11)->minutes();

        $this->post(route('login.verificar.store'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
        $this->assertGuest();
    }

    public function test_verificacion_sin_credenciales_previas_redirige_al_login(): void
    {
        $this->get(route('login.verificar'))->assertRedirect(route('login'));
        $this->post(route('login.verificar.store'), ['codigo' => '123456'])->assertRedirect(route('login'));
    }

    public function test_correo_compartido_identifica_la_cuenta_por_su_contrasena(): void
    {
        $this->usuario('ana');
        $luis = $this->usuario('luis', self::CORREO, 'Otra-Clave-2026!');

        $this->post(route('login.store'), ['usuario' => self::CORREO, 'clave' => 'Otra-Clave-2026!'])
            ->assertSessionHas(AuthController::SESION_PENDIENTE, $luis->id_usuario);
    }

    public function test_correo_compartido_con_misma_contrasena_exige_nombre_de_usuario(): void
    {
        $this->usuario('ana');
        $this->usuario('luis');

        $this->post(route('login.store'), ['usuario' => self::CORREO, 'clave' => self::CLAVE])
            ->assertSessionHasErrors(['usuario' => 'Este correo está asociado a varias cuentas. Ingrese su nombre de usuario.']);
        Mail::assertNothingSent();
    }

    public function test_credenciales_invalidas_no_envian_codigo(): void
    {
        $this->usuario('ana');

        $this->post(route('login.store'), ['usuario' => 'ana', 'clave' => 'incorrecta'])->assertSessionHasErrors('usuario');
        Mail::assertNothingSent();
    }

    /** R-15: 5 intentos erróneos producen bloqueo temporal con HTTP 429 y quedan en la bitácora. */
    public function test_cinco_intentos_fallidos_bloquean_con_429_y_se_registran(): void
    {
        $this->usuario('ana');

        for ($i = 1; $i <= 5; $i++) {
            $this->post(route('login.store'), ['usuario' => 'ana', 'clave' => 'incorrecta'])
                ->assertStatus(302)->assertSessionHasErrors('usuario');
        }

        // Ni siquiera la contraseña correcta pasa mientras dura el bloqueo.
        $this->post(route('login.store'), ['usuario' => 'ana', 'clave' => self::CLAVE])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertSee('Demasiados intentos');

        Mail::assertNothingSent();
        $this->assertSame(5, DB::table('audit_logs')->where('accion', 'LOGIN_FAILED')->count());
        $this->assertSame(1, DB::table('audit_logs')->where('accion', 'LOGIN_BLOCKED')->count());
    }

    /** R-15: cada intento fallido deja en seguridad.log la línea que lee el filtro de Fail2ban, sin usuario ni clave. */
    public function test_intentos_fallidos_quedan_en_el_archivo_que_lee_fail2ban(): void
    {
        $archivo = sys_get_temp_dir() . '/seguridad_test_' . uniqid() . '.log';
        config(['logging.channels.seguridad.path' => $archivo]);
        $this->usuario('ana');

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post(route('login.store'), ['usuario' => 'ana', 'clave' => 'incorrecta']);
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post(route('login.store'), ['usuario' => 'ana', 'clave' => self::CLAVE]);

        $lineas = file($archivo, FILE_IGNORE_NEW_LINES);
        unlink($archivo);
        $this->assertCount(1, $lineas);
        // Mismo patrón que el failregex de la guía de AWS (docs/GUIA_AWS.md).
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} LOGIN_FAILED ip=203\.0\.113\.7 motivo=invalid_credentials$/',
            $lineas[0]
        );
        $this->assertStringNotContainsString('ana', $lineas[0]);
        $this->assertStringNotContainsString('incorrecta', $lineas[0]);
    }

    private function solicitarRecuperacion(string $correo = self::CORREO): string
    {
        $this->post(route('password.email'), ['correo' => $correo])->assertSessionHas('status');
        $enlace = Mail::sent(RecuperacionCuentaMail::class)->last()->cuentas[0]['enlace'];

        return basename(parse_url($enlace, PHP_URL_PATH));
    }

    public function test_recuperacion_envia_enlace_y_permite_nueva_contrasena(): void
    {
        $user = $this->usuario('ana');
        $token = $this->solicitarRecuperacion();

        $this->get(route('password.reset', $token))->assertOk()->assertSee('Define tu nueva contraseña');
        $this->post(route('password.update'), [
            'token' => $token, 'password' => 'Nueva-Clave#2026', 'password_confirmation' => 'Nueva-Clave#2026',
        ])->assertRedirect(route('login'))->assertSessionHas('status');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('Nueva-Clave#2026', $fresh->password));
        $this->assertTrue(Hash::check(self::CLAVE, $fresh->password_anterior));
        $this->assertNull($fresh->recuperacion_token_hash);
        $this->get(route('password.reset', $token))->assertRedirect(route('password.request'));
    }

    public function test_recuperacion_rechaza_la_contrasena_anterior(): void
    {
        $this->usuario('ana');
        $token = $this->solicitarRecuperacion();

        $this->post(route('password.update'), [
            'token' => $token, 'password' => self::CLAVE, 'password_confirmation' => self::CLAVE,
        ])->assertSessionHasErrors(['password' => 'La nueva contraseña debe ser diferente a la contraseña anterior.']);
    }

    public function test_recuperacion_exige_caracter_especial(): void
    {
        $this->usuario('ana');
        $token = $this->solicitarRecuperacion();

        $this->post(route('password.update'), [
            'token' => $token, 'password' => 'SinEspecial2026', 'password_confirmation' => 'SinEspecial2026',
        ])->assertSessionHasErrors(['password' => 'La contraseña debe contener al menos un carácter especial.']);
    }

    public function test_recuperacion_no_revela_correos_no_registrados(): void
    {
        $this->usuario('ana');

        $this->post(route('password.email'), ['correo' => 'ancruzme@ucvvirtual.edu.pe'])
            ->assertSessionHas('status', 'Si el correo está registrado, recibirá un enlace para restablecer su contraseña.');
        Mail::assertNothingSent();
    }

    public function test_enlace_de_recuperacion_vencido_es_rechazado(): void
    {
        $this->usuario('ana');
        $token = $this->solicitarRecuperacion();
        $this->travel(61)->minutes();

        $this->get(route('password.reset', $token))->assertRedirect(route('password.request'));
    }

    public function test_comando_asigna_solo_los_correos_autorizados(): void
    {
        foreach (['ana', 'luis', 'rosa', 'pedro', 'eva'] as $nombre) {
            $this->usuario($nombre, $nombre . '@example.test');
        }

        $this->artisan('usuarios:asignar-correos', ['--force' => true])->assertSuccessful();

        User::query()->get()->each(fn (User $user) => $this->assertContains($user->correo, AsignarCorreosUsuarios::CORREOS));
    }
}
