# Sistema Institucional San Luis

Aplicación Laravel 12 para gestión académica, seguimiento estudiantil y control administrativo.

## Funciones incluidas

- Usuarios con datos personales cifrados y búsqueda por HMAC.
- Roles ADMIN, COORDINADOR, DOCENTE y ALUMNO con permisos de servidor.
- Programas, periodos, cursos, costos, docentes y habilitaciones.
- Secciones, aulas y horarios con validación de cruces.
- Matrículas con control transaccional de cupos y duplicados.
- Evaluaciones, notas, sesiones y asistencia coherentes por sección.
- Cargos y pagos con comprobantes únicos y control de saldo.
- Pagos preparados para la pasarela Izipay, historial inmutable por pago y boleta enviada al correo del estudiante al validar.
- Inicio de sesión en dos pasos: credenciales y código de 6 dígitos enviado al correo.
- Recuperación de cuenta por enlace de un solo uso (`/recuperar-cuenta`).
- Contraseñas de 12+ caracteres con mayúscula, minúscula, número y carácter especial, distintas de la anterior.
- Auditoría de operaciones y eventos de autenticación sin secretos.
- Interfaz responsive, tema claro/oscuro y navegación según el rol.

## Requisitos

- PHP 8.2 o superior.
- Composer 2.
- MySQL 8.0 o compatible.
- Node.js 20 o superior.

## Instalación local

1. Copiar `.env.example` a `.env`.
2. Configurar la conexión MySQL sin publicar credenciales.
3. Generar `APP_KEY` y una clave independiente `PII_HMAC_KEY`.
4. Para una base vacía, ejecutar `database/sql/001_instalacion_nueva.sql`.
5. Instalar dependencias con `composer install` y `npm install`.
6. Compilar con `npm run build`.
7. Opcionalmente cargar datos ficticios con `php artisan db:seed` sólo en `local` o `testing`.

Los usuarios ficticios usan correos bajo `example.test` y la contraseña local `DemoSeguro2026`. Deben eliminarse o cambiarse antes de usar otro entorno.

## Error de ruta de caché de vistas

Si aparece `Please provide a valid cache path` o `View path not found`, verifica que `storage/framework/views` exista y que el usuario con el que corre PHP pueda escribir en `storage`. La configuración de vistas usa esa carpeta y tiene una ruta de respaldo cuando aún no existe. Después de restaurar permisos, puedes limpiar la caché con:

```text
php artisan view:clear
```

Si configuraste `VIEW_COMPILED_PATH`, comprueba que no esté vacío y que apunte a una carpeta existente y escribible.

## Base existente

No ejecutar `migrate:fresh`, `db:wipe`, `DROP` o `TRUNCATE`. Revisar primero `database/sql/002_actualizacion_segura.sql`, hacer un respaldo verificable y probarlo en una copia.

## Variables de seguridad

- `APP_KEY`: cifra los datos personales. No rotarla sin un proceso de recifrado.
- `PII_HMAC_KEY`: genera índices de búsqueda de DNI y correo. No debe ser igual a `APP_KEY`.
- `APP_DEBUG=false` en producción.
- `MAIL_MAILER=smtp` con `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME` y `MAIL_FROM_ADDRESS` para entregar los códigos y enlaces; con `MAIL_MAILER=log` los correos se escriben en `storage/logs`.
- `CODIGO_ACCESO_MINUTOS` (10) y `RECUPERACION_MINUTOS` (60): vigencia del código y del enlace.
- `SESSION_ENCRYPT=true` y `SESSION_SECURE_COOKIE=true` bajo HTTPS.

Nunca distribuir `.env`, logs, sesiones, `.git`, `vendor` ni `node_modules` dentro de un archivo comprimido.

## Comprobaciones

```text
php artisan test
npm run build
```

La matriz funcional y el orden de implantación se encuentran en `../../GUIA_ALINEACION_RN01_RN09_Y_SEGURIDAD.md`.
