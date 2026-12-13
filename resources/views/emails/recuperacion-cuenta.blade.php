<!doctype html>
<html lang="es">
<body style="margin:0;padding:24px;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937">
    <div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px">
        <h1 style="font-size:20px;margin:0 0 16px">Recuperación de cuenta</h1>
        <p>Recibimos una solicitud para restablecer la contraseña de {{ count($cuentas) === 1 ? 'tu cuenta' : 'las cuentas asociadas a este correo' }}:</p>
        @foreach ($cuentas as $cuenta)
            <p style="margin:16px 0">
                <strong>{{ $cuenta['usuario'] }}</strong><br>
                <a href="{{ $cuenta['enlace'] }}" style="display:inline-block;margin-top:8px;padding:10px 18px;background:#2f5bea;color:#ffffff;border-radius:8px;text-decoration:none">Restablecer contraseña</a>
            </p>
        @endforeach
        <p>Cada enlace vence en {{ $minutos }} minutos y sólo puede usarse una vez.</p>
        <p style="color:#6b7280;font-size:13px">Si no solicitaste este cambio, ignora este mensaje: tu contraseña actual seguirá vigente.</p>
    </div>
</body>
</html>
