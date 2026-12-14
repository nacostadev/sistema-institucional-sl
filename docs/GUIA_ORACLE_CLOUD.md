# Guía paso a paso: Oracle Cloud Free Tier, despliegue del sistema y firewall, IDS e IPS

> **Reemplazada por `docs/GUIA_AWS.md`.** Oracle no tuvo capacidad ARM libre (*Out of capacity*) y el despliegue pasó a AWS. Esta guía se conserva solo como referencia.

Esta guía arma desde cero el escenario del informe (RN-09, PL-01 a PL-09 y Tablas 16, 17 y 18):

- **Un solo VPS** de Oracle Cloud con **Ubuntu Server 24.04 LTS ARM64**.
- Laravel con `php artisan serve` en el **puerto 8000** y MySQL en el mismo servidor.
- **Firewall:** Oracle NSG (R-08) y UFW (R-09).
- **IDS:** Snort (R-04) y Suricata (R-12), solo detectan.
- **IPS:** Fail2ban (R-15) y CrowdSec + Firewall Bouncer (R-03), bloquean.

En los comandos, reemplace lo que está en MAYÚSCULAS (`IP_PUBLICA`, `MI_IP`, etc.). Ninguna contraseña ni llave se escribe en este documento.

> La consola de Oracle cambia de diseño con frecuencia. Si un botón no tiene exactamente el nombre de esta guía, busque el más parecido en el mismo menú.

---

## Índice

