# Modelo de datos: Rol, Cargo, Persona y Usuario

Documento verificado contra `information_schema` de una instalación limpia de
`database/sql/001_instalacion_nueva.sql` y de una base v1 migrada con `003` + `004`
(ambos esquemas son idénticos, salvo las tablas `respaldo_*_v1` que deja 003).

## 1. Diagrama de clases (PlantUML)

```plantuml
@startuml modelo_identidad
hide circle
skinparam classAttributeIconSize 0
skinparam linetype ortho

class rol {
  <<PK>> id_rol : BIGINT UNSIGNED
  <<UK>> codigo : VARCHAR(30)
  descripcion : VARCHAR(160)
  estado : ENUM(activo, inactivo)
}

class cargo {
  <<PK>> id_cargo : BIGINT UNSIGNED
  <<UK>> codigo : VARCHAR(30)
  <<UK>> nombre : VARCHAR(120)
  descripcion : VARCHAR(255) [0..1]
  es_docente : BOOLEAN
  estado : ENUM(activo, inactivo)
}

class persona <<supertipo>> {
  <<PK>> id_persona : BIGINT UNSIGNED
  tipo_persona : ENUM(EMPLEADO, ESTUDIANTE)
  tipo_documento : ENUM(DNI, CE, PASAPORTE)
  dni_cifrado : TEXT [0..1]
  dni_hash : CHAR(64) [0..1]
  nombres_cifrados : TEXT
  apellidos_cifrados : TEXT
  correo_cifrado : TEXT
  correo_hash : CHAR(64) <<IX>>
  telefono_cifrado : TEXT [0..1]
  fecha_nacimiento : DATE [0..1]
  estado : ENUM(activo, inactivo)
}

class empleado <<subtipo>> {
  <<PK,FK>> id_persona : BIGINT UNSIGNED
  <<FK>> tipo_persona = 'EMPLEADO'
  <<FK>> cargo_id : BIGINT UNSIGNED
  <<UK>> codigo_empleado : VARCHAR(40)
  fecha_ingreso : DATE
  fecha_cese : DATE [0..1]
  estado : ENUM(activo, inactivo)
}

class docente <<subtipo>> {
  <<PK,FK>> id_persona : BIGINT UNSIGNED
  especialidad : VARCHAR(160)
  estado : ENUM(activo, inactivo)
}

class estudiante <<subtipo>> {
  <<PK,FK>> id_persona : BIGINT UNSIGNED
  <<FK>> tipo_persona = 'ESTUDIANTE'
  <<UK>> codigo_estudiante : VARCHAR(40)
  fecha_ingreso : DATE [0..1]
  estado : ENUM(activo, inactivo)
}

class empleado_cargo_historial {
  <<PK>> id_historial : BIGINT UNSIGNED
  <<FK>> empleado_id : BIGINT UNSIGNED
  <<FK>> cargo_id : BIGINT UNSIGNED
  vigente_desde : DATETIME
  vigente_hasta : DATETIME [0..1]
}

class usuario {
  <<PK>> id_usuario : BIGINT UNSIGNED
  <<FK,UK>> persona_id : BIGINT UNSIGNED
  <<UK>> nombre_usuario : VARCHAR(80)
  password : VARCHAR(255)
  password_anterior : VARCHAR(255) [0..1]
  password_actualizado_en : DATETIME [0..1]
  login_codigo_hash : CHAR(64) [0..1]
  login_codigo_expira_en : DATETIME [0..1]
  login_codigo_intentos : TINYINT UNSIGNED
  <<UK>> recuperacion_token_hash : CHAR(64) [0..1]
  recuperacion_expira_en : DATETIME [0..1]
  remember_token : VARCHAR(100) [0..1]
  ultimo_acceso_en : DATETIME [0..1]
  estado : ENUM(activo, inactivo, bloqueado)
}

class usuario_rol {
  <<PK>> id_usuario_rol : BIGINT UNSIGNED
  <<FK>> usuario_id : BIGINT UNSIGNED
  <<FK>> rol_id : BIGINT UNSIGNED
  asignado_en : DATETIME
  estado : ENUM(activo, inactivo)
}

persona <|-- empleado : "1 — 0..1\n(id_persona, tipo_persona)"
persona <|-- estudiante : "1 — 0..1\n(id_persona, tipo_persona)"
empleado <|-- docente : "1 — 0..1\nid_persona"

cargo "1" -- "0..*" empleado : ocupa >
empleado "1" -- "1..*" empleado_cargo_historial : registra >
cargo "1" -- "0..*" empleado_cargo_historial

persona "1" -- "0..1" usuario : tiene >
usuario "1" -- "0..*" usuario_rol
rol "1" -- "0..*" usuario_rol
@enduml
```

Lectura de las relaciones:

| Relación | Cardinalidad | Implementación |
|---|---|---|
| Persona → Empleado / Estudiante | 1 : 0..1, disjunta por `tipo_persona` | PK compartida + FK compuesta `(id_persona, tipo_persona)` y `CHECK` del subtipo |
| Empleado → Docente | 1 : 0..1 | PK compartida; `trg_docente_bi` exige un cargo con `es_docente = TRUE` |
| Cargo → Empleado | 1 : 0..* (cada empleado tiene exactamente un cargo vigente) | `empleado.cargo_id NOT NULL` |
| Empleado → Historial de cargo | 1 : 1..* | Filas generadas por `trg_empleado_ai` / `trg_empleado_au` |
| Persona → Usuario | 1 : 0..1 | `usuario.persona_id NOT NULL UNIQUE` |
| Usuario ↔ Rol | N : M | Tabla puente `usuario_rol` con `UNIQUE (usuario_id, rol_id)` |

