# Guía paso a paso: AWS (Amazon EC2), despliegue del sistema y firewall, IDS e IPS

Esta guía arma desde cero el escenario del informe (RN-09, PL-01 a PL-09 y Tablas 16, 17 y 18):

- **Un solo VPS** en AWS (Amazon EC2) con **Ubuntu Server 24.04 LTS ARM64** (procesador AWS Graviton).
- Laravel con `php artisan serve` en el **puerto 8000** y MySQL en el mismo servidor.
- **Firewall:** Security Group de AWS (R-08) y UFW (R-09).
- **IDS:** Snort (R-04) y Suricata (R-12), solo detectan.
- **IPS:** Fail2ban (R-15) y CrowdSec + Firewall Bouncer (R-03), bloquean.

Reemplaza a `docs/GUIA_ORACLE_CLOUD.md`: Oracle no tenía capacidad ARM libre. Desde la sección 7 los pasos son casi los mismos.

En los comandos, reemplace lo que está en MAYÚSCULAS (`IP_PUBLICA`, `MI_IP`, etc.). Ninguna contraseña ni llave se escribe en este documento.

> La consola de AWS cambia de diseño con frecuencia. Si un botón no tiene exactamente el nombre de esta guía, busque el más parecido en la misma pantalla.

---

## Índice

