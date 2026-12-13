<?php

namespace App\Services;

use App\Mail\BoletaPagoMail;
use App\Models\Pago;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Envía la boleta de un pago validado al correo del estudiante y registra el resultado en el pago. */
class BoletaElectronicaService
{
    public function enviar(int $pagoId): bool
    {
        $pago = Pago::query()->with(['matricula.estudiante.persona', 'cargo'])->findOrFail($pagoId);
        if ($pago->estado !== 'validado' || $pago->boleta_envio_estado === 'enviado') {
            return false;
        }

        $persona = $pago->matricula?->estudiante?->persona;
        $correo = $persona?->correo;
        if (! $correo) {
            return $this->registrar($pago, false);
        }

        $concepto = $pago->cargo?->display_label ?? 'Matrícula ' . $pago->matricula->display_label;
        try {
            Mail::to($correo)->send(new BoletaPagoMail($pago, $persona->nombre_completo, $concepto));
        } catch (Throwable $error) {
            report($error);

            return $this->registrar($pago, false);
        }

        return $this->registrar($pago, true);
    }

    private function registrar(Pago $pago, bool $enviado): bool
    {
        $pago->forceFill([
            'boleta_envio_estado' => $enviado ? 'enviado' : 'fallido',
            'boleta_enviada_en' => $enviado ? now() : null,
            'boleta_envio_intentos' => min($pago->boleta_envio_intentos + 1, 255),
        ])->save();

        return $enviado;
    }
}