1. [Cómo queda el escenario](#1-cómo-queda-el-escenario)
2. [Límites de la capa gratuita que importan](#2-límites-de-la-capa-gratuita-que-importan)
3. [Red: VCN, Security List y NSG](#3-red-vcn-security-list-y-nsg-firewall-1)
4. [Crear la máquina virtual](#4-crear-la-máquina-virtual)
5. [Conectarse por SSH desde Windows](#5-conectarse-por-ssh-desde-windows)
6. [Preparar Ubuntu](#6-preparar-ubuntu)
7. [Instalar PHP, MySQL y Composer](#7-instalar-php-mysql-y-composer)
8. [Llevar la base de datos](#8-llevar-la-base-de-datos)
9. [Llevar el sistema y dejarlo como servicio](#9-llevar-el-sistema-y-dejarlo-como-servicio)
10. [UFW](#10-ufw-firewall-2)
11. [Snort](#11-snort-ids-1)
12. [Suricata](#12-suricata-ids-2)
13. [Fail2ban](#13-fail2ban-ips-1)
14. [CrowdSec + Firewall Bouncer](#14-crowdsec--firewall-bouncer-ips-2)
15. [Comprobar que Fail2ban y CrowdSec no chocan (PL-08)](#15-comprobar-que-fail2ban-y-crowdsec-no-chocan-pl-08)
16. [Capturas para el informe (PL-09)](#16-capturas-para-el-informe-pl-09)
17. [Problemas frecuentes](#17-problemas-frecuentes)

---

## 1. Cómo queda el escenario

```text
Internet (alumnos, docentes, personal)
   │
   ▼
[Oracle NSG]  ── solo deja pasar 22 (SSH, solo su IP) y 8000 (web); 3306 cerrado
   │
   ▼
VPS Ubuntu 24.04 ARM64
   ├─ [UFW]       deniega lo demás y limita conexiones repetidas por IP
   ├─ [Snort]     IDS: avisa si una petición trae <script            (R-04)
   ├─ [Suricata]  IDS: avisa si una IP recorre muchos IDs en /modulos/{módulo}/{id}   (R-12)
   ├─ [Fail2ban]  IPS: lee storage/logs/seguridad.log y bloquea tras 5 intentos fallidos (R-15)
   ├─ [CrowdSec]  IPS: lee storage/logs/accesos.log y bloquea patrones de inyección SQL (R-03)
   ├─ Laravel     php artisan serve en 0.0.0.0:8000
   └─ MySQL       solo escucha en 127.0.0.1:3306
```

**Los dos archivos de registro que usan los IPS ya los genera el sistema:**

| Archivo | Lo escribe | Ejemplo de línea | Lo lee |
|---|---|---|---|
| `storage/logs/seguridad.log` | `AuthController` en cada intento fallido de inicio de sesión | `2026-12-13 10:15:02 LOGIN_FAILED ip=203.0.113.7 motivo=invalid_credentials` | Fail2ban |
| `storage/logs/accesos.log` | Middleware `RegistroAccesos`, en cada petición | `203.0.113.7 - - [13/Dec/2026:10:15:02 -0500] "GET /login?buscar=%27%20OR%201%3D1-- HTTP/1.1" 200 5166 "-" "curl/8.5.0"` | CrowdSec |

¿Por qué hacen falta? Fail2ban y CrowdSec no leen la base de datos, solo leen archivos de texto. Antes, los intentos fallidos se guardaban solo en la tabla `audit_logs`. Además, `php artisan serve` no deja un registro de accesos como el de Apache o Nginx. Ahora Laravel escribe los dos archivos. Ninguno guarda el usuario ni la contraseña, y el token del enlace de recuperación de cuenta aparece como `[token]`.

**Orden recomendado:** secciones 3 a 9 (servidor y sistema funcionando), 10 (UFW), 11 y 12 (IDS) y al final 13 y 14 (IPS). Los IDS se prueban antes de los IPS para que los bloqueos no interfieran con sus pruebas.

---

## 2. Límites de la capa gratuita que importan

- **Región de origen (home region):** se eligió al registrarse y no se puede cambiar. Las máquinas ARM gratuitas solo se crean ahí.
- **Ampere A1 (ARM):** en total 4 OCPU y 24 GB de RAM gratis. Esta guía usa **2 OCPU y 12 GB** y deja la otra mitad para el VPS nuevo del simulacro DRP (S-09).
- **Disco:** 200 GB en total entre todos los discos. Cada máquina usa unos 50 GB.
- **Recuperación de máquinas ociosas:** Oracle puede apagar una instancia gratuita que pase 7 días casi sin uso de CPU, red y memoria. Durante el proyecto no suele pasar, pero conviene entrar de vez en cuando.
- **"Out of host capacity":** si al crear la máquina sale este error, no hay ARM libres en ese momento. Pruebe otro *Availability Domain* (AD-1, AD-2 o AD-3) o reintente más tarde. Pasar la cuenta a *Pay As You Go* suele resolverlo y no cobra mientras se quede dentro de los límites gratuitos, pero exige una tarjeta. Decídalo usted.

---

## 3. Red: VCN, Security List y NSG (Firewall 1)

La **VCN** (Virtual Cloud Network) es la red privada donde vive el VPS. Oracle tiene dos firewalls de red:

- **Security List:** se aplica a toda la subred.
- **NSG (Network Security Group):** se aplica solo a las máquinas que se le asignen. Es el que pide el informe (R-08, A.8.22).

Oracle deja pasar una conexión si **cualquiera** de los dos la permite. Por eso hay que quitar de la Security List lo que se quiere controlar con el NSG.

### 3.1 Crear la VCN

1. Entre a <https://cloud.oracle.com> con su cuenta.
2. Menú ☰ → **Networking** → **Virtual cloud networks**.
3. Arriba a la izquierda, en **Compartment**, deje el compartimento raíz (el que tiene el nombre de su cuenta).
4. Pulse **Actions** → **Start VCN Wizard** → **Create VCN with Internet Connectivity** → **Start VCN Wizard**.
5. **VCN name:** `vcn-plataforma`. Deje los rangos por defecto (VCN `10.0.0.0/16`, subred pública `10.0.0.0/24`).
6. **Next** → **Create**. Espere a que todo quede en verde y pulse **View VCN**.

### 3.2 Saber su IP pública

Desde su PC, abra <https://ifconfig.me> o, en PowerShell:

```powershell
(Invoke-WebRequest -UseBasicParsing https://ifconfig.me/ip).Content
```

Esa es `MI_IP`. Si su internet de casa cambia de IP, tendrá que actualizar la regla del SSH (paso 3.3).

### 3.3 Crear el NSG

1. Dentro de `vcn-plataforma`: pestaña o menú **Network Security Groups** → **Create Network Security Group**.
2. **Name:** `nsg-plataforma` → **Next**.
3. Agregue estas reglas (**+ Another Rule** para cada una):

| Dirección | Source Type | Source CIDR | IP Protocol | Destination Port Range | Descripción |
|---|---|---|---|---|---|
| Ingress | CIDR | `MI_IP/32` | TCP | `22` | SSH solo del administrador |
| Ingress | CIDR | `0.0.0.0/0` | TCP | `8000` | Web de la plataforma (Laravel) |
| Egress | CIDR | `0.0.0.0/0` | All Protocols | — | Salida para actualizaciones |

4. **Create**.

**No** cree ninguna regla para el **3306**: MySQL queda cerrado a Internet (R-08).

### 3.4 Limpiar la Security List

1. Dentro de `vcn-plataforma` → **Security Lists** → **Default Security List for vcn-plataforma**.
2. En **Ingress Rules**, borre la regla de `0.0.0.0/0` TCP puerto `22`. El SSH queda controlado solo por el NSG.
3. Deje las reglas ICMP. Sirven para que la red funcione bien.
4. No toque las **Egress Rules**.

**📸 Captura `FW_01`:** las reglas del NSG `nsg-plataforma`, donde se vean el 22 limitado a su IP, el 8000 abierto y que no hay regla para el 3306.

---

## 4. Crear la máquina virtual

1. Menú ☰ → **Compute** → **Instances** → **Create instance**.
2. **Name:** `vps-plataforma`.
3. **Placement:** deje el *Availability Domain* que aparece. Si después sale "Out of capacity", vuelva y elija otro.
4. **Image and shape** → **Edit**:
   - **Change image** → **Canonical Ubuntu** → versión **24.04** (no la *Minimal*) → **Select image**.
   - **Change shape** → **Virtual machine** → **Ampere** → **VM.Standard.A1.Flex** → **2 OCPU** y **12 GB** de memoria → **Select shape**.
   - Compruebe que la imagen diga *aarch64*: es ARM64, como pide PL-01.
5. **Networking:**
   - **Primary network:** `vcn-plataforma`.
   - **Subnet:** la subred pública (`public subnet-vcn-plataforma`).
   - **Public IPv4 address:** asignar (*Assign a public IPv4 address*).
   - Active **Use network security groups to control traffic** y elija `nsg-plataforma`.
6. **Add SSH keys:** elija **Generate a key pair for me** y pulse **Download private key**. Guarde el archivo; Oracle no lo vuelve a mostrar.
7. **Boot volume:** deje el tamaño por defecto (unos 47–50 GB).
8. **Create**. Espere a que el estado pase a **RUNNING** (1 a 3 minutos).
9. En la página de la instancia copie la **Public IP address**. Esa es `IP_PUBLICA`.

---

## 5. Conectarse por SSH desde Windows

Windows 11 ya trae `ssh` y `scp`.

1. Mueva la llave descargada a su carpeta `.ssh` con un nombre claro:

```powershell
New-Item -ItemType Directory -Force "$env:USERPROFILE\.ssh"
```

```powershell
Move-Item "$env:USERPROFILE\Downloads\ssh-key-*.key" "$env:USERPROFILE\.ssh\oracle-plataforma.key"
```

2. Deje la llave legible solo por su usuario. Si no, `ssh` la rechaza con *UNPROTECTED PRIVATE KEY FILE*:

```powershell
icacls "$env:USERPROFILE\.ssh\oracle-plataforma.key" /inheritance:r /grant:r "$($env:USERNAME):(R)"
```

3. Cree o edite `C:\Users\user\.ssh\config` (archivo de texto sin extensión) y agregue:

```text
Host oracle-sl
    HostName IP_PUBLICA
    User ubuntu
    IdentityFile ~/.ssh/oracle-plataforma.key
    ServerAliveInterval 60
```

4. Pruebe:

```powershell
ssh oracle-sl
```

La primera vez pregunta si confía en el servidor: escriba `yes`. Debe ver el prompt `ubuntu@vps-plataforma:~$`.

Cuando esto funcione, avise con el alias `oracle-sl`. Desde ahí Claude puede ejecutar por SSH los pasos 6 a 15. **No pegue la llave en el chat.**

---

## 6. Preparar Ubuntu

Todo lo que sigue se ejecuta **dentro del VPS** (después de `ssh oracle-sl`).

### 6.1 Actualizar y poner la hora de Lima

```bash
sudo apt update && sudo apt -y upgrade
sudo timedatectl set-timezone America/Lima
uname -m          # debe decir aarch64 (ARM64)
```

La zona horaria importa: Laravel escribe `seguridad.log` con hora de Lima (`APP_TIMEZONE`). Si el servidor quedara en UTC, Fail2ban vería los intentos con 5 horas de diferencia y los ignoraría.

Si `upgrade` instaló un kernel nuevo, reinicie con `sudo reboot` y vuelva a entrar.

### 6.2 Quitar las reglas de iptables que trae la imagen de Oracle

Las imágenes Ubuntu de Oracle traen reglas propias en `/etc/iptables/rules.v4` que rechazan todo salvo el 22. Si se dejan, el puerto 8000 no responde aunque el NSG lo permita, y chocan con UFW.

```bash
sudo iptables -L INPUT -n --line-numbers          # ver las reglas de Oracle (opcional: captura "antes")
sudo cp /etc/iptables/rules.v4 ~/rules.v4.oracle.bak
sudo systemctl disable --now netfilter-persistent
sudo iptables -P INPUT ACCEPT
sudo iptables -P FORWARD ACCEPT
sudo iptables -P OUTPUT ACCEPT
sudo iptables -F
```

Desde aquí y hasta activar UFW (sección 10), el servidor queda protegido solo por el NSG.

---

## 7. Instalar PHP, MySQL y Composer

Ubuntu 24.04 trae PHP 8.3, que cumple con lo que pide el sistema (`php ^8.2`), y MySQL 8.0 (el esquema pide 8.0.29 o superior).

```bash
sudo apt install -y php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-bcmath php8.3-intl php8.3-sqlite3 unzip composer \
  mysql-server mysql-client p7zip-full
php -v
mysql --version
```

### 7.1 Base de datos y usuario de la aplicación

```bash
sudo mysql
```

Dentro de MySQL (elija una contraseña fuerte y guárdela; no la comparta en el chat):

```sql
CREATE DATABASE sistema_institucional_sl CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE USER 'plataforma'@'localhost' IDENTIFIED BY 'CONTRASEÑA_FUERTE';
GRANT ALL PRIVILEGES ON sistema_institucional_sl.* TO 'plataforma'@'localhost';
-- Base aparte para la prueba de restauración de respaldos (respaldo:restaurar-prueba)
GRANT ALL PRIVILEGES ON `sistema_institucional_sl\_restauracion\_prueba`.* TO 'plataforma'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

### 7.2 Confirmar que MySQL no escucha hacia Internet

```bash
sudo ss -tlnp | grep 3306
```

Debe decir `127.0.0.1:3306`. Es la configuración por defecto de Ubuntu. Junto con el NSG sin regla para 3306 cubre R-08.

---

## 8. Llevar la base de datos

Se copia la base que ya tiene en su PC, con los datos y las evidencias que ya existen. Los datos personales están cifrados con `APP_KEY` y `PII_HMAC_KEY`, así que en el VPS hay que usar **las mismas dos llaves** del `.env` local (paso 9.3). Con otras llaves los datos no se podrían leer.

### 8.1 Exportar en su PC (PowerShell)

```powershell
& "C:\Program Files\MySQL\MySQL Server 9.1\bin\mysqldump.exe" -u root -p --single-transaction --routines --triggers --no-tablespaces --result-file="$env:USERPROFILE\Desktop\plataforma.sql" sistema_institucional_sl
```

- Le pedirá la contraseña de root de su MySQL local.
- Use `--result-file` y no `>`: en PowerShell, `>` guarda el archivo en UTF-16 y MySQL no lo puede importar.

### 8.2 Subirla e importarla

En su PC:

```powershell
scp "$env:USERPROFILE\Desktop\plataforma.sql" oracle-sl:~/
```

En el VPS:

```bash
sudo mysql sistema_institucional_sl < ~/plataforma.sql
sudo mysql -e "SELECT COUNT(*) AS usuarios FROM sistema_institucional_sl.usuario; SELECT COUNT(*) AS triggers FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='sistema_institucional_sl';"
shred -u ~/plataforma.sql      # el volcado tiene datos personales: no lo deje en el servidor
```

Se importa como root (`sudo mysql`) para que los triggers (por ejemplo, la inmutabilidad de `audit_logs`) se creen sin errores de permisos.

**Alternativa si la importación falla:** instalación limpia con `mysql < database/sql/001_instalacion_nueva.sql` y después `php artisan db:seed`. Así no se conservan los datos de las evidencias anteriores.

---

## 9. Llevar el sistema y dejarlo como servicio

### 9.1 Empaquetar en su PC

En la carpeta del proyecto (PowerShell). `git archive` toma solo lo que está en el último commit, así que primero confirme los cambios pendientes:

```powershell
npm run build
```

```powershell
git archive --format=tar.gz -o "$env:USERPROFILE\Desktop\plataforma.tar.gz" HEAD
```

```powershell
scp "$env:USERPROFILE\Desktop\plataforma.tar.gz" oracle-sl:~/
```

```powershell
scp -r public\build oracle-sl:~/build
```

`public/build` (CSS y JS compilados) no está en git. Se compila en su PC porque Vite 7 necesita Node 20.19 o superior y Ubuntu 24.04 trae Node 18.

### 9.2 Descomprimir e instalar dependencias (VPS)

```bash
sudo mkdir -p /var/www/plataforma
sudo chown ubuntu:ubuntu /var/www/plataforma
tar -xzf ~/plataforma.tar.gz -C /var/www/plataforma
mv ~/build /var/www/plataforma/public/build
cd /var/www/plataforma
composer install --no-dev --optimize-autoloader
cp docs/production.env.example .env
chmod 600 .env
```

### 9.3 Completar el `.env` del servidor

```bash
nano .env
```

| Variable | Valor en el VPS |
|---|---|
| `APP_KEY` y `PII_HMAC_KEY` | **Copie a mano los mismos valores del `.env` de su PC.** |
| `APP_ENV` / `APP_DEBUG` | `production` / `false` |
| `APP_URL` | `http://IP_PUBLICA:8000` |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `sistema_institucional_sl` / `plataforma` / la del paso 7.1 |
| `SESSION_SECURE_COOKIE` | **`false` mientras se use HTTP.** Con `true`, el navegador no devuelve la cookie de sesión por HTTP y el inicio de sesión falla. |
| `SESSION_DRIVER` / `CACHE_STORE` / `QUEUE_CONNECTION` | `file` / `file` / `sync`, igual que en su PC. |
| `MAIL_*` | Los mismos de su PC, para que llegue el código de verificación (OTP). |
| `BACKUP_*` | Ver `docs/RESPALDOS_Y_DRP.md`. |

Guarde con `Ctrl+O`, `Enter`, `Ctrl+X`. Luego:

```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan about | head -20
```

### 9.4 Servicio para `php artisan serve`

Así el sistema arranca solo al encender el VPS y se reinicia si se cae.

```bash
sudo tee /etc/systemd/system/plataforma.service > /dev/null <<'EOF'
[Unit]
Description=Plataforma Academica (php artisan serve, puerto 8000)
After=network.target mysql.service

[Service]
User=ubuntu
WorkingDirectory=/var/www/plataforma
Environment=PHP_CLI_SERVER_WORKERS=4
ExecStart=/usr/bin/php artisan serve --host=0.0.0.0 --port=8000
Restart=always

[Install]
WantedBy=multi-user.target
EOF
sudo systemctl daemon-reload
sudo systemctl enable --now plataforma
systemctl status plataforma --no-pager
```

`PHP_CLI_SERVER_WORKERS=4` deja que el servidor atienda 4 peticiones a la vez. Sin eso atiende una sola, y se nota en la prueba de carga de S-05.

### 9.5 Tareas programadas (respaldos y monitoreo)

```bash
crontab -e
```

Agregue:

```text
* * * * * cd /var/www/plataforma && php artisan schedule:run >> /dev/null 2>&1
*/5 * * * * /var/www/plataforma/scripts/monitoreo_recursos.sh
```

### 9.6 Probar

Desde su PC abra `http://IP_PUBLICA:8000`. Debe aparecer el login. Inicie sesión con el código que llega al correo. En el VPS:

```bash
tail -3 /var/www/plataforma/storage/logs/accesos.log
```

Deben aparecer sus visitas con **su IP pública**.

---

## 10. UFW (Firewall 2)

R-09 (A.8.20): denegar lo que no se usa y limitar las conexiones repetidas desde una misma IP.

### 10.1 Por qué el puerto 8000 no usa `ufw limit` tal cual

`ufw limit` bloquea una IP que abre **6 conexiones en 30 segundos**. Para SSH está bien. Para la web no: `php artisan serve` abre una conexión nueva por cada archivo (página, CSS, JS, íconos), así que un alumno que navega normalmente supera ese límite y quedaría bloqueado.

Por eso:

- **SSH (22):** `ufw limit` tal cual.
- **Web (8000):** se permite el puerto y se agrega una regla de límite **por IP** con un umbral alto dentro de la configuración de UFW. Más de 20 conexiones nuevas por segundo sostenidas desde una misma IP se descartan.

### 10.2 Configurar

```bash
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw limit 22/tcp comment 'SSH con limite de conexiones'
sudo ufw allow 8000/tcp comment 'Web Laravel'
```

Agregue el límite por IP para el 8000:

```bash
sudo nano /etc/ufw/before.rules
```

Busque la línea `# End required lines` y pegue **debajo**:

```text
# R-09: limita conexiones nuevas repetidas al puerto web desde una misma IP
-A ufw-before-input -p tcp --dport 8000 -m conntrack --ctstate NEW -m hashlimit --hashlimit-name web8000 --hashlimit-mode srcip --hashlimit-above 20/second --hashlimit-burst 60 -j DROP
```

Active y revise:

```bash
sudo ufw enable          # responda y
sudo ufw status verbose
```

No cierre la sesión SSH actual. Abra **otra** terminal en su PC y pruebe `ssh oracle-sl`. Si entra, todo está bien.

**📸 Captura `FW_02`:** la salida de `sudo ufw status verbose`, con *deny (incoming)*, el 22 en `LIMIT` y el 8000 en `ALLOW`. Agregue `sudo grep -n web8000 /etc/ufw/before.rules` para mostrar el límite del puerto web.

---

## 11. Snort (IDS 1)

R-04 (A.8.16): **solo detecta**. Una regla alerta cuando una petición HTTP contiene `<script`.

### 11.1 Saber el nombre de la tarjeta de red

```bash
ip -br a
```

Es la que tiene la IP `10.0.0.x`; en las máquinas ARM de Oracle suele ser `enp0s6`. En adelante: `INTERFAZ`.

### 11.2 Instalar

```bash
sudo apt install -y snort
```

El instalador pregunta la interfaz (escriba `INTERFAZ`) y la red local (escriba `10.0.0.0/16`).

### 11.3 Regla

```bash
echo 'alert tcp any any -> $HOME_NET 8000 (msg:"R-04 Posible XSS: <script en peticion HTTP"; flow:to_server,established; content:"script"; nocase; pcre:"/(<|%3C)script/i"; classtype:web-application-attack; sid:1000001; rev:1;)' | sudo tee /etc/snort/rules/local.rules
sudo snort -T -q -c /etc/snort/snort.conf -i INTERFAZ && echo CONFIG_OK
```

La regla busca `<script` escrito tal cual y también codificado como `%3Cscript`, que es como lo envía el navegador dentro de una URL o un formulario.

### 11.4 Probar

Deje Snort mostrando alertas en pantalla:

```bash
sudo systemctl stop snort
sudo snort -A console -q -c /etc/snort/snort.conf -i INTERFAZ
```

Desde el navegador de su PC abra:

```text
http://IP_PUBLICA:8000/login?q=<script>alert(1)</script>
```

En la terminal del VPS debe aparecer una línea con `R-04 Posible XSS: <script en peticion HTTP` y su IP. La página no ejecuta nada porque Blade escapa la salida; Snort solo avisa. Detenga con `Ctrl+C`.

**📸 Captura `IDS_01`:** la regla (`cat /etc/snort/rules/local.rules`) y la alerta en la consola.

Al terminar, **deje Snort detenido** (`sudo systemctl disable --now snort`) para probar Suricata por separado, como pide el informe.

---

## 12. Suricata (IDS 2)

R-12 (A.8.15): **solo detecta**. Una regla con umbral alerta cuando una misma IP envía muchas peticiones a `/modulos/{módulo}/{id}` cambiando el ID en poco tiempo. Esa ruta reemplazó a `/boleta?id_alumno=` de la versión inicial.

### 12.1 Instalar

```bash
sudo apt install -y suricata
suricata --build-info | grep -iE "^Suricata|host:"     # versión y arquitectura aarch64
```

### 12.2 Configurar la red y la interfaz

```bash
sudo nano /etc/suricata/suricata.yaml
```

- En `vars:` → `address-groups:` cambie `HOME_NET` a `"[10.0.0.0/16]"`.
- En `af-packet:` cambie `- interface: eth0` por `- interface: INTERFAZ`.
- En `rule-files:` agregue debajo de lo que haya:

```yaml
  - /etc/suricata/rules/local.rules
```

Si existe `/etc/default/suricata` con una línea `IFACE=eth0`, cámbiela también a `IFACE=INTERFAZ`.

### 12.3 Regla

```bash
sudo mkdir -p /etc/suricata/rules
echo 'alert http any any -> $HOME_NET 8000 (msg:"R-12 Posible enumeracion de IDs en /modulos/{modulo}/{id}"; flow:established,to_server; http.uri; content:"/modulos/"; pcre:"/^\/modulos\/[a-z0-9\-]+\/\d+/"; threshold:type threshold, track by_src, count 15, seconds 60; classtype:web-application-attack; sid:1000002; rev:1;)' | sudo tee /etc/suricata/rules/local.rules
sudo suricata -T -c /etc/suricata/suricata.yaml -v 2>&1 | tail -3
sudo systemctl restart suricata
```

`count 15, seconds 60`: alerta cuando la misma IP hace 15 peticiones a `/modulos/<módulo>/<número>` en un minuto. Un usuario normal edita o anula unos pocos registros; recorrer IDs seguidos es enumeración (IDOR). El sistema ya responde 403 a los registros ajenos; Suricata deja el aviso para revisarlo.

### 12.4 Probar

En el VPS:

```bash
sudo tail -f /var/log/suricata/fast.log
```

En su PC (PowerShell), simule a alguien que recorre IDs:

```powershell
1..20 | ForEach-Object { curl.exe -s -o NUL -w "%{http_code} " -X PUT "http://IP_PUBLICA:8000/modulos/estudiantes/$_" }
```

Las respuestas serán 419 (sin sesión ni token), y aun así Suricata ve las 20 peticiones. En `fast.log` debe aparecer `R-12 Posible enumeracion de IDs`.

### 12.5 Consumo en ARM64

Con Suricata corriendo:

```bash
uname -m
ps -C Suricata-Main,suricata -o pid,%cpu,%mem,rss,cmd
systemctl status suricata --no-pager | grep -E "Active|Memory|CPU"
free -h
```

**📸 Captura `IDS_02`:** la regla, la alerta en `fast.log`, `uname -m` = `aarch64` y el consumo de memoria y CPU de Suricata.

---

## 13. Fail2ban (IPS 1)

R-15 (A.8.5): lee `storage/logs/seguridad.log` y bloquea la IP que acumula 5 intentos fallidos.

### 13.1 Instalar y configurar

```bash
sudo apt install -y fail2ban

sudo tee /etc/fail2ban/filter.d/laravel-login.conf > /dev/null <<'EOF'
[Definition]
failregex = LOGIN_FAILED ip=<HOST> motivo=\S+
ignoreregex =
EOF

sudo tee /etc/fail2ban/jail.d/laravel-login.local > /dev/null <<'EOF'
[laravel-login]
enabled   = true
backend   = auto
filter    = laravel-login
logpath   = /var/www/plataforma/storage/logs/seguridad.log
port      = 8000
protocol  = tcp
maxretry  = 5
findtime  = 10m
bantime   = 1h
banaction = ufw
ignoreip  = 127.0.0.1/8 MI_IP
EOF

touch /var/www/plataforma/storage/logs/seguridad.log
sudo systemctl restart fail2ban
sudo fail2ban-client status laravel-login
```

- `banaction = ufw`: el bloqueo se agrega como regla de UFW, el mismo firewall de la sección 10.
- `ignoreip`: su propia IP nunca se bloquea, para no quedarse fuera.

Revise que el filtro reconoce las líneas:

```bash
sudo fail2ban-regex /var/www/plataforma/storage/logs/seguridad.log /etc/fail2ban/filter.d/laravel-login.conf
```

### 13.2 Probar desde otra IP: Oracle Cloud Shell

Hace falta una IP distinta a la suya, porque la suya está en `ignoreip`. Oracle trae una terminal gratuita en el navegador: en la consola, arriba a la derecha, el ícono **>_ Cloud Shell**. Su tráfico sale con una IP de Oracle, distinta a la suya.

En **Cloud Shell**:

```bash
URL=http://IP_PUBLICA:8000
for i in 1 2 3 4 5 6; do
  T=$(curl -s --max-time 5 -c c.txt -b c.txt $URL/login | grep -oP 'name="_token" value="\K[^"]+')
  curl -s --max-time 5 -o /dev/null -w "intento $i: %{http_code}\n" -c c.txt -b c.txt \
       --data-urlencode "_token=$T" --data-urlencode "usuario=prueba.ips" --data-urlencode "clave=incorrecta" $URL/login \
    || echo "intento $i: sin respuesta (IP bloqueada)"
done
curl -s ifconfig.me; echo "  <- IP de Cloud Shell"
```

Los primeros 5 responden 302 (credenciales incorrectas). Después la IP queda bloqueada y las peticiones ya no reciben respuesta.

En el VPS:

```bash
sudo fail2ban-client status laravel-login
sudo ufw status numbered | head
tail -6 /var/www/plataforma/storage/logs/seguridad.log
```

**📸 Captura `IPS_01`:** `fail2ban-client status laravel-login` con la IP en *Banned IP list*, la regla `DENY` que agregó en UFW y las líneas `LOGIN_FAILED` de esa IP.

Desbloquear después de la captura:

```bash
sudo fail2ban-client set laravel-login unbanip IP_DE_CLOUD_SHELL
```

---

## 14. CrowdSec + Firewall Bouncer (IPS 2)

R-03 (A.8.28 y A.8.26): detecta patrones de inyección SQL en el registro de accesos web y bloquea la IP en el firewall del servidor.

### 14.1 Instalar desde el repositorio oficial

```bash
curl -s https://install.crowdsec.net | sudo sh
sudo apt install -y crowdsec crowdsec-firewall-bouncer-iptables
sudo cscli collections install crowdsecurity/apache2 crowdsecurity/base-http-scenarios
```

- `crowdsecurity/apache2` lee el formato *Combined*, el mismo de `accesos.log`.
- `base-http-scenarios` incluye el escenario `http-sqli-probing` (patrones de inyección SQL).

### 14.2 Decirle qué archivo leer

```bash
sudo tee /etc/crowdsec/acquis.d/plataforma.yaml > /dev/null <<'EOF'
filenames:
  - /var/www/plataforma/storage/logs/accesos.log
labels:
  type: apache2
EOF
sudo systemctl restart crowdsec
```

Su IP no debe bloquearse por error:

```bash
sudo cscli allowlists create admin -d "IP del administrador"
sudo cscli allowlists add admin MI_IP
```

En versiones antiguas sin `allowlists`, use el parser de *whitelists* (`/etc/crowdsec/parsers/s02-enrich/mywhitelists.yaml`).

Compruebe que lee el archivo y entiende las líneas:

```bash
sudo cscli metrics show acquisition
sudo cscli explain --file /var/www/plataforma/storage/logs/accesos.log --type apache2 | tail -15
sudo cscli bouncers list
```

### 14.3 Probar desde Cloud Shell

En **Cloud Shell**:

```bash
URL=http://IP_PUBLICA:8000
for p in "1'%20OR%20'1'='1" "1%20UNION%20SELECT%20NULL--" "1'%20UNION%20SELECT%20user()--" \
         "1%20AND%20SLEEP(5)--" "1'%20AND%201=1--" "1;%20DROP%20TABLE%20usuario--" \
         "1%20UNION%20ALL%20SELECT%20@@version--" "1'%20OR%20''='" "information_schema.tables" \
         "1%20ORDER%20BY%2010--" "1'%20AND%20extractvalue(1,concat(0x7e,version()))--" \
         "1%20OR%201=1--" "admin'--" "1')%20OR%20('1'='1"; do
  curl -s --max-time 5 -o /dev/null -w "%{http_code} " "$URL/modulos/estudiantes?buscar=$p" || echo -n "BLOQUEADO "
done; echo
```

En el VPS:

```bash
sudo cscli alerts list
sudo cscli decisions list
```

Debe aparecer la IP de Cloud Shell con el escenario `crowdsecurity/http-sqli-probing` y una decisión `ban`. Desde Cloud Shell la web ya no responde.

**📸 Captura `IPS_02`:** `cscli alerts list` y `cscli decisions list` con la IP bloqueada, y las líneas de `accesos.log` con los patrones.

Desbloquear:

```bash
sudo cscli decisions delete --ip IP_DE_CLOUD_SHELL
```

> En el sistema, `buscar` se pasa a Eloquent con parámetros, así que la inyección no funciona (S-02). CrowdSec agrega la capa de red: corta a la IP que insiste.

---

## 15. Comprobar que Fail2ban y CrowdSec no chocan (PL-08)

Cada IPS lee un archivo distinto y bloquea en un lugar distinto:

| | Lee | Bloquea en |
|---|---|---|
| Fail2ban | `seguridad.log` (inicios de sesión fallidos) | Reglas de UFW |
| CrowdSec | `accesos.log` (peticiones web) | Su propia cadena de iptables/ipset (`CROWDSEC_CHAIN`) |

Verificación:

```bash
sudo systemctl is-active fail2ban crowdsec crowdsec-firewall-bouncer ufw
sudo ufw status numbered
sudo iptables -L INPUT -n --line-numbers | head -12      # deben verse las cadenas de ufw y de crowdsec
sudo ipset list -n
```

Haga las dos pruebas (13.2 y 14.3) una después de la otra y compruebe que cada bloqueo aparece solo en su herramienta, y que al desbloquear uno el otro sigue funcionando.

---

## 16. Capturas para el informe (PL-09)

| Captura | Va en el informe donde dice | Sección |
|---|---|---|
| `FW_01` | Figura pendiente: reglas del Oracle NSG | 3.4 |
| `FW_02` | Figura pendiente: reglas de UFW | 10.2 |
| `IDS_01` | Figura pendiente: regla de Snort y alerta generada | 11.4 |
| `IDS_02` | Figura pendiente: alerta de Suricata y prueba en ARM64 | 12.5 |
| `IPS_01` | Figura pendiente: IP bloqueada por Fail2ban tras intentos fallidos | 13.2 |
| `IPS_02` | Figura pendiente: bloqueo de una IP por el Bouncer de CrowdSec | 14.3 |

Guárdelas en `informe\evidencias\` con esos nombres.

---

## 17. Problemas frecuentes

| Síntoma | Causa probable | Solución |
|---|---|---|
| "Out of host capacity" al crear la VM | No hay ARM libres en ese momento | Otro *Availability Domain* o reintentar más tarde (sección 2). |
| `ssh` dice *UNPROTECTED PRIVATE KEY FILE* | Permisos de la llave en Windows | Comando `icacls` del paso 5. |
| `ssh` se queda esperando | Cambió su IP pública | Actualice `MI_IP` en la regla 22 del NSG. |
| `ssh` rechaza por unos segundos tras varias conexiones | `ufw limit` en el 22 (6 conexiones en 30 s) | Espere 30 segundos. |
| La web no abre desde fuera | Faltan reglas de iptables de Oracle por quitar, falta el 8000 en el NSG o el servicio está caído | Paso 6.2, paso 3.3 y `systemctl status plataforma`. |
| El login vuelve a pedir datos sin error | `SESSION_SECURE_COOKIE=true` con HTTP | `false` y `php artisan config:cache`. |
| Datos personales ilegibles o error de descifrado | `APP_KEY` o `PII_HMAC_KEY` distintas a las de su PC | Copiar las mismas llaves (paso 9.3). |
| Fail2ban no bloquea | Hora del servidor distinta a Lima, o la IP de prueba está en `ignoreip` | Paso 6.1 y probar desde Cloud Shell. |
| CrowdSec no ve nada | Ruta mal escrita en `acquis.d` | `sudo cscli metrics show acquisition` debe mostrar líneas leídas. |
| Snort o Suricata no alertan | Interfaz equivocada (`eth0` en vez de `enp0s6`) | `ip -br a` y corregir la configuración. |
