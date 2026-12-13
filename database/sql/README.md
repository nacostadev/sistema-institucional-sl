# Base de datos institucional

Estos scripts son la fuente de verdad del esquema MySQL del sistema.

1. Hacer una copia de seguridad verificada.
2. Ejecutar primero en una base de pruebas.
3. Para una instalación vacía, ejecutar `001_instalacion_nueva.sql` (esquema v2).
4. Para una base existente con el esquema v1, ejecutar `003_migracion_herencia_persona.sql`, `004_autenticacion_recuperacion.sql` y `005_pagos_pasarela_boleta.sql`, en ese orden (ver abajo). `002_actualizacion_segura.sql` sólo aplica a bases v1 que se quieran mantener en v1.
5. Cargar datos de demostración mediante `php artisan db:seed` sólo en entorno local o de pruebas.

La actualización convierte `audit_logs.accion` a `VARCHAR(40)`. Es necesario en bases antiguas donde esa columna era un `ENUM` limitado a `INSERT` y `UPDATE`, porque el sistema también registra acciones como `LOGIN_SUCCESS` y `DELETE`.

## Versión 2 del esquema (`001_instalacion_nueva.sql`)

Requiere MySQL 8.0.29 o superior. La versión anterior quedó en `001_instalacion_nueva.sql.bak`.

- **Herencia de personas** (tabla por subtipo, PK compartida): `persona` → `empleado` (con `cargo`) → `docente`, y `persona` → `estudiante`. El discriminador `tipo_persona` se valida con una clave foránea compuesta.
- **Usuario**: cada `usuario` pertenece a una sola `persona` (`persona_id` único). Los datos personales cifrados ya no están en `usuario` sino en `persona`.
- **Cargo vs. rol**: `cargo` es el puesto laboral; `rol` sigue siendo el permiso dentro del sistema. Los cambios de cargo quedan en `empleado_cargo_historial`.
- **Persistencia**: modo SQL estricto, claves foráneas `RESTRICT`, `created_at`/`updated_at` en todas las tablas, bloqueo de `DELETE` físico en tablas de negocio, `audit_logs` inmutable, pagos validados no editables y coherencia nota/evaluación/matrícula/sección.
- Vistas `v_usuario_persona`, `v_empleado` y `v_estudiante` para consultar la herencia ya unida.

### Adaptación de la aplicación Laravel

- Modelos nuevos: `Persona`, `Cargo`, `Empleado`, `EmpleadoCargoHistorial` y el trait `Concerns\EsSubtipoDePersona` (PK compartida `id_persona`).
- `User` delega `dni`, `correo`, `nombres`, `apellidos` y `telefono` a su `Persona`; al crear un usuario se crea su persona en la misma transacción (tipo `ESTUDIANTE` si el rol inicial es alumno, `EMPLEADO` en otro caso).
- `Docente` y `Estudiante` usan `id_persona` como clave; los formularios siguen eligiendo un usuario (`usuario_id`). Registrar un docente crea su registro de empleado con cargo `DOCENTE` si aún no existe.
- Módulos nuevos: **Empleados** y **Cargos laborales**. El antiguo módulo "Cargos" (cobros) pasa a llamarse **Cargos económicos**.
- El inicio de sesión busca el correo en `persona` y registra `ultimo_acceso_en`.
- Seeders actualizados y nuevo `CargoSeeder`.
- Pruebas: `php -d extension=pdo_sqlite vendor/bin/phpunit` (requiere la extensión SQLite de PHP).

## Migrar una base existente v1 → v2 (`003_migracion_herencia_persona.sql`)

1. `php artisan down`, respaldo con `mysqldump --single-transaction --routines --triggers` y prueba en una copia.
2. `mysql -u root -p sistema_institucional_sl < 003_migracion_herencia_persona.sql`
3. Revisar el resumen final (todas las filas con `ok = 1`) y la lista de empleados sin cargo, y asignarles uno en el módulo **Empleados**.
4. Desplegar la versión nueva de la aplicación y `php artisan up`.

Qué hace:

- **Comprueba primero** los datos y se detiene sin cambiar nada si hay usuarios que son docente y estudiante a la vez, notas o asistencias de otra sección, pagos validados sin validador o anulados sin motivo, costos repetidos o contraseñas que no son hash. También se niega a correr dos veces.
- Cada usuario pasa a ser una persona con **el mismo id** (`id_persona = id_usuario`). Los datos cifrados se mueven sin descifrarse, así que las contraseñas y el cifrado siguen funcionando.
- `docente` y `estudiante` pasan a usar `id_persona`, y se reescriben `seccion`, `docente_habilitacion`, `matricula` y `cargo_adicional`. La reescritura se hace en dos fases para que los índices únicos no choquen.
- Docentes → empleado con cargo `DOCENTE`; coordinadores → `COORDINADOR`. Los demás empleados (p. ej. administradores) quedan sin cargo asignado.
- Las tablas antiguas quedan como `respaldo_docente_v1` y `respaldo_estudiante_v1` (sin datos personales). Sirven para traducir ids antiguos, por ejemplo en `audit_logs`. Pueden eliminarse cuando ya no se necesiten.
- Junto con `004` y `005`, el resultado es idéntico al esquema de `001_instalacion_nueva.sql` (columnas, restricciones, índices, triggers y vistas).

## Autenticación y recuperación (`004_autenticacion_recuperacion.sql`)

Para bases ya migradas a v2 (una instalación nueva con `001` ya lo incluye). Es idempotente.

- `persona.correo_hash` pasa a índice no único: los correos autorizados se comparten entre usuarios.
- `usuario` recibe las columnas del código de acceso (`login_codigo_*`), del enlace de recuperación (`recuperacion_*`) y `password_anterior`, con sus `CHECK`.
- `trg_usuario_bu` guarda la contraseña previa e invalida código y enlace en cada cambio de contraseña.

Luego, para asignar los correos autorizados a todos los usuarios registrados:

```text
php artisan usuarios:asignar-correos
```

El modelo completo (diagrama UML, PK/FK y restricciones) está en `docs/modelo_datos.md`.

## Pagos por pasarela y boleta electrónica (`005_pagos_pasarela_boleta.sql`)

Para bases ya migradas con `004` (una instalación nueva con `001` ya lo incluye). Es idempotente.

- `pago` agrega `referencia_pago` (`PAY-AAAA-NNNNNN`, la asigna la base), `moneda`, `metodo_pago`, `pasarela`, `transaccion_externa_id`, `respuesta_pasarela` (sin datos de tarjeta) y el estado de envío de la boleta. Se agrega el estado `rechazado`.
- `pago_detalle` guarda un historial inmutable de cada evento del pago. Los pagos existentes reciben su primer evento con el estado vigente.
- Reemplaza los triggers `trg_pago_proteger_cerrados` y `trg_pago_auditoria_sql` por `trg_pago_bu` y el historial en `pago_detalle`.

Detalle del modelo: `docs/modelo_pagos.md`.

> MySQL confirma cada sentencia DDL al instante: si la migración falla a mitad de camino, restaure el respaldo, corrija la causa y vuelva a ejecutarla completa.

`001` y `002` no contienen `DROP`, `TRUNCATE` ni contraseñas. `003` sí elimina las columnas de datos personales de `usuario` (ya copiadas a `persona`) y sus procedimientos auxiliares; por eso exige respaldo previo. No se debe ejecutar `migrate:fresh` sobre una base con datos.
