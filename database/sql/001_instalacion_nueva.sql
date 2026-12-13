-- =====================================================================
-- MODELO DE HERENCIA (Class Table Inheritance, PK compartida)
--
--                       persona  (supertipo: datos personales cifrados)
--                      /        \          discriminador: tipo_persona
--             empleado            estudiante
--          (tiene un cargo)    (código de estudiante)
--                 |
--              docente  (subtipo de empleado; su cargo debe ser docente)
--
--   persona 1 ─── 0..1 usuario   (una persona tiene como máximo una cuenta;
--                                 el correo puede repetirse entre personas)
--   usuario N ─── N    rol       (rol = permisos del sistema)
--   empleado N ── 1    cargo     (cargo = puesto laboral en la institución)
--
-- Cada subtipo usa como clave primaria el mismo id_persona del supertipo.
-- La pareja (id_persona, tipo_persona) se valida con una clave foránea
-- compuesta, de modo que una persona registrada como ESTUDIANTE no puede
-- insertarse por error en la tabla empleado (y viceversa).
--
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,ONLY_FULL_GROUP_BY';

USE sistema_institucional_sl;

-- =====================================================================
-- 1. SEGURIDAD: roles del sistema
-- =====================================================================

CREATE TABLE IF NOT EXISTS rol (
    id_rol BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL,
    descripcion VARCHAR(160) NOT NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_rol_codigo UNIQUE (codigo)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Roles de acceso al sistema (permisos). No confundir con cargo laboral.';

-- =====================================================================
-- 2. PERSONAS Y HERENCIA
-- =====================================================================

CREATE TABLE IF NOT EXISTS cargo (
    id_cargo BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL,
    nombre VARCHAR(120) NOT NULL,
    descripcion VARCHAR(255) NULL,
    es_docente BOOLEAN NOT NULL DEFAULT FALSE
        COMMENT 'TRUE si quien ocupa el cargo puede registrarse como docente',
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_cargo_codigo UNIQUE (codigo),
    CONSTRAINT uq_cargo_nombre UNIQUE (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Catálogo de cargos o puestos laborales de la institución.';

CREATE TABLE IF NOT EXISTS persona (
    id_persona BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tipo_persona ENUM('EMPLEADO','ESTUDIANTE') NOT NULL
        COMMENT 'Discriminador de la herencia',
    tipo_documento ENUM('DNI','CE','PASAPORTE') NOT NULL DEFAULT 'DNI',
    dni_cifrado TEXT NULL,
    dni_hash CHAR(64) NULL COMMENT 'HMAC-SHA256 del documento normalizado',
    nombres_cifrados TEXT NOT NULL,
    apellidos_cifrados TEXT NOT NULL,
    correo_cifrado TEXT NOT NULL,
    correo_hash CHAR(64) NOT NULL COMMENT 'HMAC-SHA256 del correo normalizado',
    telefono_cifrado TEXT NULL,
    fecha_nacimiento DATE NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_persona_tipo UNIQUE (id_persona, tipo_persona),
    CONSTRAINT uq_persona_documento UNIQUE (tipo_documento, dni_hash),
    INDEX ix_persona_correo_hash (correo_hash),
    CONSTRAINT ck_persona_hash_dni CHECK (dni_hash IS NULL OR CHAR_LENGTH(dni_hash) = 64),
    CONSTRAINT ck_persona_hash_correo CHECK (CHAR_LENGTH(correo_hash) = 64),
    CONSTRAINT ck_persona_documento_par CHECK ((dni_cifrado IS NULL) = (dni_hash IS NULL)),
    INDEX ix_persona_tipo_estado (tipo_persona, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Supertipo: datos personales (cifrados) comunes a empleados y estudiantes.';

CREATE TABLE IF NOT EXISTS empleado (
    id_persona BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    tipo_persona ENUM('EMPLEADO','ESTUDIANTE') NOT NULL DEFAULT 'EMPLEADO',
    cargo_id BIGINT UNSIGNED NOT NULL,
    codigo_empleado VARCHAR(40) NOT NULL,
    fecha_ingreso DATE NOT NULL,
    fecha_cese DATE NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_empleado_codigo UNIQUE (codigo_empleado),
    CONSTRAINT ck_empleado_tipo CHECK (tipo_persona = 'EMPLEADO'),
    CONSTRAINT ck_empleado_fechas CHECK (fecha_cese IS NULL OR fecha_cese >= fecha_ingreso),
    CONSTRAINT fk_empleado_persona FOREIGN KEY (id_persona, tipo_persona)
        REFERENCES persona(id_persona, tipo_persona),
    CONSTRAINT fk_empleado_cargo FOREIGN KEY (cargo_id) REFERENCES cargo(id_cargo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_empleado_cargo (cargo_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Subtipo de persona: trabajador de la institución con un cargo.';

CREATE TABLE IF NOT EXISTS empleado_cargo_historial (
    id_historial BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    empleado_id BIGINT UNSIGNED NOT NULL,
    cargo_id BIGINT UNSIGNED NOT NULL,
    vigente_desde DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    vigente_hasta DATETIME NULL,
    CONSTRAINT ck_historial_fechas CHECK (vigente_hasta IS NULL OR vigente_hasta >= vigente_desde),
    CONSTRAINT fk_historial_empleado FOREIGN KEY (empleado_id) REFERENCES empleado(id_persona)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_historial_cargo FOREIGN KEY (cargo_id) REFERENCES cargo(id_cargo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_historial_empleado (empleado_id, vigente_desde)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Historial de cargos de cada empleado. Lo alimentan triggers.';

CREATE TABLE IF NOT EXISTS docente (
    id_persona BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    especialidad VARCHAR(160) NOT NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_docente_empleado FOREIGN KEY (id_persona) REFERENCES empleado(id_persona)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Subtipo de empleado: personal que dicta clases.';

CREATE TABLE IF NOT EXISTS estudiante (
    id_persona BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    tipo_persona ENUM('EMPLEADO','ESTUDIANTE') NOT NULL DEFAULT 'ESTUDIANTE',
    codigo_estudiante VARCHAR(40) NOT NULL,
    fecha_ingreso DATE NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_estudiante_codigo UNIQUE (codigo_estudiante),
    CONSTRAINT ck_estudiante_tipo CHECK (tipo_persona = 'ESTUDIANTE'),
    CONSTRAINT fk_estudiante_persona FOREIGN KEY (id_persona, tipo_persona)
        REFERENCES persona(id_persona, tipo_persona)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Subtipo de persona: alumno de la institución.';

CREATE TABLE IF NOT EXISTS usuario (
    id_usuario BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    persona_id BIGINT UNSIGNED NOT NULL,
    nombre_usuario VARCHAR(80) NOT NULL,
    password VARCHAR(255) NOT NULL COMMENT 'Hash bcrypt/argon2, nunca texto plano',
    remember_token VARCHAR(100) NULL,
    ultimo_acceso_en DATETIME NULL,
    password_actualizado_en DATETIME NULL,
    password_anterior VARCHAR(255) NULL COMMENT 'Hash de la contraseña reemplazada (lo fija un trigger)',
    login_codigo_hash CHAR(64) NULL COMMENT 'HMAC del código de verificación enviado por correo',
    login_codigo_expira_en DATETIME NULL,
    login_codigo_intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    recuperacion_token_hash CHAR(64) NULL COMMENT 'HMAC del enlace de recuperación de cuenta',
    recuperacion_expira_en DATETIME NULL,
    estado ENUM('activo','inactivo','bloqueado') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_usuario_persona UNIQUE (persona_id),
    CONSTRAINT uq_usuario_nombre UNIQUE (nombre_usuario),
    CONSTRAINT uq_usuario_recuperacion UNIQUE (recuperacion_token_hash),
    CONSTRAINT ck_usuario_password CHECK (CHAR_LENGTH(password) >= 60),
    CONSTRAINT ck_usuario_login_codigo CHECK ((login_codigo_hash IS NULL) = (login_codigo_expira_en IS NULL)),
    CONSTRAINT ck_usuario_login_intentos CHECK (login_codigo_intentos <= 5),
    CONSTRAINT ck_usuario_recuperacion CHECK ((recuperacion_token_hash IS NULL) = (recuperacion_expira_en IS NULL)),
    CONSTRAINT fk_usuario_persona FOREIGN KEY (persona_id) REFERENCES persona(id_persona)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Cuenta de acceso. Pertenece a exactamente una persona.';

CREATE TABLE IF NOT EXISTS usuario_rol (
    id_usuario_rol BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    usuario_id BIGINT UNSIGNED NOT NULL,
    rol_id BIGINT UNSIGNED NOT NULL,
    asignado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_usuario_rol UNIQUE (usuario_id, rol_id),
    CONSTRAINT fk_usuario_rol_usuario FOREIGN KEY (usuario_id) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_usuario_rol_rol FOREIGN KEY (rol_id) REFERENCES rol(id_rol)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_usuario_rol_rol (rol_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 3. CATÁLOGO ACADÉMICO
-- =====================================================================

CREATE TABLE IF NOT EXISTS programa (
    id_programa BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(120) NOT NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_programa_nombre UNIQUE (nombre)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS periodo (
    id_periodo BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    codigo VARCHAR(30) NOT NULL,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    estado ENUM('planificado','activo','cerrado') NOT NULL DEFAULT 'planificado',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_periodo_codigo UNIQUE (codigo),
    CONSTRAINT ck_periodo_fechas CHECK (fecha_fin >= fecha_inicio)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS costo (
    id_costo BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre_concepto VARCHAR(160) NOT NULL,
    categoria ENUM('curso','pension','tramite','otro') NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_costo_concepto UNIQUE (nombre_concepto, categoria),
    CONSTRAINT ck_costo_monto CHECK (monto >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS curso (
    id_curso BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    programa_id BIGINT UNSIGNED NOT NULL,
    costo_id BIGINT UNSIGNED NULL,
    nombre VARCHAR(160) NOT NULL,
    descripcion TEXT NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_curso_programa_nombre UNIQUE (programa_id, nombre),
    CONSTRAINT fk_curso_programa FOREIGN KEY (programa_id) REFERENCES programa(id_programa)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_curso_costo FOREIGN KEY (costo_id) REFERENCES costo(id_costo)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS docente_habilitacion (
    id_habilitacion BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    docente_id BIGINT UNSIGNED NOT NULL,
    curso_id BIGINT UNSIGNED NOT NULL,
    habilitado BOOLEAN NOT NULL DEFAULT TRUE,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_habilitacion UNIQUE (docente_id, curso_id),
    CONSTRAINT fk_habilitacion_docente FOREIGN KEY (docente_id) REFERENCES docente(id_persona)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_habilitacion_curso FOREIGN KEY (curso_id) REFERENCES curso(id_curso)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS aula (
    id_aula BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    tipo ENUM('fisica','virtual') NOT NULL,
    capacidad SMALLINT UNSIGNED NOT NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_aula_nombre UNIQUE (nombre),
    CONSTRAINT ck_aula_capacidad CHECK (capacidad > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS seccion (
    id_seccion BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    curso_id BIGINT UNSIGNED NOT NULL,
    periodo_id BIGINT UNSIGNED NOT NULL,
    docente_id BIGINT UNSIGNED NOT NULL,
    nombre VARCHAR(80) NOT NULL,
    cupo_maximo SMALLINT UNSIGNED NOT NULL,
    estado ENUM('planificada','abierta','cerrada','cancelada') NOT NULL DEFAULT 'planificada',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_seccion UNIQUE (curso_id, periodo_id, nombre),
    CONSTRAINT ck_seccion_cupo CHECK (cupo_maximo > 0),
    CONSTRAINT fk_seccion_curso FOREIGN KEY (curso_id) REFERENCES curso(id_curso)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_seccion_periodo FOREIGN KEY (periodo_id) REFERENCES periodo(id_periodo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_seccion_docente FOREIGN KEY (docente_id) REFERENCES docente(id_persona)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_seccion_docente_periodo (docente_id, periodo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS horario (
    id_horario BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seccion_id BIGINT UNSIGNED NOT NULL,
    aula_id BIGINT UNSIGNED NOT NULL,
    dia_semana TINYINT UNSIGNED NOT NULL,
    hora_inicio TIME NOT NULL,
    hora_fin TIME NOT NULL,
    estado ENUM('activo','inactivo') NOT NULL DEFAULT 'activo',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT ck_horario_dia CHECK (dia_semana BETWEEN 1 AND 7),
    CONSTRAINT ck_horario_horas CHECK (hora_fin > hora_inicio),
    CONSTRAINT fk_horario_seccion FOREIGN KEY (seccion_id) REFERENCES seccion(id_seccion)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_horario_aula FOREIGN KEY (aula_id) REFERENCES aula(id_aula)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_horario_aula_dia (aula_id, dia_semana, hora_inicio, hora_fin),
    INDEX ix_horario_seccion (seccion_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 4. OPERACIÓN ACADÉMICA
-- =====================================================================

CREATE TABLE IF NOT EXISTS matricula (
    id_matricula BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estudiante_id BIGINT UNSIGNED NOT NULL,
    seccion_id BIGINT UNSIGNED NOT NULL,
    fecha_matricula DATE NOT NULL,
    precio_aplicado DECIMAL(10,2) NOT NULL DEFAULT 0,
    estado ENUM('formalizada','retirada','anulada') NOT NULL DEFAULT 'formalizada',
    registrado_por BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_matricula UNIQUE (estudiante_id, seccion_id),
    CONSTRAINT uq_matricula_seccion UNIQUE (id_matricula, seccion_id),
    CONSTRAINT ck_matricula_precio CHECK (precio_aplicado >= 0),
    CONSTRAINT fk_matricula_estudiante FOREIGN KEY (estudiante_id) REFERENCES estudiante(id_persona)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_matricula_seccion FOREIGN KEY (seccion_id) REFERENCES seccion(id_seccion)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_matricula_actor FOREIGN KEY (registrado_por) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_matricula_seccion_estado (seccion_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS evaluacion (
    id_evaluacion BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seccion_id BIGINT UNSIGNED NOT NULL,
    titulo VARCHAR(160) NOT NULL,
    ponderacion DECIMAL(5,2) NOT NULL,
    fecha_evaluacion DATE NOT NULL,
    estado ENUM('activa','anulada') NOT NULL DEFAULT 'activa',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_evaluacion_seccion UNIQUE (id_evaluacion, seccion_id),
    CONSTRAINT ck_evaluacion_ponderacion CHECK (ponderacion > 0 AND ponderacion <= 100),
    CONSTRAINT fk_evaluacion_seccion FOREIGN KEY (seccion_id) REFERENCES seccion(id_seccion)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_evaluacion_seccion (seccion_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE IF NOT EXISTS nota (
    id_nota BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    evaluacion_id BIGINT UNSIGNED NOT NULL,
    matricula_id BIGINT UNSIGNED NOT NULL,
    seccion_id BIGINT UNSIGNED NOT NULL,
    calificacion DECIMAL(5,2) NOT NULL,
    registrada_por BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_nota UNIQUE (evaluacion_id, matricula_id),
    CONSTRAINT ck_nota_rango CHECK (calificacion BETWEEN 0 AND 20),
    CONSTRAINT fk_nota_evaluacion FOREIGN KEY (evaluacion_id, seccion_id)
        REFERENCES evaluacion(id_evaluacion, seccion_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_nota_matricula FOREIGN KEY (matricula_id, seccion_id)
        REFERENCES matricula(id_matricula, seccion_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_nota_seccion FOREIGN KEY (seccion_id) REFERENCES seccion(id_seccion)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_nota_actor FOREIGN KEY (registrada_por) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sesion_clase (
    id_sesion BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    seccion_id BIGINT UNSIGNED NOT NULL,
    fecha DATE NOT NULL,
    tema TEXT NOT NULL,
    creada_por BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_sesion_seccion FOREIGN KEY (seccion_id) REFERENCES seccion(id_seccion)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_sesion_actor FOREIGN KEY (creada_por) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_sesion_seccion_fecha (seccion_id, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS asistencia (
    id_asistencia BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sesion_id BIGINT UNSIGNED NOT NULL,
    matricula_id BIGINT UNSIGNED NOT NULL,
    estado ENUM('presente','falta','tardanza','justificado') NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_asistencia UNIQUE (sesion_id, matricula_id),
    CONSTRAINT fk_asistencia_sesion FOREIGN KEY (sesion_id) REFERENCES sesion_clase(id_sesion)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_asistencia_matricula FOREIGN KEY (matricula_id) REFERENCES matricula(id_matricula)
        ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 5. FINANZAS
-- =====================================================================

-- Nota: cargo_adicional es un cobro (deuda) al estudiante; no tiene relación
-- con la tabla cargo (puesto laboral).
CREATE TABLE IF NOT EXISTS cargo_adicional (
    id_cargo BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    estudiante_id BIGINT UNSIGNED NOT NULL,
    periodo_id BIGINT UNSIGNED NOT NULL,
    costo_id BIGINT UNSIGNED NOT NULL,
    referencia_interna VARCHAR(100) NOT NULL,
    monto_aplicado DECIMAL(10,2) NOT NULL,
    fecha_cargo DATE NOT NULL,
    fecha_vencimiento DATE NULL,
    estado ENUM('pendiente','pagado','anulado') NOT NULL DEFAULT 'pendiente',
    registrado_por BIGINT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_cargo_referencia UNIQUE (referencia_interna),
    CONSTRAINT ck_cargo_monto CHECK (monto_aplicado > 0),
    CONSTRAINT ck_cargo_fechas CHECK (fecha_vencimiento IS NULL OR fecha_vencimiento >= fecha_cargo),
    CONSTRAINT fk_cargo_estudiante FOREIGN KEY (estudiante_id) REFERENCES estudiante(id_persona)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cargo_periodo FOREIGN KEY (periodo_id) REFERENCES periodo(id_periodo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cargo_costo FOREIGN KEY (costo_id) REFERENCES costo(id_costo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_cargo_actor FOREIGN KEY (registrado_por) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_cargo_estudiante_estado (estudiante_id, estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Pago manual (comprobante registrado por personal) o por pasarela (Izipay).
-- La boleta electrónica es el comprobante serie-número; se asigna al validar.
CREATE TABLE IF NOT EXISTS pago (
    id_pago BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    referencia_pago VARCHAR(20) NOT NULL COMMENT 'Referencia interna PAY-AAAA-NNNNNN (la asigna trg_pago_bi)',
    matricula_id BIGINT UNSIGNED NOT NULL,
    cargo_id BIGINT UNSIGNED NULL,
    monto DECIMAL(10,2) NOT NULL,
    moneda CHAR(3) NOT NULL DEFAULT 'PEN' COMMENT 'Código ISO 4217',
    metodo_pago VARCHAR(30) NULL COMMENT 'Tarjeta, billetera, etc.',
    pasarela ENUM('izipay','mercado_pago') NULL COMMENT 'NULL = pago manual',
    transaccion_externa_id VARCHAR(100) NULL COMMENT 'Id de la operación en la pasarela',
    respuesta_pasarela JSON NULL COMMENT 'Respuesta de la pasarela sin datos de tarjeta',
    serie_comprobante VARCHAR(20) NULL,
    numero_comprobante VARCHAR(30) NULL,
    evidencia_ref VARCHAR(255) NULL,
    fecha_pago DATETIME NULL COMMENT 'Fecha del pago confirmado',
    estado ENUM('pendiente','validado','rechazado','anulado') NOT NULL DEFAULT 'pendiente',
    registrado_por BIGINT UNSIGNED NULL,
    validado_por BIGINT UNSIGNED NULL,
    validado_en DATETIME NULL,
    motivo_anulacion VARCHAR(500) NULL,
    boleta_envio_estado ENUM('pendiente','enviado','fallido') NULL,
    boleta_enviada_en DATETIME NULL,
    boleta_envio_intentos TINYINT UNSIGNED NOT NULL DEFAULT 0,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_pago_referencia UNIQUE (referencia_pago),
    CONSTRAINT uq_pago_comprobante UNIQUE (serie_comprobante, numero_comprobante),
    CONSTRAINT uq_pago_transaccion UNIQUE (pasarela, transaccion_externa_id),
    CONSTRAINT ck_pago_monto CHECK (monto > 0),
    CONSTRAINT ck_pago_referencia CHECK (REGEXP_LIKE(referencia_pago, '^PAY-[0-9]{4}-[0-9]{6}$', 'c')),
    CONSTRAINT ck_pago_moneda CHECK (REGEXP_LIKE(moneda, '^[A-Z]{3}$', 'c')),
    CONSTRAINT ck_pago_manual CHECK (pasarela IS NOT NULL
        OR (transaccion_externa_id IS NULL AND respuesta_pasarela IS NULL
            AND serie_comprobante IS NOT NULL AND numero_comprobante IS NOT NULL AND fecha_pago IS NOT NULL)),
    CONSTRAINT ck_pago_validacion CHECK (estado <> 'validado' OR (validado_en IS NOT NULL AND fecha_pago IS NOT NULL
        AND serie_comprobante IS NOT NULL AND numero_comprobante IS NOT NULL
        AND (validado_por IS NOT NULL OR transaccion_externa_id IS NOT NULL))),
    CONSTRAINT ck_pago_rechazo CHECK (estado <> 'rechazado' OR pasarela IS NOT NULL),
    CONSTRAINT ck_pago_anulacion CHECK (estado <> 'anulado' OR motivo_anulacion IS NOT NULL),
    CONSTRAINT ck_pago_sin_tarjeta CHECK (NOT JSON_CONTAINS_PATH(respuesta_pasarela, 'one',
        '$**.cvv', '$**.cvc', '$**.pan', '$**.cardNumber', '$**.card_number')),
    CONSTRAINT ck_pago_boleta CHECK (boleta_envio_estado IS NULL OR validado_en IS NOT NULL),
    CONSTRAINT ck_pago_boleta_enviada CHECK ((boleta_envio_estado <=> 'enviado') = (boleta_enviada_en IS NOT NULL)),
    CONSTRAINT fk_pago_matricula FOREIGN KEY (matricula_id) REFERENCES matricula(id_matricula)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pago_cargo FOREIGN KEY (cargo_id) REFERENCES cargo_adicional(id_cargo)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pago_registrador FOREIGN KEY (registrado_por) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pago_validador FOREIGN KEY (validado_por) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_pago_matricula_estado (matricula_id, estado),
    INDEX ix_pago_fecha (fecha_pago),
    INDEX ix_pago_boleta (boleta_envio_estado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Historial inmutable de la operación financiera: una fila por cada evento del pago (triggers).
CREATE TABLE IF NOT EXISTS pago_detalle (
    id_detalle BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    pago_id BIGINT UNSIGNED NOT NULL,
    evento ENUM('registro','modificacion','pasarela','validacion','rechazo','anulacion','boleta') NOT NULL,
    estado_anterior ENUM('pendiente','validado','rechazado','anulado') NULL,
    estado_nuevo ENUM('pendiente','validado','rechazado','anulado') NOT NULL,
    monto DECIMAL(10,2) NOT NULL,
    moneda CHAR(3) NOT NULL,
    pasarela ENUM('izipay','mercado_pago') NULL,
    transaccion_externa_id VARCHAR(100) NULL,
    respuesta_pasarela JSON NULL,
    boleta_envio_estado ENUM('pendiente','enviado','fallido') NULL,
    actor_usuario_id BIGINT UNSIGNED NULL,
    registrado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CONSTRAINT fk_pago_detalle_pago FOREIGN KEY (pago_id) REFERENCES pago(id_pago)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_pago_detalle_actor FOREIGN KEY (actor_usuario_id) REFERENCES usuario(id_usuario)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX ix_pago_detalle_pago (pago_id, registrado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 6. AUDITORÍA (sólo inserción)
-- =====================================================================

CREATE TABLE IF NOT EXISTS audit_logs (
    id_log BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    creado_en DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    actor_usuario_id BIGINT UNSIGNED NULL,
    ip_origen VARCHAR(45) NULL,
    tabla VARCHAR(64) NOT NULL,
    registro_id BIGINT UNSIGNED NOT NULL,
    accion VARCHAR(40) NOT NULL,
    valores_anteriores JSON NULL,
    valores_nuevos JSON NULL,
    INDEX ix_audit_actor_fecha (actor_usuario_id, creado_en),
    INDEX ix_audit_recurso (tabla, registro_id, creado_en)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Bitácora inmutable. Sin FK al actor para conservarla aunque cambie el usuario.';

-- =====================================================================
-- 7. TRIGGERS DE INTEGRIDAD Y PERSISTENCIA
-- =====================================================================

DELIMITER $$

-- 7.1 Herencia: un docente debe ser un empleado con cargo docente activo.
DROP TRIGGER IF EXISTS trg_docente_bi$$
CREATE TRIGGER trg_docente_bi BEFORE INSERT ON docente
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM empleado e JOIN cargo c ON c.id_cargo = e.cargo_id
        WHERE e.id_persona = NEW.id_persona AND c.es_docente = TRUE
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Sólo un empleado con cargo docente puede registrarse como docente.';
    END IF;
END$$

-- 7.2 El tipo de persona no puede cambiar una vez creado su subtipo.
DROP TRIGGER IF EXISTS trg_persona_bu$$
CREATE TRIGGER trg_persona_bu BEFORE UPDATE ON persona
FOR EACH ROW
BEGIN
    IF NEW.tipo_persona <> OLD.tipo_persona THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No se puede cambiar tipo_persona: registre una nueva persona.';
    END IF;
END$$

-- 7.3 Un empleado que es docente no puede pasar a un cargo no docente.
DROP TRIGGER IF EXISTS trg_empleado_bu$$
CREATE TRIGGER trg_empleado_bu BEFORE UPDATE ON empleado
FOR EACH ROW
BEGIN
    IF NEW.cargo_id <> OLD.cargo_id
       AND EXISTS (SELECT 1 FROM docente d WHERE d.id_persona = NEW.id_persona AND d.estado = 'activo')
       AND NOT EXISTS (SELECT 1 FROM cargo c WHERE c.id_cargo = NEW.cargo_id AND c.es_docente = TRUE) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Inactive primero el registro docente antes de asignar un cargo no docente.';
    END IF;
END$$

-- 7.4 Historial automático de cargos.
DROP TRIGGER IF EXISTS trg_empleado_ai$$
CREATE TRIGGER trg_empleado_ai AFTER INSERT ON empleado
FOR EACH ROW
BEGIN
    INSERT INTO empleado_cargo_historial (empleado_id, cargo_id) VALUES (NEW.id_persona, NEW.cargo_id);
END$$

DROP TRIGGER IF EXISTS trg_empleado_au$$
CREATE TRIGGER trg_empleado_au AFTER UPDATE ON empleado
FOR EACH ROW
BEGIN
    IF NEW.cargo_id <> OLD.cargo_id THEN
        UPDATE empleado_cargo_historial
           SET vigente_hasta = CURRENT_TIMESTAMP
         WHERE empleado_id = NEW.id_persona AND vigente_hasta IS NULL;
        INSERT INTO empleado_cargo_historial (empleado_id, cargo_id) VALUES (NEW.id_persona, NEW.cargo_id);
    END IF;
END$$

-- 7.5 La asistencia debe corresponder a una matrícula de la misma sección.
DROP TRIGGER IF EXISTS trg_asistencia_bi$$
CREATE TRIGGER trg_asistencia_bi BEFORE INSERT ON asistencia
FOR EACH ROW
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM sesion_clase s JOIN matricula m ON m.seccion_id = s.seccion_id
        WHERE s.id_sesion = NEW.sesion_id AND m.id_matricula = NEW.matricula_id
    ) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'La matrícula no pertenece a la sección de la sesión.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_asistencia_bu$$
CREATE TRIGGER trg_asistencia_bu BEFORE UPDATE ON asistencia
FOR EACH ROW
BEGIN
    IF NEW.sesion_id <> OLD.sesion_id OR NEW.matricula_id <> OLD.matricula_id THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'No se puede reasignar una asistencia; registre una nueva.';
    END IF;
END$$

-- 7.6 Pagos: un pago validado o anulado es definitivo.
DROP TRIGGER IF EXISTS trg_pago_bi$$
CREATE TRIGGER trg_pago_bi BEFORE INSERT ON pago
FOR EACH ROW
BEGIN
    DECLARE v_prefijo CHAR(9);
    IF NEW.referencia_pago IS NULL THEN
        SET v_prefijo = CONCAT('PAY-', YEAR(COALESCE(NEW.creado_en, CURRENT_TIMESTAMP)), '-');
        SET NEW.referencia_pago = CONCAT(v_prefijo, LPAD(1 + COALESCE((
            SELECT MAX(CAST(SUBSTRING(referencia_pago, 10) AS UNSIGNED)) FROM pago
            WHERE referencia_pago LIKE CONCAT(v_prefijo, '%')), 0), 6, '0'));
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_pago_bu$$
CREATE TRIGGER trg_pago_bu BEFORE UPDATE ON pago
FOR EACH ROW
BEGIN
    -- Datos que identifican la operación y nunca cambian después del registro.
    DECLARE v_origen_intacto BOOLEAN DEFAULT (
        NEW.referencia_pago <=> OLD.referencia_pago AND NEW.matricula_id <=> OLD.matricula_id
        AND NEW.cargo_id <=> OLD.cargo_id AND NEW.monto <=> OLD.monto AND NEW.moneda <=> OLD.moneda
        AND NEW.pasarela <=> OLD.pasarela AND NEW.evidencia_ref <=> OLD.evidencia_ref
        AND NEW.registrado_por <=> OLD.registrado_por AND NEW.creado_en <=> OLD.creado_en);
    DECLARE v_cierre_intacto BOOLEAN DEFAULT (
        NEW.serie_comprobante <=> OLD.serie_comprobante AND NEW.numero_comprobante <=> OLD.numero_comprobante
        AND NEW.fecha_pago <=> OLD.fecha_pago AND NEW.metodo_pago <=> OLD.metodo_pago
        AND NEW.transaccion_externa_id <=> OLD.transaccion_externa_id
        AND NEW.respuesta_pasarela <=> OLD.respuesta_pasarela
        AND NEW.validado_por <=> OLD.validado_por AND NEW.validado_en <=> OLD.validado_en);

    IF OLD.estado IN ('anulado', 'rechazado') THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un pago anulado o rechazado no puede modificarse.';
    END IF;

    IF OLD.estado = 'validado' THEN
        IF NOT (v_origen_intacto AND v_cierre_intacto)
           OR NEW.estado NOT IN ('validado', 'anulado')
           OR (NEW.estado = 'validado' AND NOT NEW.motivo_anulacion <=> OLD.motivo_anulacion)
           OR (NEW.estado = 'anulado' AND CHAR_LENGTH(TRIM(COALESCE(NEW.motivo_anulacion, ''))) < 10) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Un pago validado sólo admite el envío de su boleta o la anulación con motivo.';
        END IF;
    ELSEIF NEW.estado = 'pendiente' THEN
        IF NOT (NEW.referencia_pago <=> OLD.referencia_pago AND NEW.registrado_por <=> OLD.registrado_por
                AND NEW.creado_en <=> OLD.creado_en AND NEW.pasarela <=> OLD.pasarela)
           OR NEW.validado_por IS NOT NULL OR NEW.validado_en IS NOT NULL
           OR NEW.motivo_anulacion IS NOT NULL OR NEW.boleta_envio_estado IS NOT NULL THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'No se permite alterar la referencia, el registrador ni los metadatos de un pago pendiente.';
        END IF;
    ELSEIF NOT v_origen_intacto THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No se pueden alterar los datos del pago al cambiar de estado.';
    ELSEIF NEW.estado = 'anulado' AND (NOT v_cierre_intacto
           OR CHAR_LENGTH(TRIM(COALESCE(NEW.motivo_anulacion, ''))) < 10) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'La anulación exige un motivo y conserva los datos del pago.';
    ELSEIF NEW.estado <> 'anulado' AND NEW.motivo_anulacion IS NOT NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El motivo de anulación sólo se registra al anular.';
    ELSEIF NEW.estado = 'validado' AND OLD.pasarela IS NULL
           AND NOT (NEW.serie_comprobante <=> OLD.serie_comprobante AND NEW.numero_comprobante <=> OLD.numero_comprobante
                    AND NEW.fecha_pago <=> OLD.fecha_pago) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Validar un pago manual no altera su comprobante.';
    END IF;
END$$

DROP TRIGGER IF EXISTS trg_pago_ai$$
CREATE TRIGGER trg_pago_ai AFTER INSERT ON pago
FOR EACH ROW
BEGIN
    INSERT INTO pago_detalle (pago_id, evento, estado_anterior, estado_nuevo, monto, moneda, pasarela,
                              transaccion_externa_id, respuesta_pasarela, boleta_envio_estado, actor_usuario_id)
    VALUES (NEW.id_pago, 'registro', NULL, NEW.estado, NEW.monto, NEW.moneda, NEW.pasarela,
            NEW.transaccion_externa_id, NEW.respuesta_pasarela, NEW.boleta_envio_estado, NEW.registrado_por);
END$$

DROP TRIGGER IF EXISTS trg_pago_au$$
CREATE TRIGGER trg_pago_au AFTER UPDATE ON pago
FOR EACH ROW
BEGIN
    INSERT INTO pago_detalle (pago_id, evento, estado_anterior, estado_nuevo, monto, moneda, pasarela,
                              transaccion_externa_id, respuesta_pasarela, boleta_envio_estado, actor_usuario_id)
    VALUES (NEW.id_pago,
            CASE
                WHEN NEW.estado <> OLD.estado THEN ELT(FIELD(NEW.estado, 'validado', 'rechazado', 'anulado'),
                                                       'validacion', 'rechazo', 'anulacion')
                WHEN NOT (NEW.boleta_envio_estado <=> OLD.boleta_envio_estado
                          AND NEW.boleta_envio_intentos <=> OLD.boleta_envio_intentos) THEN 'boleta'
                WHEN NOT (NEW.transaccion_externa_id <=> OLD.transaccion_externa_id
                          AND NEW.respuesta_pasarela <=> OLD.respuesta_pasarela) THEN 'pasarela'
                ELSE 'modificacion'
            END,
            OLD.estado, NEW.estado, NEW.monto, NEW.moneda, NEW.pasarela,
            NEW.transaccion_externa_id, NEW.respuesta_pasarela, NEW.boleta_envio_estado,
            IF(NEW.estado = 'validado' AND OLD.estado <> 'validado', NEW.validado_por, NULL));
END$$

DROP TRIGGER IF EXISTS trg_pago_detalle_bu$$
CREATE TRIGGER trg_pago_detalle_bu BEFORE UPDATE ON pago_detalle
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El detalle de pagos es inmutable.'; END$$

DROP TRIGGER IF EXISTS trg_pago_detalle_bd$$
CREATE TRIGGER trg_pago_detalle_bd BEFORE DELETE ON pago_detalle
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El detalle de pagos es inmutable.'; END$$

-- 7.7 Bitácora inmutable.
DROP TRIGGER IF EXISTS trg_audit_logs_bu$$
CREATE TRIGGER trg_audit_logs_bu BEFORE UPDATE ON audit_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs es de sólo inserción.';
END$$

DROP TRIGGER IF EXISTS trg_audit_logs_bd$$
CREATE TRIGGER trg_audit_logs_bd BEFORE DELETE ON audit_logs
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_logs es de sólo inserción.';
END$$

-- 7.8 Cambio de contraseña: conserva la anterior e invalida código y enlace pendientes.
DROP TRIGGER IF EXISTS trg_usuario_bu$$
CREATE TRIGGER trg_usuario_bu BEFORE UPDATE ON usuario
FOR EACH ROW
BEGIN
    IF NEW.password <> OLD.password THEN
        SET NEW.password_anterior = OLD.password,
            NEW.password_actualizado_en = CURRENT_TIMESTAMP,
            NEW.login_codigo_hash = NULL,
            NEW.login_codigo_expira_en = NULL,
            NEW.login_codigo_intentos = 0,
            NEW.recuperacion_token_hash = NULL,
            NEW.recuperacion_expira_en = NULL;
    END IF;
END$$

-- 7.9 Baja lógica obligatoria: se prohíbe el DELETE físico.
DROP TRIGGER IF EXISTS trg_persona_bd$$
CREATE TRIGGER trg_persona_bd BEFORE DELETE ON persona
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use baja lógica (estado = inactivo) en persona.'; END$$

DROP TRIGGER IF EXISTS trg_empleado_bd$$
CREATE TRIGGER trg_empleado_bd BEFORE DELETE ON empleado
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use baja lógica (estado = inactivo) en empleado.'; END$$

DROP TRIGGER IF EXISTS trg_docente_bd$$
CREATE TRIGGER trg_docente_bd BEFORE DELETE ON docente
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use baja lógica (estado = inactivo) en docente.'; END$$

DROP TRIGGER IF EXISTS trg_estudiante_bd$$
CREATE TRIGGER trg_estudiante_bd BEFORE DELETE ON estudiante
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use baja lógica (estado = inactivo) en estudiante.'; END$$

DROP TRIGGER IF EXISTS trg_usuario_bd$$
CREATE TRIGGER trg_usuario_bd BEFORE DELETE ON usuario
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use baja lógica (estado = inactivo) en usuario.'; END$$

DROP TRIGGER IF EXISTS trg_historial_bd$$
CREATE TRIGGER trg_historial_bd BEFORE DELETE ON empleado_cargo_historial
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'El historial de cargos no puede eliminarse.'; END$$

DROP TRIGGER IF EXISTS trg_matricula_bd$$
CREATE TRIGGER trg_matricula_bd BEFORE DELETE ON matricula
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use estado = anulada o retirada en matricula.'; END$$

DROP TRIGGER IF EXISTS trg_nota_bd$$
CREATE TRIGGER trg_nota_bd BEFORE DELETE ON nota
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las notas no se eliminan; anule la evaluación.'; END$$

DROP TRIGGER IF EXISTS trg_asistencia_bd$$
CREATE TRIGGER trg_asistencia_bd BEFORE DELETE ON asistencia
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las asistencias no se eliminan; corrija su estado.'; END$$

DROP TRIGGER IF EXISTS trg_cargo_adicional_bd$$
CREATE TRIGGER trg_cargo_adicional_bd BEFORE DELETE ON cargo_adicional
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use estado = anulado en cargo_adicional.'; END$$

DROP TRIGGER IF EXISTS trg_pago_bd$$
CREATE TRIGGER trg_pago_bd BEFORE DELETE ON pago
FOR EACH ROW BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Use estado = anulado en pago.'; END$$

DELIMITER ;

-- =====================================================================
-- 8. VISTAS DE CONSULTA (aplanan la herencia)
-- =====================================================================

-- Usuario con sus datos personales: mismas columnas que la antigua tabla usuario.
CREATE OR REPLACE VIEW v_usuario_persona AS
SELECT u.id_usuario, u.nombre_usuario, u.estado AS estado_usuario, u.ultimo_acceso_en,
       p.id_persona, p.tipo_persona, p.tipo_documento, p.dni_cifrado, p.dni_hash,
       p.correo_cifrado, p.correo_hash, p.nombres_cifrados, p.apellidos_cifrados,
       p.telefono_cifrado, p.estado AS estado_persona
  FROM usuario u
  JOIN persona p ON p.id_persona = u.persona_id;

CREATE OR REPLACE VIEW v_empleado AS
SELECT e.id_persona, e.codigo_empleado, e.fecha_ingreso, e.fecha_cese, e.estado,
       c.id_cargo, c.codigo AS cargo_codigo, c.nombre AS cargo_nombre, c.es_docente,
       (d.id_persona IS NOT NULL) AS es_docente_registrado, d.especialidad,
       u.id_usuario, u.nombre_usuario,
       p.nombres_cifrados, p.apellidos_cifrados, p.correo_cifrado
  FROM empleado e
  JOIN persona p ON p.id_persona = e.id_persona
  JOIN cargo   c ON c.id_cargo   = e.cargo_id
  LEFT JOIN docente d ON d.id_persona = e.id_persona
  LEFT JOIN usuario u ON u.persona_id = e.id_persona;

CREATE OR REPLACE VIEW v_estudiante AS
SELECT s.id_persona, s.codigo_estudiante, s.fecha_ingreso, s.estado,
       u.id_usuario, u.nombre_usuario,
       p.nombres_cifrados, p.apellidos_cifrados, p.correo_cifrado
  FROM estudiante s
  JOIN persona p ON p.id_persona = s.id_persona
  LEFT JOIN usuario u ON u.persona_id = s.id_persona;

-- =====================================================================
-- 9. DATOS BASE DE CATÁLOGO (idempotentes, sin datos personales)
-- =====================================================================

INSERT INTO cargo (codigo, nombre, descripcion, es_docente) VALUES
    ('DIRECTOR',     'Director(a)',             'Dirección general de la institución', FALSE),
    ('COORDINADOR',  'Coordinador(a) académico', 'Coordinación de programas y secciones', FALSE),
    ('DOCENTE',      'Docente',                 'Dictado de cursos', TRUE),
    ('SECRETARIA',   'Secretaría académica',    'Trámites y matrícula', FALSE),
    ('TESORERIA',    'Tesorería',               'Registro y validación de pagos', FALSE),
    ('SOPORTE_TI',   'Soporte TI',              'Administración de sistemas', FALSE)
AS nuevo
ON DUPLICATE KEY UPDATE codigo = nuevo.codigo;

-- =====================================================================
-- Ejemplo de alta completa en UNA transacción (persona + subtipo + usuario):
--
--   START TRANSACTION;
--     INSERT INTO persona (tipo_persona, nombres_cifrados, apellidos_cifrados,
--                          correo_cifrado, correo_hash) VALUES ('EMPLEADO', ...);
--     SET @id = LAST_INSERT_ID();
--     INSERT INTO empleado (id_persona, cargo_id, codigo_empleado, fecha_ingreso)
--          VALUES (@id, (SELECT id_cargo FROM cargo WHERE codigo = 'DOCENTE'), 'EMP-001', CURDATE());
--     INSERT INTO docente (id_persona, especialidad) VALUES (@id, 'Redes');
--     INSERT INTO usuario (persona_id, nombre_usuario, password) VALUES (@id, 'jperez', '<hash>');
--   COMMIT;
-- =====================================================================
