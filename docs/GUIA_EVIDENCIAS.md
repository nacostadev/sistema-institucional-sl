# Guía para obtener las evidencias del informe

Cada bloque indica el **apartado del informe** donde va la captura y los pasos para obtenerla en el sistema.
No incluye firewall, IDS ni IPS (Tablas 16, 17 y 18): su instalación y sus capturas están en `docs/GUIA_ORACLE_CLOUD.md`.

## Preparación (una sola vez)

1. Activar SQLite para las pruebas automatizadas. En el `php.ini` (`C:\Users\user\AppData\Local\Programs\PHP\current\php.ini`) quitar el `;` de `extension=pdo_sqlite` y `extension=sqlite3`. Sin eso, `php artisan test` falla por "could not find driver".
2. Iniciar MySQL y la aplicación: `php artisan serve` y abrir `http://localhost:8000`.
3. Correos: con `MAIL_MAILER=log` el código OTP se escribe en `storage/logs/laravel.log`. Para mostrar el código **en el correo** (S-15) configurar SMTP en el `.env` (ver README).
4. Tener a mano un usuario **ADMIN**, un **DOCENTE** y un **ALUMNO** con correo propio.
5. Abrir phpMyAdmin o MySQL Workbench sobre la base `sistema_institucional_sl`.

---

## S-01 · R-02: registros de `audit_logs` al modificar un pago
**Informe:** "S-01 … Evidencia: [Figura pendiente: registros de audit_logs al modificar un pago]" y Tabla 15 (S-01).
1. Entrar como ADMIN → **Pagos** → registrar un pago pendiente y luego pulsar **Validar**.
2. En phpMyAdmin ejecutar:
   ```sql
   SELECT id_log, creado_en, actor_usuario_id, ip_origen, accion, valores_anteriores, valores_nuevos
   FROM audit_logs WHERE tabla = 'pago' ORDER BY id_log DESC LIMIT 5;
   ```
   **Captura 1:** filas `INSERT` y `UPDATE` con usuario, fecha, valor anterior y valor nuevo.
3. Comprobar que la bitácora no se puede alterar:
   ```sql
   UPDATE audit_logs SET accion = 'X' WHERE id_log = <id>;
   DELETE FROM audit_logs WHERE id_log = <id>;
   ```
   **Captura 2:** error `audit_logs es de sólo inserción.`

## S-02 · R-03: consultas seguras y prueba con `' OR 1=1`
**Informe:** "S-02 … [Figura pendiente: código antes y después, y prueba con la entrada ' OR 1=1]" y Tabla 15 (S-02).
1. **Captura 1 (código):** `app/Http/Controllers/ModuleController.php`, método `index`. La búsqueda usa `->where($field, 'like', '%'.$term.'%')`, una consulta parametrizada del ORM.
   El código "antes" con `DB::select` corresponde a la primera versión del sistema y no está en esta copia. Si se conserva esa versión, usarla como "antes".
2. **Captura 2 (prueba):** como ADMIN abrir `http://localhost:8000/modulos/estudiantes?buscar=' OR 1=1 --`. La lista sale vacía, sin error ni datos de terceros.
3. **Captura 3 (opcional):** en la terminal, `git grep -nE "DB::(select|statement)\(|whereRaw|selectRaw" app`. Solo aparecen fragmentos fijos, sin datos del usuario.

## S-03 · R-12: PermisosYAccesoTest y respuesta 403
**Informe:** "Evidencia y Demostración de Hallazgos" (IDOR, evidencia del *antes*), "S-03 … [Figura pendiente: resultado de PermisosYAccesoTest (11 pruebas) y respuesta 403]" y Tabla 15 (S-03).
1. **Captura 1:** `php artisan test --filter=PermisosYAccesoTest` → 11 pruebas en verde.
2. **Captura 2:** entrar como ALUMNO y abrir `http://localhost:8000/modulos/usuarios`. Aparece la página **403** "No tiene permiso…".
3. **Captura 3:** entrar como ALUMNO, abrir **Mis Matrículas** y comprobar que solo se ven las propias. Hacerlo con dos alumnos (A y B).

## S-04 · R-06: rechazo de la clave "123"
**Informe:** "Evidencia y Demostración de Hallazgos" (Política de contraseñas, *antes*), "S-04 … [Figura pendiente: rechazo de la clave "123" en el formulario]" y Tabla 15 (S-04).
1. Entrar como ADMIN → **Usuarios** → **Nuevo**, con contraseña y confirmación `123`.
2. **Captura:** mensajes "al menos 12 caracteres", "mayúscula y minúscula", "número" y "carácter especial".
3. Opcional: `php artisan test --filter=test_recuperacion_exige_caracter_especial`.

