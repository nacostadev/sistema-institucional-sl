# Copias de seguridad y Plan de Recuperación ante Desastres (DRP)

Controles del informe: **R-01** (A.8.13), **R-11** (A.8.24) y **R-13** (A.5.30).
Objetivos del BIA: **RTO ≤ 24 h** y **RPO ≤ 24 h**.

## 1. Qué hace el sistema

| Comando | Qué hace |
|---|---|
| `php artisan respaldo:mysql` | `mysqldump` → `.sql` en la carpeta del servidor; comprueba tamaño > 0 y la marca `Dump completed`; cifra una copia con 7-Zip **AES-256** (`.sql.7z`, también cifra los nombres) y la deja en la carpeta **fuera del servidor**. |
| `php artisan respaldo:restaurar-prueba [archivo]` | Restaura un `.sql` o `.sql.7z` en **otra** base de datos (`<bd>_restauracion_prueba`), compara filas por tabla y muestra el **RTO** y el **RPO** medidos. Nunca restaura sobre la base principal. |
| `php artisan schedule:list` | Muestra la tarea diaria `respaldo:mysql` (por defecto a las 02:00). |

Cada ejecución queda en `storage/logs/respaldos.log` (`RESPALDO_OK`, `RESPALDO_FALLIDO`, `RESTAURACION_PRUEBA_OK`).

Las credenciales de MySQL se leen del `.env` y se pasan a `mysqldump` mediante un archivo temporal de opciones que se borra al terminar.

## 2. Variables del `.env`

| Variable | Uso |
|---|---|
| `BACKUP_DIR` | Carpeta del servidor para los `.sql` (vacía = `storage/app/respaldos`). |
| `BACKUP_OFFSITE_DIR` | Carpeta **fuera del servidor**: carpeta sincronizada de Google Drive institucional o unidad externa. Obligatoria. |
| `BACKUP_7Z_PASSWORD` | Contraseña del `.7z` (mínimo 12 caracteres). Guardarla también fuera del servidor; sin ella no se puede restaurar el `.7z`. Cambiarla cada semestre o al rotar personal técnico. |
| `BACKUP_HORA` | Hora de la copia diaria (`02:00`). |
| `BACKUP_RESTORE_DB` | Nombre de la base de prueba (vacía = `<bd>_restauracion_prueba`). |
| `MYSQLDUMP_BIN`, `MYSQL_BIN`, `SEVENZIP_BIN` | Ejecutables. En Ubuntu: `mysqldump`, `mysql`, `7z`. |

## 3. Instalación en el VPS (Ubuntu Server 24.04 LTS ARM64)

```bash
sudo apt install mysql-client p7zip-full
crontab -e
# Tarea programada del servidor: ejecuta el planificador de Laravel cada minuto
* * * * * cd /ruta/del/sistema && php artisan schedule:run >> /dev/null 2>&1
# R-09: medición de CPU y RAM cada 5 minutos
*/5 * * * * /ruta/del/sistema/scripts/monitoreo_recursos.sh
```

Comprobar con `crontab -l` y `php artisan schedule:list`.

En Windows (entorno local) la tarea equivalente es el Programador de tareas ejecutando `php artisan schedule:run` cada minuto.

## 4. Revisión semanal (Check del PHVA)

1. `ls -l storage/app/respaldos` (o `BACKUP_DIR`): debe existir el `.sql` del día con tamaño mayor a 0.
2. Revisar la carpeta externa: debe existir el `.sql.7z` del día.
3. `grep RESPALDO storage/logs/respaldos.log | tail`: sin `RESPALDO_FALLIDO`.
4. Indicador: (respaldos exitosos ÷ respaldos programados) × 100, con meta ≥ 95 %.

## 5. DRP: recuperar la plataforma en un VPS nuevo

1. **Declarar la emergencia** (CISO) y anotar la hora de inicio: es el comienzo del RTO.
2. **Crear un VPS nuevo** en AWS (Amazon EC2) del mismo tipo (Ubuntu Server 24.04 LTS ARM64) e instalar PHP, Composer, MySQL Server, `mysql-client` y `p7zip-full`.
3. **Recuperar el código** desde Git: `git clone <repositorio> sistema && cd sistema && composer install --no-dev`.
4. **Restaurar el `.env`** guardado de forma segura. Debe ser el mismo `APP_KEY` y el mismo `PII_HMAC_KEY`; si no, los datos personales cifrados no se pueden leer.
5. **Crear la base vacía** en MySQL con el nombre de `DB_DATABASE`.
6. **Restaurar el último respaldo** desde la copia fuera del servidor:
   ```bash
   7z e -p ultimo_respaldo.sql.7z      # pide la contraseña de BACKUP_7Z_PASSWORD
   mysql -u USUARIO -p NOMBRE_BD < ultimo_respaldo.sql
   ```
   Para ensayarlo sin tocar ninguna base en uso, usar `php artisan respaldo:restaurar-prueba ultimo_respaldo.sql.7z`.
7. **Levantar Laravel**: `php artisan config:clear && php artisan serve --host=0.0.0.0 --port=8000`, y volver a crear las tareas del cron (sección 3).
8. **Verificar**: iniciar sesión con OTP y revisar matrículas, pagos y notas.
9. **Avisar a los usuarios** la dirección del VPS nuevo (el DNS solo aplica si existe un dominio público).
10. **Cerrar** anotando la hora de fin. RTO = fin − inicio (meta ≤ 24 h). RPO = hora del incidente − hora del respaldo restaurado (meta ≤ 24 h).

## 6. Simulacro semestral (bitácora)

| Campo | Valor |
|---|---|
| Fecha del simulacro | |
| Responsable (CISO / Líder de TI) | |
| Respaldo usado (archivo y fecha) | |
| Hora de inicio / hora de fin | |
| RTO medido | |
| RPO medido | |
| Errores encontrados | |
| Resultado (éxito / fallo) | |
| Mejoras para el plan | |