1. [Cómo queda el escenario](#1-cómo-queda-el-escenario)
2. [Cuenta de AWS y costos](#2-cuenta-de-aws-y-costos)
3. [Security Group (Firewall 1)](#3-security-group-firewall-1)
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
[AWS Security Group]  ── solo deja pasar 22 (SSH, solo su IP) y 8000 (web); 3306 cerrado
   │
   ▼
VPS EC2 Ubuntu 24.04 ARM64 (t4g.small, Graviton)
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

## 2. Cuenta de AWS y costos

### 2.1 Crear la cuenta

1. Entre a <https://aws.amazon.com> → **Create an AWS account** (o **Crear una cuenta de AWS**).
2. Correo, nombre de la cuenta (por ejemplo `plataforma-sl`), verificación del correo y contraseña.
3. Datos de contacto: tipo **Personal**.
4. Tarjeta: AWS la pide para verificar la identidad. Puede hacer una retención pequeña temporal.
5. Verificación por SMS o llamada.
6. **Plan:** elija **Free plan** (plan gratuito). Con él AWS no cobra: el uso se descuenta de los créditos de bienvenida (hasta US$ 200 en 6 meses, según las condiciones vigentes al registrarse).
7. La cuenta suele quedar activa en minutos. Entre a la consola: <https://console.aws.amazon.com>.

### 2.2 Qué máquina usar

> Esta sección solo **explica** qué se va a elegir y por qué. No hay que hacer nada aquí: cada dato se elige en la sección 4, en el paso que se indica.

- **t4g.small:** 2 vCPU ARM64 (Graviton) y **2 GB de RAM**. Está dentro de lo que permite el plan gratuito y cumple PL-01 (ARM64).
- Con 2 GB de RAM hay que agregar **2 GB de swap** (paso 6.2). Así MySQL, Suricata y CrowdSec caben juntos. Snort y Suricata se prueban por separado, como pide el informe, así que no corren a la vez.
- **Disco:** 20 GB gp3 (el plan gratuito cubre hasta 30 GB).
- **Región:** **US East (Ohio) `us-east-2`**, que es la que la consola abre por defecto en las cuentas nuevas (también sirve N. Virginia `us-east-1`). Lo importante es crear todo (Security Group, llave e instancia) en la **misma** región. La región en uso aparece en el panel de EC2 ("...in the United States (Ohio) Region").

### 2.3 Cosas que sí cuestan (dentro de los créditos)

- La **IP pública** de la instancia tiene un costo por hora pequeño. Se descuenta de los créditos.
- Si **detiene** (*Stop*) la instancia y la vuelve a encender, la IP pública **cambia**. Para el proyecto, no la detenga; o asigne una **Elastic IP** (EC2 → **Elastic IPs** → **Allocate** → **Associate** a la instancia), que se mantiene fija.
- Al terminar el curso: EC2 → instancia → **Instance state** → **Terminate**, y libere la Elastic IP si la creó. Así no queda nada consumiendo créditos.

---

## 3. Security Group (Firewall 1)

El **Security Group** es el firewall de red de AWS: filtra el tráfico **antes** de que llegue al VPS. Es el que pide el informe (R-08, A.8.22). Por defecto bloquea todo lo que entra; solo pasa lo que tenga una regla.

**No hay que crearlo por separado:** se crea dentro del asistente de la máquina virtual, en el paso **4.6**. Esta sección solo explica qué reglas lleva.

| Regla | Puerto | Quién puede entrar | Para qué |
|---|---|---|---|
| SSH | `22` | **Solo su IP** (`My IP`) | Que solo el administrador pueda entrar al servidor |
| Custom TCP | `8000` | **Cualquiera** (`Anywhere`, `0.0.0.0/0`) | La web de la plataforma (Laravel) |
| *(ninguna)* | `3306` | Nadie | MySQL queda cerrado a Internet (R-08) |

**Su IP pública** (la que AWS pone con *My IP*): ábrala en <https://ifconfig.me> y anótela; en el resto de la guía se llama **`MI_IP`** (se usa en Fail2ban y CrowdSec para no bloquearse a sí mismo). Si su internet de casa cambia de IP, tendrá que actualizar la regla del SSH (ver sección 17).

---

## 4. Crear la máquina virtual

Se hace todo en **una sola página** de AWS, que tiene varios recuadros uno debajo de otro. A la derecha hay un recuadro fijo llamado **Summary** (resumen) que se actualiza mientras usted completa los datos. Vaya recuadro por recuadro, de arriba hacia abajo, y **no pulse "Launch instance" hasta el paso 4.9**.

### 4.1 Abrir el asistente

1. En el buscador de arriba de la consola escriba `EC2` y entre a **EC2**.
2. En el panel de EC2 lea la frase *"You are using the following Amazon EC2 resources in the United States (Ohio) Region"*. Esa es la región en uso; no la cambie.
3. Menú de la izquierda → **Instances** → **Instances** → botón **Launch instances** (arriba a la derecha).
4. Se abre la página **Launch an instance**.

### 4.2 Recuadro "Name and tags" (nombre)

1. En **Name** escriba `vps-plataforma`.
2. No toque **Add additional tags**.

> Si ya escribió otro nombre (por ejemplo `server-institucional-sl`), también sirve: es solo una etiqueta.

### 4.3 Recuadro "Application and OS Images (Amazon Machine Image)" (sistema operativo)

Aquí se elige Ubuntu **24.04** para **ARM64**. Ojo: AWS propone por defecto la versión más nueva (**26.04**) en **x86**; hay que cambiar las dos cosas.

1. En la fila de logos (**Quick Start**), haga clic en el cuadro **Ubuntu**. Queda resaltado en azul.
2. Debajo aparece **Amazon Machine Image (AMI)** con un cuadro que dice *Ubuntu Server 26.04 LTS (HVM), SSD Volume Type*. Haga clic en la **flechita ▼** de la derecha de ese cuadro.
3. Se abre una lista con varias opciones parecidas. Elija la que tenga **exactamente** este título (normalmente es la **segunda** de la lista):

   > **Ubuntu Server 24.04 LTS (HVM), SSD Volume Type** — *Free tier eligible*

   Para no confundirse:

   | Opción de la lista | ¿Elegir? |
   |---|---|
   | Ubuntu Server **26.04** LTS (HVM), SSD Volume Type | **No** (versión distinta a la del informe) |
   | **Ubuntu Server 24.04 LTS (HVM), SSD Volume Type** | **Sí** |
   | Ubuntu **Pro** - Ubuntu Server Pro 26.04 / 24.04 … | No (versión de pago de Canonical) |
   | Ubuntu Server 22.04 LTS … **with SQL Server** … | No |
   | **Deep Learning** Base AMI … (Ubuntu 24.04) | No (trae software de IA que no se usa) |

   La segunda línea de la opción correcta muestra dos códigos, uno *(64-bit (x86))* y otro *(64-bit (Arm))*. En la región Ohio, en diciembre de 2026, fueron `ami-064e9f551eeaee19a (64-bit (x86)) / ami-054d829f056135088 (64-bit (Arm))`; los códigos cambian con el tiempo y entre regiones, así que guíese por el **título**.

   Atajo: en el buscador que aparece encima de la lista, escriba `Ubuntu Server 24.04` para que queden menos opciones.
4. Un poco más abajo hay un campo **Architecture** con el valor **64-bit (x86)**. Ábralo y elija **64-bit (Arm)**.
5. Compruebe en **Summary** (derecha), en **Software Image (AMI)**: debe decir *Canonical, Ubuntu, **24.04**, **arm64*** …

Si en el paso 4.4 no aparece `t4g.small`, casi siempre es porque la arquitectura quedó en x86: vuelva a este paso.

### 4.4 Recuadro "Instance type" (tamaño de la máquina)

Si el paso 4.3 quedó bien, este recuadro ya muestra una máquina **t4g** (por ejemplo **t4g.micro**, *AWS Graviton, 2 vCPU, 1 GiB Memory*). Hay que cambiarla por **t4g.small**, que tiene el doble de memoria.

1. Haga clic en la **flechita ▼** que está a la derecha del cuadro **Instance type** (el cuadro que dice `t4g.micro`).
2. Se abre una lista con un buscador arriba. Escriba `t4g.small`.
3. Elija la opción que dice:

   > **t4g.small** — *Family: t4g · AWS Graviton · 2 vCPU · 2 GiB Memory* — *Free tier eligible*

   No elija `t4g.micro` (1 GiB, no alcanza), ni `t4g.medium` o mayores (no están en el plan gratuito), ni ninguna `t3`/`t2` (son x86).
4. No toque el interruptor **All generations** ni **Compare instance types**.
5. Compruebe: el cuadro ahora dice **t4g.small** y **2 GiB Memory**; y en **Summary** (derecha), **Virtual server type (instance type)** = `t4g.small`.

Si la lista no muestra ninguna `t4g`, la arquitectura quedó en x86: vuelva al paso 4.3 y elija **64-bit (Arm)**.

### 4.5 Recuadro "Key pair and AWS service access" (llave para entrar por SSH)

1. En **Key pair name - required** hay un cuadro que dice *Select*. **No lo abra**: a su derecha, haga clic en el enlace **Create new key pair**.
2. Se abre una ventana. Complete:
   - **Key pair name:** `aws-plataforma`
   - **Key pair type:** **ED25519**
   - **Private key file format:** **.pem**
3. Pulse **Create key pair**.
4. El navegador descarga el archivo **`aws-plataforma.pem`** (en esta PC va a `D:\Descargas`). **Guárdelo:** AWS no lo vuelve a mostrar y sin él no se puede entrar al servidor. No lo envíe por chat ni correo.
5. La ventana se cierra y el cuadro **Key pair name** queda con `aws-plataforma`.
6. Debajo, en **Default AWS service access**, deje **sin marcar** la casilla **Enable default AWS service access**. El sistema no usa otros servicios de AWS.

### 4.6 Recuadro "Network settings" (red y Firewall 1)

1. En la esquina superior derecha de este recuadro pulse el botón **Edit**. El recuadro se amplía.
2. Deje como están:
   - **VPC:** la que aparece (termina en *(default)*).
   - **Subnet:** *No preference*.
3. **Auto-assign public IP:** elija **Enable** (para que la máquina tenga IP pública).
4. **Firewall (security groups):** deje marcado **Create security group**.
5. **Security group name:** borre `launch-wizard-1` y escriba `sg-plataforma`.
6. **Description:** borre el texto y escriba `Firewall 1 de la Plataforma Academica` (sin tildes; AWS no las acepta aquí).
7. En **Inbound Security Group Rules** ya viene una regla (**Security group rule 1**) para SSH. Ajústela:
   - **Type:** `ssh` (ya viene).
   - **Port range:** `22` (ya viene).
   - **Source type:** cambie `Anywhere` por **My IP**. Se llena solo con su IP.
   - **Description:** `SSH solo del administrador`.
8. Pulse **Add security group rule**. Aparece **Security group rule 2**:
   - **Type:** **Custom TCP**.
   - **Port range:** `8000`.
   - **Source type:** **Anywhere** (se llena con `0.0.0.0/0`).
   - **Description:** `Web de la plataforma Laravel`.
9. Puede salir un aviso amarillo diciendo que la regla con `0.0.0.0/0` permite todas las IP. Es correcto para el 8000: la web debe ser pública.
10. **No** agregue ninguna regla para el `3306`.
11. No toque **Advanced network configuration**.
12. Compruebe en **Summary**: **Firewall (security group)** = *New security group*.

### 4.7 Recuadro "Configure storage" (disco)

1. Verá una fila como: `1x [ 8 ] GiB [ gp3 ] Root volume`.
2. Cambie el **8** por **20**. Deje **gp3**.
3. Compruebe en **Summary**: **Storage (volumes)** = *1 volume(s) - 20 GiB*.

### 4.8 Recuadro "Advanced details"

No lo abra ni lo modifique.

### 4.9 Revisar el resumen y lanzar

En el recuadro **Summary** de la derecha debe ver:

| Campo del Summary | Debe decir |
|---|---|
| Number of instances | `1` |
| Software Image (AMI) | Canonical, Ubuntu, **24.04**, **arm64** … |
| Virtual server type (instance type) | `t4g.small` |
| Firewall (security group) | New security group |
| Storage (volumes) | 1 volume(s) - **20 GiB** |

Si todo coincide, pulse **Launch instance**.

### 4.10 Esperar a que encienda y copiar la IP

1. Aparece un mensaje verde **Success** con un código como `i-0abc123...`. Haga clic en ese código.
2. Se abre la lista **Instances** con su máquina. Espere de 1 a 3 minutos y pulse el botón de **recargar** (flecha circular) hasta ver:
   - **Instance state:** **Running**.
   - **Status check:** **3/3 checks passed** (o *2/2*, según la consola).
3. Marque la casilla a la izquierda de la máquina. Abajo se abre el detalle (pestaña **Details**).
4. Busque **Public IPv4 address** y pulse el ícono de copiar que está a su lado. Esa es **`IP_PUBLICA`**: anótela. La IP se puede compartir; la llave `.pem`, no.

### 4.11 Captura FW_01 (reglas del Firewall 1)

1. Menú de la izquierda → **Network & Security** → **Security Groups**.
2. Marque `sg-plataforma` (no el que se llama `default`).
3. Abajo, pestaña **Inbound rules**.

**📸 Captura `FW_01`:** las dos reglas, donde se vea el `22` limitado a su IP (`.../32`), el `8000` abierto a `0.0.0.0/0` y que no hay regla para el `3306`.

> Si la IP pública cambia: ocurre si **detiene** (*Stop*) la máquina y la vuelve a encender. Para el proyecto, no la detenga; o fíjela con una **Elastic IP** (sección 2.3).

---

## 5. Conectarse por SSH desde Windows

Windows 11 ya trae `ssh` y `scp`.

1. Copie la llave a su carpeta `.ssh` (si su navegador descarga en otra carpeta, cambie `D:\Descargas`):

```powershell
New-Item -ItemType Directory -Force "$env:USERPROFILE\.ssh"
```

```powershell
Copy-Item "D:\Descargas\aws-plataforma.pem" "$env:USERPROFILE\.ssh\aws-plataforma.pem"
```

2. Deje la llave legible solo por su usuario. Si no, `ssh` la rechaza con *UNPROTECTED PRIVATE KEY FILE*:

```powershell
icacls "$env:USERPROFILE\.ssh\aws-plataforma.pem" /inheritance:r /grant:r "$($env:USERNAME):(R)"
```

3. Cree o edite el archivo `config` de SSH:

```powershell
notepad "$env:USERPROFILE\.ssh\config"
```

Agregue (y revise que no se guarde como `config.txt`):

```text
Host aws-sl
    HostName IP_PUBLICA
    User ubuntu
    IdentityFile ~/.ssh/aws-plataforma.pem
    ServerAliveInterval 60
```

**Cambie `IP_PUBLICA`** por la **Public IPv4 address de la máquina de AWS** que copió en el paso 4.10 (por ejemplo `3.145.22.10`). **No** ponga la IP de su casa (`MI_IP`, la de ifconfig.me): esa solo se usa en el Security Group, Fail2ban y CrowdSec. Las otras líneas se copian tal cual.

4. Pruebe:

```powershell
ssh aws-sl
```

La primera vez pregunta si confía en el servidor: escriba `yes`. Debe ver el prompt `ubuntu@ip-172-31-...:~$`.

Cuando esto funcione, borre `D:\Descargas\aws-plataforma.pem` y avise con el alias `aws-sl`. Desde ahí Claude puede ejecutar por SSH los pasos 6 a 15. **No pegue la llave en el chat.**

---

## 6. Preparar Ubuntu

Todo lo que sigue se ejecuta **dentro del VPS** (después de `ssh aws-sl`).

### 6.1 Actualizar, nombre y hora de Lima

```bash
sudo apt update && sudo apt -y upgrade
sudo hostnamectl set-hostname vps-plataforma
echo '127.0.1.1 vps-plataforma' | sudo tee -a /etc/hosts                          # evita el aviso "unable to resolve host"
echo 'preserve_hostname: true' | sudo tee /etc/cloud/cloud.cfg.d/99-hostname.cfg  # que AWS no cambie el nombre al reiniciar
sudo timedatectl set-timezone America/Lima
echo America/Lima | sudo tee /etc/timezone
uname -m          # debe decir aarch64 (ARM64)
```

La zona horaria importa: Laravel escribe `seguridad.log` con hora de Lima (`APP_TIMEZONE`). Si el servidor quedara en UTC, Fail2ban vería los intentos con 5 horas de diferencia y los ignoraría.

Si `upgrade` instaló un kernel nuevo, reinicie con `sudo reboot` y vuelva a entrar.

### 6.2 Agregar 2 GB de swap

La t4g.small tiene 2 GB de RAM. El swap evita que MySQL o Suricata se cierren por falta de memoria.

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
free -h           # debe mostrar Swap: 2.0Gi
```

A diferencia de Oracle, la imagen Ubuntu de AWS **no** trae reglas de iptables propias, así que no hay nada que limpiar. Hasta activar UFW (sección 10), el servidor queda protegido solo por el Security Group.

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

Debe decir `127.0.0.1:3306`. Es la configuración por defecto de Ubuntu. Junto con el Security Group sin regla para 3306 cubre R-08.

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
scp "$env:USERPROFILE\Desktop\plataforma.sql" aws-sl:~/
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
scp "$env:USERPROFILE\Desktop\plataforma.tar.gz" aws-sl:~/
```

```powershell
scp -r public\build aws-sl:~/build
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
| `MAIL_*` | Los mismos de su PC, para que llegue el código de verificación (OTP). Ver `docs/GUIA_SMTP.md`. |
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

No cierre la sesión SSH actual. Abra **otra** terminal en su PC y pruebe `ssh aws-sl`. Si entra, todo está bien.

### 10.3 Probar el límite del puerto 8000

Desde su PC (PowerShell), abra 300 conexiones a la vez, como haría un ataque de saturación:

```powershell
$t = 1..300 | ForEach-Object { $c = New-Object System.Net.Sockets.TcpClient; [pscustomobject]@{c=$c; t=$c.ConnectAsync('IP_PUBLICA',8000)} }; Start-Sleep 4; "aceptadas: $(($t | ? { $_.t.Status -eq 'RanToCompletion' }).Count) de 300"; $t | % { $_.c.Dispose() }
```

Resultado de referencia (14/12/2026): **123 aceptadas de 300**; el resto se descartó. A los pocos segundos la web vuelve a responder con normalidad. En el VPS, el contador de la regla muestra los paquetes descartados:

```bash
sudo iptables -L ufw-before-input -n -v --line-numbers | sed -n '1,3p'
```

**📸 Captura `FW_02`:** la salida de `sudo ufw status verbose`, con *deny (incoming)*, el 22 en `LIMIT` y el 8000 en `ALLOW`. Agregue `sudo grep -n web8000 /etc/ufw/before.rules` para mostrar el límite del puerto web y el contador de la regla después de la prueba 10.3.

---

## 11. Snort (IDS 1)

R-04 (A.8.16): **solo detecta**. Una regla alerta cuando una petición HTTP contiene `<script`.

### 11.1 Saber el nombre de la tarjeta de red

```bash
ip -br a
```

Es la que tiene la IP `172.31.x.x`; en las instancias t4g de AWS suele ser `ens5`. En adelante: `INTERFAZ`.

### 11.2 Instalar

```bash
sudo apt install -y snort
```

El instalador pregunta la interfaz (escriba `INTERFAZ`) y la red local (escriba `172.31.0.0/16`, la red de la VPC *default*).

Luego fije la misma red en la configuración principal (por defecto dice `any`):

```bash
sudo sed -i 's|^ipvar HOME_NET any|ipvar HOME_NET 172.31.0.0/16|' /etc/snort/snort.conf
```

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
sudo snort -A console -q -k none -c /etc/snort/snort.conf -i INTERFAZ
```

- **Espere unos 30 segundos** antes de la prueba: Snort tarda en cargar sus reglas y no muestra nada mientras tanto.
- `-k none` es necesario en AWS: la tarjeta de red calcula las sumas de verificación (*checksum offload*) y, sin esta opción, Snort descarta los paquetes y no alerta.

Desde el navegador de su PC abra:

```text
http://IP_PUBLICA:8000/login?q=<script>alert(1)</script>
```

En la terminal del VPS debe aparecer una línea con `R-04 Posible XSS: <script en peticion HTTP` y su IP (también puede salir la regla incluida de Snort `WEB-MISC cross site scripting attempt`). Resultado de referencia (14/12/2026): alerta tanto con `<script` escrito tal cual como codificado `%3Cscript`, y ninguna con `?q=hola`. La página no ejecuta nada porque Blade escapa la salida; Snort solo avisa. Detenga con `Ctrl+C`.

**📸 Captura `IDS_01`:** la regla (`cat /etc/snort/rules/local.rules`) y la alerta en la consola.

Al terminar, **deje Snort detenido** (`sudo systemctl disable --now snort`) para probar Suricata por separado, como pide el informe. Con 2 GB de RAM, además, conviene no tener los dos IDS corriendo a la vez.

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

- En `vars:` → `address-groups:` cambie `HOME_NET` a `"[172.31.0.0/16]"`.
- Cambie **todas** las líneas `- interface: eth0` por `- interface: INTERFAZ` (hay dos o tres; la importante es la de `af-packet:`). Hasta que no se corrija, el servicio `suricata` aparece como *failed*: es normal.
- En `stream:` cambie `checksum-validation: yes` por `checksum-validation: no`. En AWS la tarjeta de red calcula las sumas de verificación después (*checksum offload*); si se dejan en `yes`, Suricata descarta las conexiones y no alerta (lo mismo que `-k none` en Snort).
- En `rule-files:` comente `- suricata.rules` y ponga la regla propia:

```yaml
rule-files:
#  - suricata.rules
  - /etc/suricata/rules/local.rules
```

En `/etc/default/suricata` cambie `IFACE=eth0` por `IFACE=INTERFAZ`.

No hace falta ejecutar `suricata-update`: el informe solo usa la regla propia, y así Suricata consume menos memoria. El servicio de Ubuntu usa `--af-packet`, es decir, **modo IDS** (solo observa, no bloquea), como pide PL-05.

Atajo con los mismos cambios (reemplace `ens5` si su interfaz es otra):

```bash
Y=/etc/suricata/suricata.yaml; sudo cp $Y $Y.orig
sudo sed -i 's|^    HOME_NET: "\[192.168.0.0/16,10.0.0.0/8,172.16.0.0/12\]"|    HOME_NET: "[172.31.0.0/16]"|' $Y
sudo sed -i 's|^  - interface: eth0|  - interface: ens5|' $Y
sudo sed -i '/^stream:/,/checksum-validation/s|^  checksum-validation: yes|  checksum-validation: no|' $Y
sudo sed -i 's|^  - suricata.rules|#  - suricata.rules\n  - /etc/suricata/rules/local.rules|' $Y
sudo sed -i 's|^IFACE=eth0|IFACE=ens5|' /etc/default/suricata
```

### 12.3 Regla

```bash
sudo mkdir -p /etc/suricata/rules
echo 'alert http any any -> $HOME_NET 8000 (msg:"R-12 Posible enumeracion de IDs en /modulos/{modulo}/{id}"; flow:established,to_server; http.uri; content:"/modulos/"; pcre:"/^\/modulos\/[a-z0-9\-]+\/\d+/"; threshold:type threshold, track by_src, count 15, seconds 60; classtype:web-application-attack; sid:1000002; rev:1;)' | sudo tee /etc/suricata/rules/local.rules
sudo suricata -T -c /etc/suricata/suricata.yaml -v 2>&1 | tail -3
sudo systemctl reset-failed suricata
sudo systemctl restart suricata
systemctl is-active suricata        # debe decir active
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

Resultado de referencia (14/12/2026): 3 peticiones normales no generaron alerta; al recorrer 20 IDs se generó **una** alerta R-12 al llegar a la petición 15.

### 12.5 Consumo en ARM64

Con Suricata corriendo:

```bash
uname -m
ps -C Suricata-Main,suricata -o pid,%cpu,%mem,rss,cmd
systemctl status suricata --no-pager | grep -E "Active|Memory|CPU"
free -h
```

Resultado de referencia (14/12/2026, t4g.small): `aarch64`; Suricata 7.0.3 usando **~64 MB** de memoria (servicio) y **menos de 1 % de CPU**; quedaron ~880 MB de RAM disponibles y el swap casi sin uso.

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

# Su IP tampoco se bloquea en la jaula sshd, que Ubuntu activa sola
sudo tee /etc/fail2ban/jail.d/00-ignorar.local > /dev/null <<'EOF'
[DEFAULT]
ignoreip = 127.0.0.1/8 ::1 MI_IP
EOF

touch /var/www/plataforma/storage/logs/seguridad.log
sudo systemctl enable --now fail2ban
sudo systemctl restart fail2ban
sudo fail2ban-client status laravel-login
```

- `banaction = ufw`: el bloqueo se agrega como regla de UFW, el mismo firewall de la sección 10.
- `ignoreip`: su propia IP nunca se bloquea, para no quedarse fuera. Si su proveedor de internet le cambia la IP (sección 17), use el rango `/24`, el mismo que puso en el Security Group, por ejemplo `38.190.127.0/24`.
- Ubuntu trae además la jaula `sshd` activada. `fail2ban-client status` muestra dos jaulas: `laravel-login, sshd`.
- `seguridad.log` aparece con el primer intento fallido. Mientras no exista, `fail2ban-regex` muestra `Lines: 0`.

Revise que el filtro reconoce las líneas:

```bash
sudo fail2ban-regex /var/www/plataforma/storage/logs/seguridad.log /etc/fail2ban/filter.d/laravel-login.conf
```

### 13.2 Probar desde otra IP: AWS CloudShell

Hace falta una IP distinta a la suya, porque la suya está en `ignoreip`. AWS trae una terminal gratuita en el navegador: en la consola, arriba, el ícono **CloudShell** (`>_`). Su tráfico sale con una IP de AWS, distinta a la suya.

En **CloudShell**:

```bash
URL=http://IP_PUBLICA:8000
for i in 1 2 3 4 5 6; do
  T=$(curl -s --max-time 5 -c c.txt -b c.txt $URL/login | grep -oP 'name="_token" value="\K[^"]+')
  C=$(curl -s --max-time 5 -o /dev/null -w "%{http_code}" -c c.txt -b c.txt \
       --data-urlencode "_token=$T" --data-urlencode "usuario=prueba.ips" --data-urlencode "clave=incorrecta" $URL/login)
  [ "$C" = "000" ] && echo "intento $i: sin respuesta (IP bloqueada)" || echo "intento $i: $C"
  sleep 1
done
curl -s ifconfig.me; echo "  <- IP de CloudShell"
```

Los primeros 5 responden 302 (credenciales incorrectas). Después la IP queda bloqueada y las peticiones ya no reciben respuesta.

**Resultado de referencia** (prueba hecha en este VPS):

```
intento 1: 302   …   intento 5: 302
intento 6: sin respuesta (IP bloqueada)
intento 7: sin respuesta (IP bloqueada)

Status for the jail: laravel-login
|  |- Total failed:	5
   |- Currently banned:	1
   `- Banned IP list:	<IP de origen>

[ 1] Anywhere    REJECT IN    <IP de origen>    # by Fail2Ban after 5 attempts against laravel-login
```

La regla de UFW queda en la posición 1, antes del `ALLOW 8000`, y por eso la IP deja de ver la página. Fail2ban usa unos **20 MB** de memoria.

En el VPS:

```bash
sudo fail2ban-client status laravel-login
sudo ufw status numbered | head
tail -6 /var/www/plataforma/storage/logs/seguridad.log
```

**📸 Captura `IPS_01`:** `fail2ban-client status laravel-login` con la IP en *Banned IP list*, la regla `DENY` que agregó en UFW y las líneas `LOGIN_FAILED` de esa IP.

Desbloquear después de la captura:

```bash
sudo fail2ban-client set laravel-login unbanip IP_DE_CLOUDSHELL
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
- `base-http-scenarios` incluye el escenario de inyección SQL. En CrowdSec 1.8 se llama `crowdsecurity/http-sqli-probbing-detection` (así, con doble *b*, es el nombre oficial del hub).
- El instalador detecta solo lo que hay en el VPS y agrega además `sshd`, `linux`, `mysql` y `suricata`. El bouncer queda registrado solo: `sudo cscli bouncers list` muestra `cs-firewall-bouncer-…`.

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

Si su proveedor le cambia la IP, ponga el rango `/24`, igual que en el Security Group (por ejemplo `38.190.127.0/24`).

En versiones antiguas sin `allowlists`, use el parser de *whitelists* (`/etc/crowdsec/parsers/s02-enrich/mywhitelists.yaml`).

Compruebe que lee el archivo y entiende las líneas:

```bash
sudo cscli metrics show acquisition
sudo cscli explain --file /var/www/plataforma/storage/logs/accesos.log --type apache2 | tail -15
sudo cscli bouncers list
```

### 14.3 Probar desde CloudShell

En **CloudShell**:

```bash
URL=http://IP_PUBLICA:8000
for p in "1%20UNION%20SELECT%20NULL--" "1'%20UNION%20SELECT%20user%28%29--" "1%20UNION%20ALL%20SELECT%20%40%40version--" \
         "information_schema.tables" "1%20AND%20SLEEP%285%29--" "1%20AND%20BENCHMARK%281000000,MD5%281%29%29--" \
         "1%20UNION%20SELECT%20LOAD_FILE%28'/etc/passwd'%29--" "1%20AND%20SUBSTRING%28version%28%29,1,1%29=5--" \
         "1%20AND%20SUBSTR%28user%28%29,1,1%29='r'--" "1%20AND%20pg_sleep%285%29--" "1%20UNION%20SELECT%20NULL%2cNULL%2cNULL--" \
         "1%20AND%20HEX%28database%28%29%29--" "1%20AND%20UPPER%28user%28%29%29='ROOT'--" \
         "1'%20AND%20extractvalue%281,concat%280x7e,%40%40version%29%29--" "1%20UNION%20SELECT%20DISTINCT%28table_name%29%20FROM%20information_schema.tables--"; do
  C=$(curl -s --max-time 5 -o /dev/null -w "%{http_code}" "$URL/modulos/estudiantes?buscar=$p"); [ "$C" = 000 ] && echo -n "BLOQUEADO " || echo -n "$C "
done; echo
sleep 12
curl -s --max-time 5 -o /dev/null -w "despues: %{http_code}\n" $URL/login || echo "despues: BLOQUEADO"
curl -s ifconfig.me; echo "  <- IP de CloudShell"
```

> **Por qué las cargas van codificadas (`%28` en vez de `(`):** CrowdSec compara contra una lista de patrones escritos así (`sleep%28`, `%20union%20select%20`, `%40%40version`…). Una carga con paréntesis sin codificar no cuenta. El escenario pide **más de 10 cargas distintas** de la misma IP en poco tiempo.

En el VPS:

```bash
sudo cscli alerts list
sudo cscli decisions list
sudo iptables -L CROWDSEC_CHAIN -n -v | head -4
grep buscar= /var/www/plataforma/storage/logs/accesos.log | tail -5
```

Debe aparecer la IP de CloudShell con el escenario `crowdsecurity/http-sqli-probbing-detection` y una decisión `ban` de 4 horas. Desde CloudShell la web ya no responde.

**Resultado de referencia** (prueba hecha en este VPS):

```
302 302 302 302 302 302 302 302 302 302 302 302 302 302 302
despues: BLOQUEADO

| 1 | Ip:<IP de origen> | crowdsecurity/http-sqli-probbing-detection | ... | ban:1 |
| 1 | crowdsec | Ip:<IP de origen> | crowdsecurity/http-sqli-probbing-detection | ban | ... | 11 | 3h59m33s |

Chain CROWDSEC_CHAIN
 15  900 DROP  ...  match-set crowdsec-blacklists-0 src /* CrowdSec: crowdsec */
```

Las 15 peticiones reciben 302 porque `/modulos` pide sesión. El bloqueo llega unos segundos después: el bouncer consulta a CrowdSec cada 10 s.

**Memoria con todo encendido** (t4g.small, 2 GB): MySQL 406 MB · CrowdSec 108 MB · Suricata 65 MB · Laravel 64 MB · Fail2ban 21 MB · bouncer 9 MB. Quedan unos **760 MB** disponibles y el swap sin uso.

**📸 Captura `IPS_02`:** `cscli alerts list` y `cscli decisions list` con la IP bloqueada, y las líneas de `accesos.log` con los patrones.

Desbloquear:

```bash
sudo cscli decisions delete --ip IP_DE_CLOUDSHELL
```

Si no la desbloquea, se libera sola a las 4 horas. CloudShell puede cambiar de IP al reabrirse.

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

> **Orden:** primero las cargas SQL (14.3) y enseguida los 5 logins (13.2), en menos de 10 segundos. CrowdSec bloquea unos segundos después (el bouncer consulta cada 10 s), y en ese tiempo los logins todavía llegan. Al revés no se puede: Fail2ban bloquea al instante y las cargas SQL ya no llegarían.

Revisión con los dos bloqueos puestos y desbloqueo de uno en uno:

```bash
IP=IP_DE_CLOUDSHELL
sudo fail2ban-client status laravel-login | grep -E "Currently banned|Banned IP"
sudo ufw status numbered | grep -i fail2ban
sudo cscli decisions list -o raw | cut -d, -f1-6
sudo ipset list crowdsec-blacklists-0 | sed -n '/Members/,$p'
sudo fail2ban-client set laravel-login unbanip $IP     # quita solo el de Fail2ban
sudo ufw status numbered | grep -ci fail2ban            # la regla de UFW desaparece
sudo cscli decisions list                               # la de CrowdSec sigue ahí
```

En CloudShell la web sigue sin responder: CrowdSec la mantiene bloqueada. Después `sudo cscli decisions delete --ip $IP` y a los 10 s vuelve a responder.

**Resultado de referencia** (prueba hecha en este VPS, la misma IP bloqueada por los dos):

| Paso | Fail2ban (UFW) | CrowdSec (ipset) | Acceso web |
|---|---|---|---|
| Después de las dos pruebas | `REJECT IN <IP>` en UFW | `ban` `http-sqli-probbing-detection`, IP en `crowdsec-blacklists-0` | 000 (bloqueado) |
| Quitar solo Fail2ban | Sin regla | Sigue la decisión | 000 (lo sigue bloqueando CrowdSec) |
| Quitar CrowdSec | Sin regla | Sin decisión | 200 |

`iptables -L INPUT` muestra `CROWDSEC_CHAIN` en la posición 1 y después las cadenas `ufw-*`. Cada herramienta pone y quita solo sus propias reglas.

---

## 16. Capturas para el informe (PL-09)

| Captura | Va en el informe donde dice | Sección |
|---|---|---|
| `FW_01` | Figura pendiente: reglas del Security Group de AWS | 4.11 |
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
| No aparece `t4g.small` | La arquitectura de la AMI quedó en *x86* | Paso 4.3: elija **64-bit (Arm)**. |
| "You are not authorized" o cuenta "pending verification" al lanzar | La cuenta nueva todavía se está activando | Espere unos minutos y revise el correo de AWS. |
| `ssh` dice *UNPROTECTED PRIVATE KEY FILE* | Permisos de la llave en Windows | Comando `icacls` del paso 5. |
| `ssh` se queda esperando | Cambió su IP pública | EC2 → **Security Groups** → `sg-plataforma` → pestaña **Inbound rules** → **Edit inbound rules** → en la regla 22, Source **My IP** → **Save rules**. |
| `ssh` dice *Connection timed out* aunque el Security Group tiene la regla 22 con *My IP* | Su proveedor de internet cambia su IP pública cada cierto tiempo dentro de un mismo bloque (por ejemplo `38.190.127.68` → `.127` → `.65`) | Compruebe con `(Invoke-WebRequest -UseBasicParsing https://checkip.amazonaws.com).Content` varias veces. Si solo cambia el último número, en la regla 22 ponga Source **Custom** `38.190.127.0/24` (los 256 números del bloque) en vez de `/32`. Sigue limitado a su proveedor y barrio, no a todo Internet. |
| `ssh` deja de conectar tras detener y encender la instancia | La IP pública cambió | Copie la nueva IP en `~/.ssh/config`, o use una Elastic IP (sección 2.3). |
| `ssh` rechaza por unos segundos tras varias conexiones | `ufw limit` en el 22 (6 conexiones en 30 s) | Espere 30 segundos. |
| La web no abre desde fuera | Falta el 8000 en el Security Group o el servicio está caído | Paso 4.6 y `systemctl status plataforma`. |
| El login vuelve a pedir datos sin error | `SESSION_SECURE_COOKIE=true` con HTTP | `false` y `php artisan config:cache`. |
| Datos personales ilegibles o error de descifrado | `APP_KEY` o `PII_HMAC_KEY` distintas a las de su PC | Copiar las mismas llaves (paso 9.3). |
| MySQL o Suricata se cierran solos | Falta de memoria en la t4g.small | Revise el swap (paso 6.2) y no deje Snort y Suricata corriendo a la vez. |
| Fail2ban no bloquea | Hora del servidor distinta a Lima, o la IP de prueba está en `ignoreip` | Paso 6.1 y probar desde CloudShell. |
| CrowdSec no ve nada | Ruta mal escrita en `acquis.d` | `sudo cscli metrics show acquisition` debe mostrar líneas leídas. |
| Snort o Suricata no alertan | Interfaz equivocada (`eth0` en vez de `ens5`) | `ip -br a` y corregir la configuración. |
