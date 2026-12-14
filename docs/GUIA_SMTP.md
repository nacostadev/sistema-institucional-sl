# Guía paso a paso: configurar el correo (SMTP) del sistema

**Para:** el compañero o compañera que va a configurar el correo.
**Responsable del proyecto:** Naylin Acosta.
**Para qué sirve:** que el sistema envíe correos de verdad:

- El **código de verificación (OTP)** que llega al iniciar sesión (S-15).
- El enlace de **recuperación de cuenta**.
- La **boleta** de un pago validado.

Hoy esos correos no salen, porque falta la cuenta que los envía. Se usa **Gmail** con una **contraseña de aplicación**: un código de 16 letras que Google genera para que un programa pueda enviar correos sin usar la contraseña real de la cuenta. En esta guía, ese código es el **"token"**.

Tiempo estimado: 15 minutos.

---

## Resumen

1. Elegir una cuenta de Gmail personal que hará de remitente.
2. Activar en esa cuenta la verificación en 2 pasos.
3. Crear la contraseña de aplicación (el token).
4. Poner los datos en el archivo `.env` del sistema.
5. Probar con el comando `php artisan correo:prueba`.
6. Enviarle a Naylin lo que se indica al final.

---

## 1. Elegir la cuenta remitente

- Use una cuenta **@gmail.com personal**, por ejemplo una creada solo para el proyecto (`plataforma.sanluis.g5@gmail.com`).
- **No use** la cuenta institucional `@ucvvirtual.edu.pe` como remitente: en cuentas de una institución, el administrador suele bloquear las contraseñas de aplicación.
- Las cuentas institucionales sí pueden **recibir** los correos sin problema.

En adelante, esa cuenta es `CUENTA_GMAIL`.

---

## 2. Activar la verificación en 2 pasos

Google solo deja crear contraseñas de aplicación si la cuenta tiene la verificación en 2 pasos.

1. Entre con `CUENTA_GMAIL` a <https://myaccount.google.com/security>.
2. En **"Cómo inicias sesión en Google"**, pulse **Verificación en 2 pasos**.
3. Pulse **Activar** y siga los pasos (normalmente, con su número de celular).
4. Al terminar debe decir **"La verificación en 2 pasos está activada"**.

---

## 3. Crear la contraseña de aplicación (el token)

1. Con la misma cuenta, abra <https://myaccount.google.com/apppasswords>.
   - Si sale "La configuración que buscas no está disponible", falta el paso 2 o la cuenta no es personal (vea el punto 1).
2. En **Nombre de la app** escriba `Plataforma San Luis` y pulse **Crear**.
3. Google muestra un código de **16 letras** en 4 grupos, por ejemplo `abcd efgh ijkl mnop`. **Ese es el token.**
4. Cópielo en ese momento: Google **no lo vuelve a mostrar**. Si se pierde, bórrelo y cree otro.

> **Cuide el token como una contraseña.** Con él, cualquiera puede enviar correos a nombre de esa cuenta. No lo publique en grupos, no lo suba a GitHub y no lo ponga en el informe ni en capturas.

---

## 4. Poner los datos en el `.env`

### 4.1 Qué archivo se modifica

Se modifica **solo un archivo**: el `.env` de la carpeta del sistema.

| Dónde | Ruta del archivo |
|---|---|
| Sistema local | `D:\Temp\Universidad\2026-II\RISK\PROYECTO-G5\sistemaInstitucional_v2\sistema-institucionalSL\sistema-institucionalSL\.env` |
| VPS de AWS (cuando esté listo) | `/var/www/plataforma/.env` |

- **No** modifique `config/mail.php` ni ningún archivo `.php`. El sistema ya lee estos datos del `.env`.
- **No** use la carpeta `laboratorio-S02`: es una copia de laboratorio, no el sistema.
- `.env` es un archivo oculto de texto sin extensión. En Windows ábralo con el Bloc de notas o con VS Code. Si no aparece en el Explorador, active **Vista → Mostrar → Elementos ocultos**.
- El `.env` **no se sube a git** (está en `.gitignore`), así que el token no queda en el repositorio.

### 4.2 Qué líneas se cambian

Busque el bloque que empieza con `MAIL_` y déjelo así:

```dotenv
MAIL_MAILER=smtp
MAIL_SCHEME=null
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=CUENTA_GMAIL
MAIL_PASSWORD=TOKEN_SIN_ESPACIOS
MAIL_FROM_ADDRESS="CUENTA_GMAIL"
MAIL_FROM_NAME="Instituto San Luis"
```

