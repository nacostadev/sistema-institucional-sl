# Modelo de pagos: pasarela Izipay y boleta electrónica

Estructura verificada en MySQL 9.1 contra una instalación limpia de
`database/sql/001_instalacion_nueva.sql` y contra la base actual migrada con
`005_pagos_pasarela_boleta.sql` (las tablas `pago` y `pago_detalle` son idénticas).

## 1. Diagrama de clases (PlantUML)

```plantuml
@startuml modelo_pagos
hide circle
skinparam classAttributeIconSize 0
skinparam linetype ortho

class estudiante {
  <<PK,FK>> id_persona
}

class matricula {
  <<PK>> id_matricula
  <<FK>> estudiante_id
  precio_aplicado : DECIMAL(10,2)
}

class cargo_adicional {
  <<PK>> id_cargo
  <<FK>> estudiante_id
  <<FK>> costo_id
  monto_aplicado : DECIMAL(10,2)
}

class pago {
  <<PK>> id_pago : BIGINT UNSIGNED
  <<UK>> referencia_pago : VARCHAR(20)
  <<FK>> matricula_id : BIGINT UNSIGNED
  <<FK>> cargo_id : BIGINT UNSIGNED [0..1]
  monto : DECIMAL(10,2)
  moneda : CHAR(3)
  metodo_pago : VARCHAR(30) [0..1]
  pasarela : ENUM(izipay, mercado_pago) [0..1]
  transaccion_externa_id : VARCHAR(100) [0..1]
  respuesta_pasarela : JSON [0..1]
  serie_comprobante : VARCHAR(20) [0..1]
  numero_comprobante : VARCHAR(30) [0..1]
  evidencia_ref : VARCHAR(255) [0..1]
  fecha_pago : DATETIME [0..1]
  estado : ENUM(pendiente, validado, rechazado, anulado)
  <<FK>> registrado_por : BIGINT UNSIGNED [0..1]
  <<FK>> validado_por : BIGINT UNSIGNED [0..1]
  validado_en : DATETIME [0..1]
  motivo_anulacion : VARCHAR(500) [0..1]
  boleta_envio_estado : ENUM(pendiente, enviado, fallido) [0..1]
  boleta_enviada_en : DATETIME [0..1]
  boleta_envio_intentos : TINYINT UNSIGNED
  creado_en : DATETIME
  updated_at : TIMESTAMP
}

class pago_detalle <<inmutable>> {
  <<PK>> id_detalle : BIGINT UNSIGNED
  <<FK>> pago_id : BIGINT UNSIGNED
  evento : ENUM(registro, modificacion, pasarela, validacion, rechazo, anulacion, boleta)
  estado_anterior : ENUM [0..1]
  estado_nuevo : ENUM
  monto : DECIMAL(10,2)
  moneda : CHAR(3)
  pasarela : ENUM [0..1]
  transaccion_externa_id : VARCHAR(100) [0..1]
  respuesta_pasarela : JSON [0..1]
  boleta_envio_estado : ENUM [0..1]
  <<FK>> actor_usuario_id : BIGINT UNSIGNED [0..1]
  registrado_en : DATETIME(6)
}

class usuario {
  <<PK>> id_usuario
}

estudiante "1" -- "0..*" matricula
estudiante "1" -- "0..*" cargo_adicional
matricula "1" -- "0..*" pago : paga >
cargo_adicional "0..1" -- "0..*" pago : paga >
pago "1" *-- "1..*" pago_detalle : historial >
usuario "0..1" -- "0..*" pago : registra / valida
usuario "0..1" -- "0..*" pago_detalle : actor
@enduml
```

## 2. Campos del adjunto y su columna

| Campo del adjunto | Columna en `pago` | Decisión |
|---|---|---|
| `id` | `id_pago` | Se conserva el nombre vigente del proyecto. |
| `estudiante_id` | — (se obtiene de `matricula.estudiante_id`) | No se duplica: una copia podría contradecir a la matrícula. |
| `concepto_id` | `matricula_id` + `cargo_id` | El concepto es la matrícula o el cargo adicional (que referencia el catálogo `costo`). |
| `monto` | `monto` | Sin cambios; `CHECK (monto > 0)`. |
| `moneda` | `moneda` | Nuevo. `CHAR(3)` ISO 4217 en mayúsculas, por defecto `PEN`. |
| `estado` | `estado` | Se agrega `rechazado`. *Pagado* equivale al estado vigente `validado`. |
| `metodo_pago` | `metodo_pago` | Nuevo. Texto libre (tarjeta, billetera, etc.). |
| `pasarela` | `pasarela` | Nuevo. `izipay` o `mercado_pago`; `NULL` = pago manual. |
| `transaccion_externa_id` | `transaccion_externa_id` | Nuevo. Único por pasarela. |
| `referencia_pago` | `referencia_pago` | Nuevo. `PAY-AAAA-NNNNNN`, correlativo por año, generado por la base. |
| `respuesta_pasarela` | `respuesta_pasarela` | Nuevo. JSON sin datos de tarjeta. |
| `fecha_pago` | `fecha_pago` | Ahora admite `NULL` mientras el pago por pasarela no se confirma. |
| `created_at` / `updated_at` | `creado_en` / `updated_at` | Se conservan los nombres vigentes. |

