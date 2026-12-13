# Cambios realizados

Esta copia del sistema fue corregida de forma no destructiva para cubrir los requisitos RN-01 a RN-09, reforzar la seguridad y mejorar la experiencia de uso. El archivo RAR original no fue modificado.

## Cobertura funcional

| Requisito | Implementación principal |
| --- | --- |
| RN-01 | Roles, usuarios y permisos centralizados por módulo y acción. |
| RN-02 | Programas, períodos, cursos, secciones, aulas y horarios con validación del servidor. |
| RN-03 | Matrículas con comprobación de relaciones, duplicados y estados válidos. |
| RN-04 | Evaluaciones y notas restringidas al docente asignado; el alumno solo consulta sus datos. |
| RN-05 | Sesiones de clase y asistencia con validaciones académicas y alcance por usuario. |
| RN-06 | Costos, cargos y pagos con importes, fechas y estados validados. |
| RN-07 | Habilitaciones y asignaciones de rol administradas mediante permisos explícitos. |
| RN-08 | Auditoría de altas, cambios, bajas lógicas e inicios de sesión, sin almacenar secretos. |
| RN-09 | Protección de datos personales, búsquedas por HMAC y enmascarado en listados. |

## Seguridad aplicada

- Autorización separada para ver, crear, editar y anular cada módulo.
- Alcance de datos por identidad: un alumno no puede consultar registros de otro alumno.
- Restricción del docente a sus secciones, evaluaciones, notas, sesiones y asistencias.
- Validación del lado del servidor y asignación explícita de campos permitidos.
- Baja lógica o anulación en lugar de eliminación física de registros de negocio.
- Límite de intentos de inicio de sesión y mensajes que no revelan si una cuenta existe.
- Renovación e invalidación segura de la sesión.
- Encabezados de seguridad HTTP y protección frente a contenido incrustado no autorizado.
- Salida HTML escapada y confirmaciones seguras en la interfaz.
- Normalización de correo y DNI antes de cifrar o generar su índice HMAC.
- Archivos de configuración de producción separados de los secretos reales.

## Interfaz renovada

- Navegación generada desde los permisos reales del usuario.
- Diseño adaptable para computadora, tableta y móvil.
- Inicio de sesión más claro, accesible y con control para mostrar la contraseña.
- Búsqueda, paginación, formularios y edición uniformes para todos los módulos.
- Datos sensibles enmascarados en los listados.
- Mensajes de validación visibles y enfoque automático del primer campo con error.

## Base de datos

- `database/sql/001_instalacion_nueva.sql`: instalación completa para una base nueva.
- `database/sql/002_actualizacion_segura.sql`: actualización incremental sin borrar tablas ni datos.
- `database/sql/README.md`: orden de ejecución, respaldo y comprobaciones recomendadas.

Antes de aplicar SQL en un entorno real, crear un respaldo y probar primero en una copia de la base de datos.

## Verificación realizada

- Sintaxis PHP revisada en aplicación, configuración, rutas, migraciones y pruebas.
- 11 pruebas automatizadas aprobadas, con 43 aserciones.
- Rutas, configuración y vistas de Laravel compiladas correctamente.
- Frontend compilado correctamente con Vite; los archivos resultantes están en `public/build`.
- JavaScript validado sin errores de sintaxis.

## Puesta en marcha

Consultar `README.md` para la instalación general y `database/sql/README.md` para la base de datos. Los usuarios de demostración solo se crean en entornos `local` o `testing` y usan direcciones reservadas bajo `example.test`.
