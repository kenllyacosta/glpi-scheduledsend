# Plan de cierre QA — ScheduledSend 1.1.0-rc.2

Historical plan and initial results: see [final QA](QA-1.1.0-FINAL.md) for subsequent acceptance, without rewriting earlier failures.
**ASOTECH · GLPI 12.0.3 · 16-12-2026 · candidato, no aceptación PRO**

## Evidencias de RC1 aportadas por ASOTECH
Ruta privada `/root/scheduledsend-qa-11.Ny2YWC`: PASS en precheck, fixtures, HTTP, revocación, no publicación anticipada, publicación nativa, limpieza, digest histórico y runtime. Envíos 71–80. FAIL en etapa MAIL: el validador exigía exclusivamente el mencionado, mientras que GLPI encoló también qa-admin@example.invalid tanto para control nativo como para el programado. La evidencia aportada muestra los mismos destinatarios/eventos/plantillas en los cuatro pares de control; queda pendiente acreditar entrega Mailpit y no duplicados. no se completó la repetición, aprobación respondida ni restauración automática del cron. No etiquetar la regresión global como aprobada. No reintentar envíos publicados ni enviar la cola previa a ciegas; revisar `ejecucion.log` y los destinatarios de la cola antes de cualquier reanudación. No exportar SQL, cuerpos privados o credenciales.

## RC2 — criterios obligatorios
Primero validar instalación/upgrade en laboratorio aislado con snapshot y Mailpit sin relay. No ejecutar pruebas sobre cambios o tickets de clientes. Los escenarios de [RC1](QA-1.1.0.md) siguen vigentes y deben repetirse usando los binarios exactos de RC2.

| ID | Escenario | Resultado esperado |
|---|---|---|
| CHG-01 | Instalar RC2 encima de RC1 sin uninstall, reinstalar | Datos, eventos, permisos, políticas, cron y referencias existentes intactos; nuevas columnas Ticket/0 en filas antiguas; sin duplicar tarea cron. |
| CHG-02 | Crear Change sintético en entidad QA y abrir pestaña | Envíos programados visible a perfil autorizado en interfaz central, sin formularios para perfiles no autorizados. |
| CHG-03 | Programar seguimiento público con mención | Antes de vencimiento: 0 registros/cola/mail; en vencimiento: 1 ITILFollowup con itemtype=Change e items_id correcto, mención al actor directo autorizado. |
| CHG-04 | Seguimiento privado y mención privada | Seguimiento privado permitido con derechos nativos; mención privada rechazada; ningún correo al solicitante que no puede ver el contenido. |
| CHG-05 | Tarea pública/privada (600 s) | Una ChangeTask con changes_id correcto, autor, duración, privacidad nativa; paridad de evento y destinatarios frente a tarea nativa. |
| CHG-06 | Solución | Una ITILSolution con itemtype=Change y cambio actualizado por la API nativa; no se afecta un ticket con ID coincidente. |
| CHG-07 | Solicitud de aprobación | Una ChangeValidation con changes_id correcto, estado pendiente y aprobador individual autorizado; envío equivalente al control nativo. Responder con cuenta aprobadora mediante la interfaz nativa. |
| CHG-08 | Aprobador sin VALIDATE, entidad hermana, usuario inactivo o privado | Rechazo antes de crear o suspensión antes de publicar, ninguna solicitud ni correo. |
| CHG-09 | Editar/reprogramar/cancelar | Cambia fecha/cuerpo autorizado; no cambia objeto padre/autor/aprobador; cancelado sin entrega. |
| CHG-10 | El mismo ID existe en Ticket y Change | Ambos listados independientemente; POST forjado cruzado no modifica datos/auditoría; referencias nativas y reportes de ambos exactas. |
| CHG-11 | Cambio actualizado, eliminado, cerrado o resuelto; permisos revocados después de programar | Aplicar política sólo a cambios elegibles; ninguna publicación si se pierde autorización o elegibilidad. |
| CHG-12 | Reportes global/propios y auditoría | Filtro Ticket y Change separado; columnas tipadas, permiso de perfil/entidad nativo, no se muestran cuerpos/adjuntos, CSV no-store. |
| CHG-13 | Recuperación | Prueba SIGKILL en claim, add, transition y postcommit sobre entorno aislado. Reconciliación sólo con referencia nativa del mismo tipo y objeto. No repetir incertidumbres. |
| CHG-14 | Mailpit y cron automático | Comparar sujetos, IDs, plantillas, eventos, destinatarios y contenido marcado; sin duplicados tras 5 ejecuciones; cron permanente sin --force en VM aislada. |
| CHG-15 | Adjuntos públicos y carga maliciosa | Paridad del documento, relación ChangeTask/ITILFollowup/ITILSolution, acceso autorizado; archivos privados/ilegales/maliciosos rechazados, sin fuga previa. |
| CHG-16 | Restauración real | Restauración completa SQL+archivos de plugin/GLPI en clon VMware aislado, nunca en VM activa. |
| CHG-17 | Visual real | TinyMCE @, selección con teclado, formulario nativo, traducciones, layout, fecha y validaciones. |

Los controles de PHPStan, PSR-12, lint, composer qa, archivos ZIP/tar.gz y SHA256 en GitHub Actions no sustituyen ninguna prueba nativa. Registrar fecha UTC, commit, ambiente, datos sintéticos, historial de estados, IDs nativos, notificaciones y prueba ejecutada por caso. No convertir PENDING/FAIL a PASS sin evidencia.

## Verificación de base de datos después de migración (solo lectura)

```bash
sudo mariadb glpi_lab -e "
SHOW COLUMNS FROM glpi_plugin_scheduledsend_messages;
SELECT itemtype,kind,state,COUNT(*) AS cantidad FROM glpi_plugin_scheduledsend_messages GROUP BY itemtype,kind,state;
SELECT id,itemtype,tickets_id,changes_id FROM glpi_plugin_scheduledsend_messages
WHERE NOT ((itemtype='Ticket' AND tickets_id>0 AND changes_id=0)
       OR (itemtype='Change' AND changes_id>0 AND tickets_id=0));
SELECT id,name,state,mode,frequency FROM glpi_crontasks WHERE name='scheduledsendpublish';
"
```

La consulta de identidad inválida devuelve cero filas. Verificar digest de las columnas históricas antes/después (no comparar SELECT * tras añadir columnas). Verificar tabla de auditoría y permisos sin modificaciones. Mantener copia de todos los respaldos fuera del directorio de plugins.

## Publicación
RC2 es rama de laboratorio y revisión; GitHub Actions debe generar artefacto candidato, sin publicar v1.1.0 estable. Tras aprobación de los criterios, actualizar documentación de Marketplace y la condición de release explícita para 1.1.0, revisar el diff, ejecutar CI sobre commit final de main, publicar assets verificables. No mover tags ni sobrescribir assets. Producción queda fuera del alcance de RC2.