## 3. Restricciones de integridad de `pago`

| Restricción | Regla |
|---|---|
| `uq_pago_referencia` | La referencia interna es única. |
| `uq_pago_transaccion` | Una transacción de la pasarela se registra una sola vez (evita duplicar notificaciones repetidas). |
| `uq_pago_comprobante` | La boleta (serie, número) es única. |
| `ck_pago_monto` | `monto > 0`. |
| `ck_pago_referencia` | Formato `PAY-AAAA-NNNNNN`. |
| `ck_pago_moneda` | Tres letras mayúsculas. |
| `ck_pago_manual` | Un pago manual tiene comprobante y fecha desde su registro y no tiene datos de pasarela. |
| `ck_pago_validacion` | Un pago validado tiene fecha, boleta y quien lo confirma: un usuario (manual) o la transacción de la pasarela. |
| `ck_pago_rechazo` | Sólo un pago por pasarela puede quedar `rechazado`. |
| `ck_pago_anulacion` | La anulación exige motivo. |
| `ck_pago_sin_tarjeta` | `respuesta_pasarela` no contiene claves `cvv`, `cvc`, `pan`, `cardNumber` ni `card_number` en ningún nivel. |
| `ck_pago_boleta` | La boleta sólo se envía de un pago que fue validado. |
| `ck_pago_boleta_enviada` | `boleta_enviada_en` existe si y sólo si el estado del envío es `enviado`. |

### Triggers

| Trigger | Regla |
|---|---|
| `trg_pago_bi` | Asigna `referencia_pago` correlativa por año. |
| `trg_pago_bu` | Transiciones permitidas: `pendiente → validado / rechazado / anulado` y `validado → anulado`. Un pago `rechazado` o `anulado` es inmutable. Un pago `validado` sólo admite actualizar el envío de su boleta o anularse con motivo (al menos 10 caracteres). Nunca cambian la referencia, el destino, el monto, la moneda, la pasarela ni el registrador. Validar un pago manual no altera su comprobante. |
| `trg_pago_ai`, `trg_pago_au` | Escriben una fila en `pago_detalle` por cada alta o cambio del pago. |
| `trg_pago_bd` | Prohíbe el DELETE físico. |
| `trg_pago_detalle_bu`, `trg_pago_detalle_bd` | El historial no se modifica ni se elimina. |

## 4. `pago_detalle`: persistencia de la operación

Cada pago mantiene un historial inmutable que la base escribe por sí misma, aunque el
cambio no venga de la aplicación. Cada fila conserva el estado, el monto, la moneda, la
transacción y la respuesta de la pasarela, y el estado de la boleta en ese momento. Así
queda la trazabilidad completa de la operación financiera para conciliación y auditoría:

```text
registro (pendiente) → pasarela → validacion (validado) → boleta
                                 ↘ rechazo (rechazado)
```

Al migrar con `005`, cada pago existente recibe un evento `registro` con su estado vigente.

## 5. Boleta electrónica

La boleta es el comprobante `serie_comprobante`-`numero_comprobante` del pago validado. En
un pago por pasarela se asigna al confirmarse el pago.

1. Al validarse un pago, `BoletaElectronicaService` envía `BoletaPagoMail` al correo de la
   persona del estudiante (matrícula → estudiante → persona).
2. El resultado queda en `boleta_envio_estado` (`enviado` o `fallido`), en
   `boleta_enviada_en` y en `boleta_envio_intentos`, y como evento `boleta` en `pago_detalle`.
3. Un fallo del correo no revierte la validación. El pago queda con la boleta en `fallido`
   para reintentar el envío.

## 6. Datos de tarjeta

- La base rechaza claves de tarjeta en `respuesta_pasarela` (`ck_pago_sin_tarjeta`).
- La aplicación limpia la respuesta antes de guardarla (`App\Support\RespuestaPasarela`):
  - elimina las claves de tarjeta, CVV y vencimiento;
  - enmascara a `****1234` cualquier número de tarjeta válido por Luhn que aparezca en un texto.
- `respuesta_pasarela` no se copia a `audit_logs`.
