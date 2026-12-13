<!doctype html>
<html lang="es">
<body style="margin:0;padding:24px;background:#f4f6fb;font-family:Arial,Helvetica,sans-serif;color:#1f2937">
    <div style="max-width:480px;margin:0 auto;background:#ffffff;border-radius:12px;padding:32px">
        <h1 style="font-size:20px;margin:0 0 16px">Verificación de inicio de sesión</h1>
        <p>Hola {{ $nombre }}, usa este código para completar tu ingreso al Sistema Institucional:</p>
        <p style="font-size:32px;font-weight:bold;letter-spacing:8px;text-align:center;margin:24px 0">{{ $codigo }}</p>
        <p>El código vence en {{ $minutos }} minutos y sólo puede usarse una vez.</p>
        <p style="color:#6b7280;font-size:13px">Si no intentaste iniciar sesión, cambia tu contraseña y avisa a administración.</p>
    </div>
</body>
</html>
