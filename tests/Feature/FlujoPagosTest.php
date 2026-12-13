<?php

namespace Tests\Feature;

use App\Models\Pago;
use App\Models\User;
use App\Services\FlujoPagosService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pruebas de lógica en SQLite :memory:, sin modificar la MariaDB real.
 * El trigger se prueba por separado con MariaDB de pruebas.
 */
class FlujoPagosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('matricula', function (Blueprint $table): void {
            $table->id('id_matricula');
            $table->unsignedBigInteger('estudiante_id');
            $table->decimal('precio_aplicado', 10, 2);
            $table->string('estado');
        });
        Schema::create('cargo_adicional', function (Blueprint $table): void {
            $table->id('id_cargo');
            $table->unsignedBigInteger('estudiante_id');
            $table->decimal('monto_aplicado', 10, 2);
            $table->string('estado');
        });
        Schema::create('pago', function (Blueprint $table): void {
            $table->id('id_pago');
            $table->unsignedBigInteger('matricula_id');
            $table->unsignedBigInteger('cargo_id')->nullable();
            $table->decimal('monto', 10, 2);
            $table->string('serie_comprobante');
            $table->string('numero_comprobante');
            $table->string('evidencia_ref')->nullable();
            $table->dateTime('fecha_pago');
            $table->string('estado');
            $table->unsignedBigInteger('registrado_por')->nullable();
            $table->unsignedBigInteger('validado_por')->nullable();
            $table->dateTime('validado_en')->nullable();
            $table->string('motivo_anulacion')->nullable();
            $table->dateTime('creado_en')->nullable();
        });
        DB::table('matricula')->insert([
            'id_matricula' => 1, 'estudiante_id' => 1,
            'precio_aplicado' => 250, 'estado' => 'formalizada',
        ]);
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('pago');
        Schema::dropIfExists('cargo_adicional');
        Schema::dropIfExists('matricula');
        parent::tearDown();
    }

    private function pago(int $id, float $monto, string $estado = 'pendiente', ?int $cargo = null): void
    {
        DB::table('pago')->insert([
            'id_pago' => $id, 'matricula_id' => 1, 'cargo_id' => $cargo,
            'monto' => $monto, 'serie_comprobante' => 'DEMO', 'numero_comprobante' => (string) $id,
            'fecha_pago' => '2026-03-05 10:00:00', 'estado' => $estado,
            'validado_por' => $estado === 'validado' ? 1 : null,
            'validado_en' => $estado === 'validado' ? '2026-03-05 12:00:00' : null,
        ]);
    }

    private function nuevo(float $monto, ?int $cargo = null, string $estado = 'pendiente'): array
    {
        return [
            'matricula_id' => 1, 'cargo_id' => $cargo, 'monto' => $monto,
            'serie_comprobante' => 'PRUEBA', 'numero_comprobante' => '0001',
            'fecha_pago' => '2026-03-05 10:00:00', 'estado' => $estado,
        ];
    }

    public function test_rechaza_pago_mayor_al_saldo_de_matricula(): void
    {
        $this->pago(1, 200, 'validado');
        $this->expectException(ValidationException::class);
        app(FlujoPagosService::class)->validarRegistro($this->nuevo(60));
    }

    public function test_pagos_pendientes_no_reducen_saldo_validado(): void
    {
        $this->pago(1, 100, 'validado');
        $this->pago(2, 100, 'pendiente');
        app(FlujoPagosService::class)->validarRegistro($this->nuevo(150));
        $this->assertTrue(true);
    }

    public function test_registro_directo_como_validado_es_rechazado(): void
    {
        $this->expectException(ValidationException::class);
        app(FlujoPagosService::class)->validarRegistro($this->nuevo(10, null, 'validado'));
    }

    public function test_validacion_recalcula_el_saldo_y_no_sobrepaga(): void
    {
        $this->pago(1, 200, 'validado');
        $this->pago(2, 100, 'pendiente');
        $actor = new User();
        $actor->setAttribute('id_usuario', 1);

        try {
            app(FlujoPagosService::class)->validar(2, $actor);
            $this->fail('No se bloqueó el pago que excede el saldo.');
        } catch (ValidationException) {
            $this->assertSame('pendiente', DB::table('pago')->where('id_pago', 2)->value('estado'));
        }
    }

    public function test_anulacion_justificada_no_modifica_monto_ni_comprobante(): void
    {
        $this->pago(1, 250, 'validado');
        app(FlujoPagosService::class)->anular(1, 'Comprobante registrado por duplicado');

        $pago = Pago::findOrFail(1);
        $this->assertSame('anulado', $pago->estado);
        $this->assertSame('250.00', $pago->monto);
        $this->assertSame('1', $pago->numero_comprobante);
        $this->assertSame('Comprobante registrado por duplicado', $pago->motivo_anulacion);
    }

    public function test_pago_validado_no_admite_edicion_directa_del_monto(): void
    {
        $this->pago(1, 250, 'validado');
        $this->expectException(ValidationException::class);
        Pago::findOrFail(1)->update(['monto' => 1]);
    }
}
