<!doctype html>
<html lang="es">
<body style="margin:0;padding:24px;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px">
        <h1 style="font-size:20px;margin:0 0 4px">Boleta electrónica</h1>
        <p style="margin:0 0 24px;color:#6b7280">{{ $pago->serie_comprobante }}-{{ $pago->numero_comprobante }}</p>
        <p>Hola {{ $nombre }}, registramos tu pago. Este es el detalle:</p>
        <table style="width:100%;border-collapse:collapse;font-size:14px">
            <tr><td style="padding:8px 0;color:#6b7280">Referencia</td><td style="padding:8px 0;text-align:right">{{ $pago->referencia_pago }}</td></tr>
            <tr><td style="padding:8px 0;color:#6b7280">Concepto</td><td style="padding:8px 0;text-align:right">{{ $concepto }}</td></tr>
            <tr><td style="padding:8px 0;color:#6b7280">Fecha de pago</td><td style="padding:8px 0;text-align:right">{{ $pago->fecha_pago?->format('d/m/Y H:i') }}</td></tr>
            @if ($pago->metodo_pago)
                <tr><td style="padding:8px 0;color:#6b7280">Método</td><td style="padding:8px 0;text-align:right">{{ $pago->metodo_pago }}</td></tr>
            @endif
            @if ($pago->transaccion_externa_id)
                <tr><td style="padding:8px 0;color:#6b7280">Operación</td><td style="padding:8px 0;text-align:right">{{ $pago->transaccion_externa_id }}</td></tr>
            @endif
            <tr><td style="padding:12px 0;border-top:1px solid #e5e7eb;font-weight:bold">Total</td><td style="padding:12px 0;border-top:1px solid #e5e7eb;text-align:right;font-weight:bold">{{ $pago->moneda }} {{ number_format((float) $pago->monto, 2) }}</td></tr>
        </table>
        <p style="color:#6b7280;font-size:13px;margin-top:24px">Conserva este correo como constancia de tu pago.</p>
    </div>
</body>
</html>