## 2. Claves primarias y foráneas

| Tabla | PK | FK | Referencia | ON DELETE / UPDATE |
|---|---|---|---|---|
| `rol` | `id_rol` | — | — | — |
| `cargo` | `id_cargo` | — | — | — |
| `persona` | `id_persona` | — | — | — |
| `empleado` | `id_persona` | `fk_empleado_persona (id_persona, tipo_persona)` | `persona (id_persona, tipo_persona)` | RESTRICT |
| | | `fk_empleado_cargo (cargo_id)` | `cargo (id_cargo)` | RESTRICT |
| `docente` | `id_persona` | `fk_docente_empleado (id_persona)` | `empleado (id_persona)` | RESTRICT |
| `estudiante` | `id_persona` | `fk_estudiante_persona (id_persona, tipo_persona)` | `persona (id_persona, tipo_persona)` | RESTRICT |
| `empleado_cargo_historial` | `id_historial` | `fk_historial_empleado (empleado_id)` | `empleado (id_persona)` | RESTRICT |
| | | `fk_historial_cargo (cargo_id)` | `cargo (id_cargo)` | RESTRICT |
| `usuario` | `id_usuario` | `fk_usuario_persona (persona_id)` | `persona (id_persona)` | RESTRICT |
| `usuario_rol` | `id_usuario_rol` | `fk_usuario_rol_usuario (usuario_id)` | `usuario (id_usuario)` | RESTRICT |
| | | `fk_usuario_rol_rol (rol_id)` | `rol (id_rol)` | RESTRICT |

## 3. Restricciones de integridad

### Unicidad

| Tabla | Restricción | Columnas |
|---|---|---|
| `rol` | `uq_rol_codigo` | `codigo` |
| `cargo` | `uq_cargo_codigo`, `uq_cargo_nombre` | `codigo`; `nombre` |
| `persona` | `uq_persona_documento` | `tipo_documento, dni_hash` |
| `persona` | `uq_persona_tipo` | `id_persona, tipo_persona` (destino de las FK compuestas) |
| `empleado` | `uq_empleado_codigo` | `codigo_empleado` |
| `estudiante` | `uq_estudiante_codigo` | `codigo_estudiante` |
| `usuario` | `uq_usuario_nombre` | `nombre_usuario` |
| `usuario` | `uq_usuario_persona` | `persona_id` (una persona, un usuario como máximo) |
| `usuario` | `uq_usuario_recuperacion` | `recuperacion_token_hash` |
| `usuario_rol` | `uq_usuario_rol` | `usuario_id, rol_id` |

`persona.correo_hash` tiene un índice **no único** (`ix_persona_correo_hash`): los cuatro
correos autorizados se comparten entre los usuarios registrados.

### CHECK

| Restricción | Regla |
|---|---|
| `ck_persona_hash_dni` | `dni_hash` nulo o de 64 caracteres |
| `ck_persona_hash_correo` | `correo_hash` de 64 caracteres |
| `ck_persona_documento_par` | `dni_cifrado` y `dni_hash` ambos nulos o ambos presentes |
| `ck_empleado_tipo` | `tipo_persona = 'EMPLEADO'` |
| `ck_estudiante_tipo` | `tipo_persona = 'ESTUDIANTE'` |
| `ck_empleado_fechas` | `fecha_cese` nula o `>= fecha_ingreso` |
| `ck_historial_fechas` | `vigente_hasta` nula o `>= vigente_desde` |
| `ck_usuario_password` | hash de contraseña de al menos 60 caracteres (nunca texto plano) |
| `ck_usuario_login_codigo` | `login_codigo_hash` y `login_codigo_expira_en` ambos nulos o ambos presentes |
| `ck_usuario_login_intentos` | `login_codigo_intentos <= 5` |
| `ck_usuario_recuperacion` | `recuperacion_token_hash` y `recuperacion_expira_en` ambos nulos o ambos presentes |

### Triggers

| Trigger | Regla |
|---|---|
| `trg_persona_bu` | `tipo_persona` es inmutable |
| `trg_persona_bd`, `trg_empleado_bd`, `trg_docente_bd`, `trg_estudiante_bd`, `trg_usuario_bd` | Prohíben el DELETE físico; se usa `estado = 'inactivo'` |
| `trg_docente_bi` | Solo un empleado con cargo `es_docente` puede ser docente |
| `trg_empleado_bu` | No se asigna un cargo no docente a un docente activo |
| `trg_empleado_ai`, `trg_empleado_au` | Mantienen `empleado_cargo_historial` |
| `trg_usuario_bu` | Al cambiar `password`: guarda el hash previo en `password_anterior`, sella `password_actualizado_en` e invalida código de acceso y token de recuperación |

## 4. Soporte de autenticación en `usuario`

| Flujo | Columnas | Regla |
|---|---|---|
| 2FA por correo | `login_codigo_hash`, `login_codigo_expira_en`, `login_codigo_intentos` | Código de 6 dígitos guardado como HMAC-SHA256, vigencia `CODIGO_ACCESO_MINUTOS` (10), máximo 5 intentos |
| Recuperación de cuenta | `recuperacion_token_hash`, `recuperacion_expira_en` | Token de 64 caracteres guardado como HMAC-SHA256, de un solo uso, vigencia `RECUPERACION_MINUTOS` (60) |
| Cambio de contraseña | `password`, `password_anterior`, `password_actualizado_en` | La nueva contraseña no puede coincidir con la actual ni con `password_anterior` |

Política de contraseña (`App\Support\PoliticaContrasena`): mínimo 12 caracteres, mayúscula,
minúscula, número y carácter especial.