## S-05 · R-09: medición de CPU y RAM del VPS durante la carga
**Informe:** "S-05 … [Figura pendiente: medición de CPU y RAM del VPS durante la matrícula]", tabla de KPIs BCP/DRP (R-09) y Tabla 15 (S-05).
1. En el VPS: `chmod +x scripts/monitoreo_recursos.sh` y agregar al cron `*/5 * * * * /ruta/scripts/monitoreo_recursos.sh` (ver `docs/RESPALDOS_Y_DRP.md`).
2. Desde otra PC, instalar k6 (open source) y ejecutar:
   `k6 run -e BASE_URL=http://IP_DEL_VPS:8000 tests/Carga/matricula.k6.js`
   **Captura 1:** resumen de k6 con `http_req_failed` y `http_req_duration p(95)`.
3. **Captura 2:** en el VPS, `scripts/monitoreo_recursos.sh --resumen` muestra el indicador "(mediciones bajo 80 % ÷ totales) × 100".
4. **Captura 3 (opcional):** `tail storage/logs/recursos_vps.csv`.

## S-06 · R-04: `<script>` mostrado como texto
**Informe:** "S-06 … [Figura pendiente: prueba con <script> mostrada como texto]" y Tabla 15 (S-06).
1. En un campo de texto libre (por ejemplo **Roles → Descripción** como ADMIN, o **Sesiones → Tema** como DOCENTE) guardar `<script>alert('XSS')</script>`.
2. **Captura 1:** la lista muestra el texto literal y no aparece ninguna ventana de alerta.
3. **Captura 2 (opcional):** clic derecho → *Ver código fuente*. Se ve `&lt;script&gt;`.

## S-07 · R-10: inventario y alarma de vencimiento
**Informe:** "S-07 … [Figura pendiente: inventario y alarma de vencimiento]", tabla de KPIs BCP/DRP (R-10) y Tabla 15 (S-07).
1. **Captura 1:** `docs/inventario_certificados.md` con la fila del certificado. Hoy el sistema no tiene HTTPS, así que la fila queda "pendiente: despliegue HTTPS".
2. **Captura 2:** alarma en el calendario del área de TI 30 días antes del vencimiento. Se crea fuera del sistema.

## S-08 · R-11: el `.7z` pide contraseña
**Informe:** "S-08 … [Figura pendiente: apertura del archivo .7z pidiendo contraseña]", "Evidencias de Ejecución y Validación" (mysqldump con cifrado 7-Zip AES-256) y Tabla 15 (S-08).
1. Ejecutar `php artisan respaldo:mysql` con `BACKUP_OFFSITE_DIR` configurado.
2. **Captura 1:** doble clic en el `.sql.7z` de la carpeta externa. 7-Zip pide la contraseña antes de mostrar el contenido, porque los nombres también van cifrados.
3. **Captura 2 (opcional):** `7z l archivo.sql.7z` sin clave da error; en las propiedades se ve el método `7zAES`.

## S-09 · R-13: disponibilidad del VPS y simulacro DRP
**Informe:** "Evidencia y Demostración de Hallazgos" (Continuidad del hosting, *antes*), "S-09 … [Figura pendiente: registro de disponibilidad del VPS y bitácora del simulacro DRP con RTO y RPO]", tabla de KPIs BCP/DRP (R-13, RTO y simulacros), "Evidencias de Ejecución y Validación" (Bitácoras de Simulacros DRP e informe del simulacro en un VPS nuevo) y Tabla 15 (S-09).
1. Seguir `docs/RESPALDOS_Y_DRP.md`, sección 5, en un VPS nuevo, anotando la hora de inicio y la de fin.
2. **Captura 1:** salida de `php artisan respaldo:restaurar-prueba <último .sql.7z>`, con la tabla de filas, el **RTO medido** y el **RPO**.
3. **Captura 2:** el portal funcionando en la IP del VPS nuevo (pantalla de login).
4. **Captura 3:** la bitácora del simulacro (sección 6 de `docs/RESPALDOS_Y_DRP.md`) llena y firmada por el CISO.
5. **Registro de disponibilidad:** el sistema no tiene un monitor externo de disponibilidad y el informe no nombra una herramienta. Ver la nota al final.

## S-10 · R-05: reportes de PHP_CodeSniffer y PHPStan antes y después
**Informe:** "Evidencia y Demostración de Hallazgos" (Calidad del Código MVC), "S-10 … [Figura pendiente: reportes de PHP_CodeSniffer y PHPStan antes y después]" y Tabla 15 (S-10).
1. **Capturas 1 y 2:** `docs/calidad/phpcs_antes.txt` (1 191 errores y 201 advertencias) y `docs/calidad/phpcs_despues.txt` (0 errores y 210 advertencias de longitud de línea).
2. **Capturas 3 y 4:** `docs/calidad/phpstan_antes.txt` (126 errores) y `docs/calidad/phpstan_despues.txt` (67).
3. **Captura 5:** `composer calidad` (PHP_CodeSniffer, PHPStan y pruebas antes de actualizar) y `git log --oneline` (versión anterior en Git).
4. Indicador S-10: ((1 518 − 277) ÷ 1 518) × 100 = **81,8 %** (meta ≥ 80 %).