| Línea | Qué poner | Cuidado |
|---|---|---|
| `MAIL_MAILER` | `smtp` | Con `log`, los correos se guardan en un archivo y no se envían. |
| `MAIL_HOST` / `MAIL_PORT` | `smtp.gmail.com` / `587` | El 587 usa conexión cifrada (STARTTLS). |
| `MAIL_USERNAME` | La cuenta Gmail completa | Ejemplo: `plataforma.sanluis.g5@gmail.com`. |
| `MAIL_PASSWORD` | El token de 16 letras **sin espacios** | Es el token, **no** la contraseña normal de Gmail. |
| `MAIL_FROM_ADDRESS` | **La misma** cuenta Gmail de `MAIL_USERNAME` | Si es otra, Gmail cambia el remitente o el correo termina en spam. |
| `MAIL_FROM_NAME` | `"Instituto San Luis"` | Nombre que ve quien recibe el correo. |

No cambie ninguna otra línea del `.env`: hay llaves de cifrado (`APP_KEY`, `PII_HMAC_KEY`) que, si se tocan, dejan ilegibles los datos.

Guarde el archivo.

### 4.3 Hacer que el sistema lea los cambios

Abra **PowerShell en la carpeta del sistema**. En el Explorador, entre a la carpeta, escriba `powershell` en la barra de direcciones y pulse Enter. Ejecute:

```powershell
php artisan config:clear
```

Debe decir `Configuration cache cleared successfully`.

---

## 5. Probar el envío

En la misma ventana de PowerShell, cambie el correo por uno que usted pueda abrir:

```powershell
php artisan correo:prueba su_correo@ucvvirtual.edu.pe
```

**Si funciona**, verá:

```text
Mailer: smtp
Servidor: smtp.gmail.com:587
Usuario: CUENTA_GMAIL
Remitente: CUENTA_GMAIL
Correo de prueba enviado a su_correo@ucvvirtual.edu.pe. Revise la bandeja de entrada y la de spam.
```

Abra ese buzón. Debe llegar **"Prueba SMTP - Plataforma Académica"** en menos de un minuto. Si no aparece, revise **Spam** u **Otros**.

**Si sale "No se pudo enviar: ..."**, busque el mensaje en esta tabla:

| Mensaje (en inglés) | Qué significa | Solución |
|---|---|---|
| `Failed to authenticate` / `535 5.7.8 Username and Password not accepted` | Usuario o token incorrectos | Revise `MAIL_USERNAME` y que `MAIL_PASSWORD` sea el token sin espacios. Si sigue fallando, cree otro token (paso 3). |
| `534 5.7.9 Application-specific password required` | Se puso la contraseña normal de Gmail | Use el token del paso 3. |
| `Connection could not be established` / `timed out` | La red bloquea el puerto 587 | Pruebe con otra red (por ejemplo, datos del celular). |
| Dice `Mailer: log` | El `.env` no se guardó o no se limpió la caché | Guarde el `.env` y repita `php artisan config:clear`. |

---

## 6. Qué enviarle a Naylin Acosta

Cuando la prueba funcione, envíe a **Naylin Acosta**:

1. **La cuenta Gmail remitente** (`CUENTA_GMAIL`). No es secreta.
2. **Una captura del correo de prueba recibido** en la bandeja (asunto "Prueba SMTP - Plataforma Académica"). En la captura **no** debe verse el token.
3. **Una captura de PowerShell** con el mensaje "Correo de prueba enviado a ...".
4. **El token**, del `.env`.

**No envíe** la contraseña normal de la cuenta Gmail. Nadie la necesita.

---

## 7. Después: lo que hace Naylin

Con el correo funcionando en su PC:

1. `php artisan config:clear` (si el token se lo pasaron).
2. `php artisan correo:prueba` a su correo, para confirmar.
3. Iniciar sesión en el sistema con un usuario cuyo correo sea un buzón que ella abre. El código OTP llega a ese buzón.
4. Tomar la captura del correo con el código: evidencia de S-15, "código recibido en una bandeja de correo real (SMTP)".
5. En el VPS de AWS, poner los mismos datos `MAIL_*` en `/var/www/plataforma/.env` y ejecutar `php artisan config:cache`.

### Si hay que anular el token

Si el token se filtró o ya no se usa: <https://myaccount.google.com/apppasswords> → ícono de papelera junto a "Plataforma San Luis". Desde ese momento deja de funcionar y hay que crear otro.
