<?php

namespace App\Services;

use App\Models\CargoAdicional;
use App\Models\Matricula;
use App\Models\Pago;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro, confirmación y anulación de pagos.
 * Todos los cambios financieros se ejecutan en transacciones y bloquean
 * primero la matrícula, luego (si aplica) el cargo, y finalmente el pago.
 */
class FlujoPagosService
{
    public function __construct(private readonly BoletaElectronicaService $boletas)
    {
    }

    public function validarRegistro(array $payload, ?Model $record = null): void
    {
        if ($record && $record->estado !== 'pendiente') {
            $this->fallar('estado', 'Solo se pueden editar pagos pendientes.');
        }

        if (($payload['estado'] ?? 'pendiente') !== 'pendiente') {
            $this->fallar('estado', 'Los pagos se registran pendientes. Use la acción Validar o Anular.');
        }
        if (! empty($payload['motivo_anulacion'])) {
            $this->fallar('motivo_anulacion', 'El motivo solo se registra durante la anulación formal.');
        }

        $matricula = Matricula::query()->whereKey($payload['matricula_id'])->lockForUpdate()->firstOrFail();
        $cargo = $this->cargarCargo($matricula, $payload['cargo_id'] ?? null);
        $this->comprobarSaldo($matricula, $cargo, $payload['monto'], $record?->getKey());

        $duplicado = Pago::query()
            ->where('serie_comprobante', $payload['serie_comprobante'])
            ->where('numero_comprobante', $payload['numero_comprobante']);
        if ($record) {
            $duplicado->whereKeyNot($record->getKey());
        }
        if ($duplicado->exists()) {
            $this->fallar('numero_comprobante', 'El comprobante ya se encuentra registrado.');
        }
    }

    public function validar(int $id, User $actor): void
    {
        DB::transaction(function () use ($id, $actor): void {
            // Lectura de localización sin bloqueo; se revalida tras tomar los bloqueos.
            $referencia = Pago::query()->findOrFail($id);
            $matricula = Matricula::query()->whereKey($referencia->matricula_id)->lockForUpdate()->firstOrFail();
            $cargo = $this->cargarCargo($matricula, $referencia->cargo_id);
            $pago = Pago::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (
                $pago->estado !== 'pendiente' || (int) $pago->matricula_id !== (int) $matricula->getKey()
                || ($pago->cargo_id !== null ? (int) $pago->cargo_id : null) !== ($cargo?->getKey() !== null ? (int) $cargo->getKey() : null)
            ) {
                $this->fallar('estado', 'El pago cambió de estado o destino. Actualice la página.');
            }

            $this->comprobarSaldo($matricula, $cargo, $pago->monto, $pago->getKey());
            $pago->update([
                'estado' => 'validado',
                'validado_por' => $actor->getKey(),
                'validado_en' => now(),
            ]);
        }, 3);

        // La boleta se envía tras confirmar el pago; un fallo de correo no revierte la validación.
        rescue(fn () => $this->boletas->enviar($id));
    }

    public function anular(int $id, string $motivo): void
    {
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 10 || mb_strlen($motivo) > 500) {
            $this->fallar('motivo_anulacion', 'Escriba una justificación de 10 a 500 caracteres.');
        }

        DB::transaction(function () use ($id, $motivo): void {
            $referencia = Pago::query()->findOrFail($id);
            $matricula = Matricula::query()->whereKey($referencia->matricula_id)->lockForUpdate()->firstOrFail();
            $this->cargarCargo($matricula, $referencia->cargo_id, true);
            $pago = Pago::query()->whereKey($id)->lockForUpdate()->firstOrFail();

            if (
                ! in_array($pago->estado, ['pendiente', 'validado'], true)
                || (int) $pago->matricula_id !== (int) $matricula->getKey()
                || ($pago->cargo_id !== null ? (int) $pago->cargo_id : null) !== ($referencia->cargo_id !== null ? (int) $referencia->cargo_id : null)
            ) {
                $this->fallar('estado', 'El pago ya fue anulado o cambió. Actualice la página.');
            }

            // No se reescriben los importes, comprobantes ni datos del validador.
            // El AuditObserver Eloquent registra quién ejecutó la operación.
            $pago->update(['estado' => 'anulado', 'motivo_anulacion' => $motivo]);
        }, 3);
    }

    private function cargarCargo(Matricula $matricula, ?int $id, bool $permitirAnulado = false): ?CargoAdicional
    {
        if ($id === null) {
            return null;
        }
        $cargo = CargoAdicional::query()->whereKey($id)->lockForUpdate()->firstOrFail();
        if ((int) $cargo->estudiante_id !== (int) $matricula->estudiante_id) {
            $this->fallar('cargo_id', 'El cargo no corresponde al estudiante de la matrícula.');
        }
        if (! $permitirAnulado && $cargo->estado === 'anulado') {
            $this->fallar('cargo_id', 'No se pueden registrar o validar pagos de un cargo anulado.');
        }
        return $cargo;
    }

    private function comprobarSaldo(Matricula $matricula, ?CargoAdicional $cargo, mixed $monto, ?int $excluirPago): void
    {
        if ($cargo === null && $matricula->estado !== 'formalizada') {
            $this->fallar('matricula_id', 'Solo se aceptan pagos de matrículas formalizadas.');
        }

        $importe = $this->centimos($monto);
        if ($importe <= 0) {
            $this->fallar('monto', 'El pago debe ser mayor que cero.');
        }
        $limite = $this->centimos($cargo?->monto_aplicado ?? $matricula->precio_aplicado);

        $abonado = Pago::query()->where('estado', 'validado');
        if ($cargo) {
            $abonado->where('cargo_id', $cargo->getKey());
        } else {
            $abonado->where('matricula_id', $matricula->getKey())->whereNull('cargo_id');
        }
        if ($excluirPago !== null) {
            $abonado->whereKeyNot($excluirPago);
        }

        // Solo los pagos validados reducen saldo. Pagos pendientes/anulados NO.
        $centimosValidados = $this->centimos($abonado->sum('monto'));
        if ($importe > $limite - $centimosValidados) {
            $this->fallar('monto', 'El monto supera el saldo disponible de la obligación.');
        }
    }

    private function centimos(mixed $monto): int
    {
        return (int) round(((float) $monto) * 100);
    }

    private function fallar(string $campo, string $mensaje): never
    {
        throw ValidationException::withMessages([$campo => $mensaje]);
    }
}
