# Revisión independiente — ScheduledSend 0.9.0 RC (ASOTECH)

**Base de contraste:** GLPI 12.0.3, PHP 8.3/MariaDB 10.11, baseline 0.1.1-dev validado por el usuario en su VM. Revisión del candidato ampliado: análisis estático de integración, código nativo GLPI 12.0.3 y plan de pruebas. Este documento conserva la revisión de diseño previa a ejecución; para evidencia posterior ver QA-SUMMARY.md.

## Matriz de aceptación de la RC

| ID | Escenario / riesgo | Criterio de aceptación | Evidencia requerida |
|---|---|---|---|
| RC-01 | Instalación limpia y actualización desde 0.1.1 | Migración idempotente; hashes de campos históricos, información, ACL y eventos sin pérdida; configuración conservadora; cron nativo no duplicado | CLI + SQL en clon y prueba de reinstalación |
| RC-02 | Programación pública/privada, edición/reprogramación | Validar cuerpo, fecha, zona y autor; conservar borrador ante error; no publicar/alertar antes de vencimiento | UI, auditoría, GLPI y Mailpit |
| RC-03 | Protección simultánea y CAS | 5+ procesos; lock por ID y revisión, como máximo un add nativo; otro autor no modifica ni inicia un envío procesando | Concurrencia real, locks, eventos |
| RC-04 | Interrupción en claim, antes/después de add y antes/después de commit | Claim durable; rollback comprobado de cada efecto recuperable, no reintento después de incertidumbre; verificar correo y archivos aparte de tablas | Fallos instrumentados en VM aislada con Mailpit; no en PRO |
| RC-05 | Reintento y límites | Solo causas demostrablemente previas a entrada en publicación, backoff, máximo configurable; revalidación autor y condiciones en cada intento; tras límite estado terminal; nunca requeue si uncertain | Pruebas de lógica y fallo real transitorio |
| RC-06 | Condiciones de bloqueo | Publicar/cancelar/suspender según política permitida; no overrides tras entidad cambiada, ticket eliminado/cerrado/solucionado, autor desactivado o permiso revocado; sin cambios directos en núcleo | UI + SQL + cron + ACL |
| RC-07 | Tareas | Usar clase TicketTask y derechos task propios (no rights followup); fecha real, duración/visibilidad autorizadas, publicación una sola vez; métricas, notificaciones nativas, tareas enlazadas | Ticket público/privado, técnico y solicitante, notificaciones y acciones nativas |
| RC-08 | Soluciones | Usar ITILSolution, comprobar canSolve(), rechazo si solución previa, no privado; estado SOLVED/CLOSED nativo, autorización y evaluación de efectos en tickets duplicados | Ticket simple y duplicados, SLA/notificaciones, autor original |
| RC-09 | Calendario | API nativa, día/horario laborable y feriados; timezone, DST gap/fold, sin sesiones inseguras ni zona global alterada al terminar | Comparar fechas en configuración nativa real, pruebas en regiones DST |
| RC-10 | Adjuntos | Aislamiento estricto antes de fecha, límites MIME/tamaño/cantidad, nombres seguros, evitar path traversal y referencias cruzadas, autorización revalidada, integración con escaneo; documentos/relaciones nativos solo durante publicación; limpieza de estado pendiente | Pruebas de adjuntos autorizados/no autorizados, archivos rechazados, fallos de IO, XSS, detección de huérfanos y notificaciones |
| RC-11 | Bandeja/dashboard/auditoría | Entidad y ticket READ por fila, privacidad específica de tipo, autor/permiso de otros; no inferir métricas de filas inaccesibles; paginación y CSV sin fórmulas ni contenido sensible | Perfiles solicitante/técnico/admin, entidad cruzada, exportación, límites |
| RC-12 | Configuración | Permisos admin y configuración por entidad efectiva; fallar cerrado si deshabilitada; cambios concurrentes revalidados, retención explícita no destructiva por defecto | Sesiones no admin, configuración nueva, entidad hija |
| RC-13 | Privacidad y XSS | Sin HTML no sanitizado, IDOR, CSRF, payload de mensajes en logs, adjuntos ni auditoría accesibles fuera de perfil/entidad; validación server-side | Pruebas negativas por ruta y datos malformados |
| RC-14 | Resiliencia / administración | Diagnóstico cron (activo/antiguo/recuperado), lock libre, reconciliación explícita sin retry, migración backup/restore restaurado en clon | CLI, SQL, SHA y capturas |
| RC-15 | Distribución | Paquete reproducible correcto, licencia y recursos revisados, código público sin secretos, metadata catálogo; PHPCS/PHPStan/CI con versión objetivo | Workflow CI aprobado; archivo raíz scheduledsend/ y checksum |
| RC-16 | Validación final y PRO | 0 críticos/altos abiertos, QA completa firmada; SOP migración/rollback, mantenimiento y monitoreo. Sin instalación PRO automática | Aprobación ASOTECH y cambio controlado |

