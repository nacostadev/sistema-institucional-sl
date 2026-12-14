# Inventario de certificados TLS (R-10, A.8.9 / A.8.24)

Estado actual: la plataforma se ejecuta con `php artisan serve` (puerto 8000) en el VPS de AWS (Amazon EC2), **sin dominio público ni HTTPS**. Este inventario se usa cuando exista el despliegue HTTPS planificado.

## Registro

| Dominio / servicio | Emisor (CA) | Fecha de emisión | Fecha de vencimiento | Aviso (30 días antes) | Responsable | Renovado el |
|---|---|---|---|---|---|---|
| *(pendiente: despliegue HTTPS)* | | | | | Administrador de Infraestructura | |

## Procedimiento

1. Al instalar o renovar un certificado, completar una fila con su fecha de vencimiento:
   ```bash
   echo | openssl s_client -connect DOMINIO:443 -servername DOMINIO 2>/dev/null | openssl x509 -noout -dates -issuer
   ```
2. Crear en el calendario del área de TI una alarma **30 días antes** del vencimiento.
3. Revisión mensual: comprobar el candado del navegador y la vigencia con el comando anterior.
4. Indicador: (renovaciones a tiempo ÷ renovaciones requeridas) × 100, con meta del 100 %.