## S-11 · R-01: tarea programada, archivos .sql y restauración de prueba
**Informe:** "Evidencia y Demostración de Hallazgos" (Mantenimiento y Copias MySQL, *antes*), "S-11 … [Figura pendiente: tarea programada, archivos .sql con fecha y tamaño, y restauración de prueba]", tabla de KPIs BCP/DRP (R-01), "Evidencias de Ejecución y Validación" (Registros de Ejecución de Backups e Inventario del Repositorio de Respaldo) y Tabla 15 (S-11).
1. **Captura 1:** `php artisan schedule:list` muestra `0 2 * * * php artisan respaldo:mysql`. En el VPS, también `crontab -l`.
2. **Captura 2:** `php artisan respaldo:mysql` → "Respaldo generado … (KB)" y "Copia cifrada (AES-256) fuera del servidor".
3. **Captura 3:** `dir storage\app\respaldos` (o `ls -l`) con los `.sql` diarios, fecha y tamaño mayor a 0.
4. **Captura 4:** `storage/logs/respaldos.log` con líneas `RESPALDO_OK` de varios días.
5. **Captura 5:** `php artisan respaldo:restaurar-prueba` con la tabla de filas restauradas igual a la original.
6. **Captura 6 (Inventario del repositorio):** la carpeta del servidor y la carpeta de Google Drive institucional con los `.sql.7z`.

## S-12 · R-07: `SESSION_LIFETIME=15` y cierre automático
**Informe:** "Evidencia y Demostración de Hallazgos" (Omisión de cierre de sesión, *antes*), "S-12 … [Figura pendiente: SESSION_LIFETIME=15 en el .env y prueba de cierre automático]" y Tabla 15 (S-12).
1. **Captura 1:** la línea `SESSION_LIFETIME=15` del `.env`, o `php artisan config:show session.lifetime` → 15. No mostrar las claves del `.env`.
2. Iniciar sesión como ADMIN y dejar el navegador sin tocar **16 minutos**, con la hora visible en pantalla.
3. **Captura 2:** al pulsar cualquier opción, el sistema vuelve a la pantalla de **login**.

## S-13 · R-08: columnas cifradas y IdentidadServiceTest
**Informe:** "S-13 … [Figura pendiente: columnas dni_cifrado y correo_cifrado en phpMyAdmin y resultado de IdentidadServiceTest]" y Tabla 15 (S-13).
1. **Captura 1:** en phpMyAdmin, `SELECT id_persona, dni_cifrado, dni_hash, correo_cifrado, correo_hash FROM persona LIMIT 5;`. Se ve texto cifrado (`eyJpdiI6…`) y hashes de 64 caracteres.
2. **Captura 2:** `php artisan test --filter=IdentidadServiceTest` en verde.

## S-14 · R-14: pago con importe alterado rechazado
**Informe:** "S-14 … [Figura pendiente: pago con importe alterado y rechazo del sistema]" y Tabla 15 (S-14).
1. Como ADMIN → **Pagos** → registrar un pago de una matrícula con un monto **mayor** al saldo (por ejemplo 99999).
2. **Captura 1:** el mensaje "El monto supera el saldo disponible de la obligación."
3. **Captura 2 (opcional):** con DevTools, cambiar a `validado` el valor enviado en `estado` y enviar. Respuesta: "Los pagos se registran pendientes…".
4. **Captura 3:** `php artisan test --filter=FlujoPagosTest` en verde.

## S-15 · R-15: 429, bitácora de intentos y código en el correo
**Informe:** "S-15 … [Figura pendiente: respuesta 429, registro de intentos fallidos y código recibido en el correo]" y Tabla 15 (S-15).
1. Abrir DevTools (F12) → pestaña **Red** (Network).
2. En `/login`, intentar 5 veces con un usuario real y una contraseña incorrecta, y una sexta vez.
3. **Captura 1:** la petición `POST /login` del sexto intento con **Estado 429** y la cabecera `Retry-After`, más el mensaje "Demasiados intentos…".
4. **Captura 2:** en phpMyAdmin, `SELECT creado_en, ip_origen, accion, valores_nuevos FROM audit_logs WHERE accion IN ('LOGIN_FAILED','LOGIN_BLOCKED') ORDER BY id_log DESC LIMIT 10;`
5. **Captura 3:** pasado el bloqueo (60 s), iniciar sesión bien y mostrar el **correo con el código de 6 dígitos** (necesita SMTP).
6. **Captura 4 (opcional):** `php artisan test --filter=AutenticacionSeguraTest` (incluye bloqueo 429, código vencido y código reutilizado).

---

## Pendientes de la guía
- **Tablas 16, 17 y 18** (firewall, IDS e IPS): ver `docs/GUIA_ORACLE_CLOUD.md`.
- **Registro mensual de disponibilidad (S-09 / KPI R-13):** se necesita un monitor externo que consulte `http://IP_DEL_VPS:8000/up`. El informe no nombra la herramienta.
