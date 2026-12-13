<?php

namespace Tests\Feature;

use App\Mail\BoletaPagoMail;
use App\Models\Pago;
use App\Models\Persona;
use App\Models\User;
use App\Services\BoletaElectronicaService;
use App\Services\FlujoPagosService;
use App\Support\RespuestaPasarela;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/** Pagos por pasarela (Izipay) y envío de la boleta electrónica, en SQLite :memory:. */
class PagosPasarelaBoletaTest extends TestCase
{
    private const CORREO = 'dsotoma@ucvvirtual.edu.pe';

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['seguridad.pii_hmac_key' => 'test-hmac-key']);
        Artisan::call('migrate:fresh');

        Schema::create('estudiante', function (Blueprint $t): void {
            $t->unsignedBigInteger('id_persona')->primary();
            $t->string('tipo_persona', 20)->default('ESTUDIANTE');
            $t->string('codigo_estudiante', 40)->nullable();
            $t->string('estado', 20)->default('activo');
            $t->timestamps();
        });
        Schema::create('matricula', function (Blueprint $t): void {
            $t->bigIncrements('id_matricula');
            $t->unsignedBigInteger('estudiante_id');
            $t->unsignedBigInteger('seccion_id')->nullable();
            $t->decimal('precio_aplicado', 10, 2);
            $t->string('estado', 20);
        });
        Schema::create('pago', function (Blueprint $t): void {
            $t->bigIncrements('id_pago');
            $t->string('referencia_pago', 20)->nullable();
            $t->unsignedBigInteger('matricula_id');
            $t->unsignedBigInteger('cargo_id')->nullable();
            $t->decimal('monto', 10, 2);
            $t->char('moneda', 3)->default('PEN');
            $t->string('metodo_pago', 30)->nullable();
            $t->string('pasarela', 20)->nullable();
            $t->string('transaccion_externa_id', 100)->nullable();
            $t->json('respuesta_pasarela')->nullable();
            $t->string('serie_comprobante', 20)->nullable();
            $t->string('numero_comprobante', 30)->nullable();
            $t->string('evidencia_ref')->nullable();
            $t->dateTime('fecha_pago')->nullable();
            $t->string('estado', 20)->default('pendiente');
            $t->unsignedBigInteger('registrado_por')->nullable();
            $t->unsignedBigInteger('validado_por')->nullable();
            $t->dateTime('validado_en')->nullable();
            $t->string('motivo_anulacion', 500)->nullable();
            $t->string('boleta_envio_estado', 20)->nullable();
            $t->dateTime('boleta_enviada_en')->nullable();
            $t->unsignedTinyInteger('boleta_envio_intentos')->default(0);
            $t->dateTime('creado_en')->nullable();
        });

        $this->actor = User::create([
            'nombre_usuario' => 'caja', 'tipo_persona' => Persona::EMPLEADO, 'dni' => '40000001',
            'correo' => 'nacostapl@ucvvirtual.edu.pe', 'nombres' => 'Caja', 'apellidos' => 'Central',
            'password' => 'Clave-Segura-2026', 'estado' => 'activo',
        ]);
        $alumno = User::create([
            'nombre_usuario' => 'alumno', 'tipo_persona' => Persona::ESTUDIANTE, 'dni' => '40000002',
            'correo' => self::CORREO, 'nombres' => 'Rosa', 'apellidos' => 'Soto',
            'password' => 'Clave-Segura-2026', 'estado' => 'activo',
        ]);
        DB::table('estudiante')->insert(['id_persona' => $alumno->persona_id, 'codigo_estudiante' => 'E-1']);
        DB::table('matricula')->insert([
            'id_matricula' => 1, 'estudiante_id' => $alumno->persona_id, 'precio_aplicado' => 500, 'estado' => 'formalizada',
        ]);
        Mail::fake();
    }

    private function pago(array $datos = []): Pago
    {
        return Pago::create($datos + [
            'matricula_id' => 1, 'monto' => 250, 'estado' => 'pendiente', 'registrado_por' => $this->actor->id_usuario,
            'serie_comprobante' => 'B001', 'numero_comprobante' => '000001', 'fecha_pago' => now(), 'creado_en' => now(),
        ]);
    }

    private function pagoIzipay(): Pago
    {
        return Pago::create([
            'matricula_id' => 1, 'monto' => 250, 'pasarela' => 'izipay', 'metodo_pago' => 'tarjeta',
            'estado' => 'pendiente', 'registrado_por' => $this->actor->id_usuario, 'creado_en' => now(),
        ]);
    }

    public function test_respuesta_de_pasarela_se_guarda_sin_datos_de_tarjeta(): void
    {
        $limpia = RespuestaPasarela::sanitizar([
            'status' => 'PAID',
            'card' => ['cardNumber' => '4970100000000055', 'CVV' => '123', 'expiryMonth' => '12', 'brand' => 'VISA'],
            'detalle' => 'Tarjeta 4970 1000 0000 0055 aprobada',
            'orderId' => 'PAY-2026-000001',
            'creationDate' => '1764000000000',
        ]);

        $this->assertSame(['brand' => 'VISA'], $limpia['card']);
        $this->assertSame('Tarjeta ****0055 aprobada', $limpia['detalle']);
        $this->assertSame('1764000000000', $limpia['creationDate']);
        $this->assertSame('PAID', $limpia['status']);
    }

    public function test_el_modelo_sanitiza_la_respuesta_al_guardarla(): void
    {
        $pago = $this->pagoIzipay();
        $pago->update(['transaccion_externa_id' => 'TX-1', 'respuesta_pasarela' => ['status' => 'PAID', 'cvv' => '999']]);

        $this->assertSame(['status' => 'PAID'], $pago->fresh()->respuesta_pasarela);
        $this->assertStringNotContainsString('999', (string) DB::table('pago')->value('respuesta_pasarela'));
    }

    public function test_pago_por_pasarela_se_valida_con_comprobante_asignado_al_confirmar(): void
    {
        $pago = $this->pagoIzipay();

        $pago->update([
            'estado' => 'validado', 'validado_en' => now(), 'fecha_pago' => now(),
            'serie_comprobante' => 'B001', 'numero_comprobante' => '000002', 'transaccion_externa_id' => 'TX-2',
        ]);

        $this->assertSame('validado', $pago->fresh()->estado);
    }

    public function test_pago_manual_no_cambia_su_comprobante_al_validar(): void
    {
        $pago = $this->pago();

        $this->expectException(ValidationException::class);
        $pago->update(['estado' => 'validado', 'validado_por' => $this->actor->id_usuario, 'validado_en' => now(), 'numero_comprobante' => '999']);
    }

    public function test_solo_un_pago_por_pasarela_puede_rechazarse(): void
    {
        $izipay = $this->pagoIzipay();
        $izipay->update(['estado' => 'rechazado', 'respuesta_pasarela' => ['status' => 'REFUSED']]);
        $this->assertSame('rechazado', $izipay->fresh()->estado);

        $this->expectException(ValidationException::class);
        $this->pago()->update(['estado' => 'rechazado']);
    }

    public function test_un_pago_rechazado_es_inmutable(): void
    {
        $pago = $this->pagoIzipay();
        $pago->update(['estado' => 'rechazado']);

        $this->expectException(ValidationException::class);
        $pago->fresh()->update(['estado' => 'validado', 'validado_en' => now()]);
    }

    public function test_validar_un_pago_envia_la_boleta_al_correo_del_estudiante(): void
    {
        $pago = $this->pago();

        app(FlujoPagosService::class)->validar($pago->id_pago, $this->actor);

        Mail::assertSent(BoletaPagoMail::class, fn (BoletaPagoMail $mail) => $mail->hasTo(self::CORREO)
            && $mail->pago->is($pago) && $mail->nombre === 'Rosa Soto');
        $fresh = $pago->fresh();
        $this->assertSame('enviado', $fresh->boleta_envio_estado);
        $this->assertNotNull($fresh->boleta_enviada_en);
        $this->assertSame(1, $fresh->boleta_envio_intentos);
    }

    public function test_un_fallo_de_correo_no_revierte_la_validacion(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('SMTP no disponible'));
        $pago = $this->pago();

        app(FlujoPagosService::class)->validar($pago->id_pago, $this->actor);

        $fresh = $pago->fresh();
        $this->assertSame('validado', $fresh->estado);
        $this->assertSame('fallido', $fresh->boleta_envio_estado);
        $this->assertNull($fresh->boleta_enviada_en);
    }

    public function test_la_boleta_no_se_reenvia_ni_se_envia_para_pagos_no_validados(): void
    {
        $pendiente = $this->pago();
        $this->assertFalse(app(BoletaElectronicaService::class)->enviar($pendiente->id_pago));

        app(FlujoPagosService::class)->validar($pendiente->id_pago, $this->actor);
        $this->assertFalse(app(BoletaElectronicaService::class)->enviar($pendiente->id_pago));
        Mail::assertSentCount(1);
    }

    public function test_un_pago_validado_solo_admite_cambios_de_boleta(): void
    {
        $pago = $this->pago();
        app(FlujoPagosService::class)->validar($pago->id_pago, $this->actor);

        $this->expectException(ValidationException::class);
        $pago->fresh()->update(['monto' => 1]);
    }
}