## Fuente nativa y hallazgos de diseño

- GLPI `src/DBmysql.php` de tag 12.0.3, líneas 1103–1132: existen `getLock($name)` y `releaseLock($name)` (lock global por nombre con prefijo de base). Usar API nativa; un cambio de nombre no debe dejar coexistir workers de versiones distintas durante despliegue. El query builder no demuestra soporte de FOR UPDATE; preservar exclusión de ticket con mecanismo equivalente o documentar necesidad técnica para Marketplace.
- `src/ITILSolution.php`, líneas 110–124 y 208–377: creación consulta `canSolve`, valida campos y estado; efectúa post_addItem, adjuntos, réplica a tickets duplicados, transición estado SOLVED/CLOSED y posible autoasignación del autor según configuración. No tratar una solución como seguimiento privado. Las notificaciones y otras mutaciones no quedan garantizadas por rollback de una fila del plugin.
- `src/CommonITILObject_CommonITILObject.php`, líneas 659–696: replica solución en tickets duplicados editables aún abiertos. Validar alcance, autorización y coherencia con contrato de un envío.
- `src/CommonITILTask.php`, líneas 140–248 y 767–965: tarea requiere permiso de tarea y acceso al padre; usa datos de plan/duración, actualiza ticket, notifica add_task según reglas y replica tareas relacionadas según lógica nativa.
- `src/Calendar.php`, líneas 374–438: APIs `isAWorkingDay`, `hasAWorkingDay`, `isAWorkingHour`, `computeEndDate`. Interpretan fecha en timezone del proceso; no asumir que es la zona seleccionada por cada autor.
- `src/Migration.php`, líneas 376–420: API `addField` evita agregar columna existente; `addKey` soporta migraciones. Verificar versiones e índices sobre datos reales.
- Compatibilidad Marketplace: documentación oficial GLPI (https://glpi-developer-documentation.readthedocs.io/en/master/plugins/tutorial.html#marketplace), recomienda Twig, estándares GLPI y uso de métodos de framework para datos. Aprobación de catálogo y Marketplace es externa; RC interna no implica aceptación.

## Restricciones del entorno de revisión

PHP CLI 8.3 y un servidor GLPI/MariaDB no están disponibles en el workspace de construcción; sin conexión a la VM VMware privada del usuario. Las verificaciones PHP efectivas quedan pendientes en laboratorio salvo evidencia específica posterior. No usar datos reales ni intentar restaurar o desplegar PRO desde este entorno.

## Hallazgos de la revisión de integración

El equipo corrigió durante la revisión los siguientes bloqueos detectados:

- Eliminó la llamada a `DBmysql::isInTransaction()` (método privado de GLPI) del lock del ticket.
- Abortó la ejecución del lote si el rollback no puede confirmarse; un claim durable queda disponible para conciliación, sin reenvío.
- Revalidó el límite actual de reintentos por entidad antes de publicar un intento diferido.
- Validó los derechos nativos específicos de tipo para visualizar filas públicas de otros autores, además de ticket y entidad.
- Restringió soluciones en tickets vinculados como duplicados y deshabilitó la autoasignación nativa en el contexto reconstruido del autor.
- Completó referencias de conciliación por tipo de objeto nativo y la importación de TemplateRenderer para el resumen.
- Separó datos pendientes de archivos nativos, con escaneo local obligatorio y límites estrictos; no prometió archivos en el correo inicial ni limpieza automática de archivos físicos huérfanos tras rollback.

La implementación conservadora conserva los registros y evita reenvíos inciertos; la confirmación real de estos mecanismos sigue siendo una actividad de la matriz de aceptación, sobre todo las pruebas de transacciones de GLPI, notificaciones, ACL, documentos y fallos de conexión.

**Verificación sintáctica disponible:** se utilizó el analizador de sintaxis PHP en JavaScript `glayzzle/php-parser` v3.2.5 en modo PHP 8.3, con controles positivo y negativo. El análisis de los PHP revisados no reportó errores; `git diff --check` no reportó espacios inválidos. No son ejecución de PHP, PHPUnit, PHPCS ni PHPStan; no constituyen aprobación de runtime.
