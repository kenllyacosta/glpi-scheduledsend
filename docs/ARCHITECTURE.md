# Arquitectura
- Policy y Content: validación UTC/zona IANA, conversión, estados, longitud/UTF-8 y saneamiento GLPI RichText + lista permitida DOM, atributos mínimos y transformación de estilos semánticos. El formato text legado se escapa como texto, no se interpreta como HTML. Los payloads en Base64 no son criptografía.
- Forms, I18n, TicketTab, ProfileTab, RecoveryTab: integración de tabs nativos, Twig textareaField con richtext, CSRF del plugin, traducción interna según glpilanguage y presentación responsive; sin librerías externas.
- Access: permisos del perfil y lectura nativa de entidad/ticket; contexto de autor reconstruido solamente para llamada nativa, restaurado en finally.
- Repository: DDL aditiva idempotente, DBAL para datos, CAS id+state+revision y auditoría transaccional. GET_LOCK con clave por base e ID, sostenido desde selección actualizada a finalización; se libera al terminar o cerrar la conexión. Recovery usa mismo lock. El lock no sustituye privilegios ni garantías frente a cambios externos.
- Worker: claim durable, FOR UPDATE del ticket, llamada nativa ITILFollowup, TicketTask o ITILSolution, cambio a published y auditoría en la misma transacción de publicación. Los resultados ambiguos quedan processing/failed y no se reintentan. Integridad transaccional comprobada en los escenarios reportados en QA-SUMMARY.md. Notificaciones y hooks externos pueden tener efectos no transaccionales.
- Recovery: revisión manual restringida por permisos y entidad, verificación de revisión optimista, referencia opcional a seguimiento real validado; no establece que fue originado por el envío, no modifica followup_id ni vuelve a publicar.
- CronHealth: metadatos de tarea nativa, alerta orientativa de falta de ejecución.

Estados: pending→processing/cancelled/pending; processing→published/failed/suspended/reconciled; failed→reconciled; suspended→cancelled; reconciled/published/cancelled terminales.

## Identidad del objeto (RC2)
- `ItemRef` representa exclusivamente Ticket o Change. El identificador de ticket histórico permanece en `tickets_id`; los nuevos cambios tienen `itemtype=Change, tickets_id=0, changes_id>0`. El identificador y tipo forman una identidad inseparable. Las filas preexistentes reciben valores aditivos `itemtype=Ticket, changes_id=0`; no se reescribe el historial.
- El Worker usa el bloqueo de fila del objeto padre correcto y verifica la relación de cada tipo nativo. ChangeTask/ChangeValidation usan `changes_id`; ITILFollowup/ITILSolution usan `itemtype + items_id`. La misma identidad gobierna formularios, permisos, listados, auditoría y reconciliación.
- No intercambiar IDs numéricos entre tipos. No realizar downgrade de código mientras existan filas Change capaces de ser reclamadas por la versión anterior.
