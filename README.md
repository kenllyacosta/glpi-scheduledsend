# ScheduledSend for GLPI

**1.1.0-rc.2 · ASOTECH · Laboratory candidate**

Schedule ticket and change follow-ups, tasks, solutions and approval requests for a future date using GLPI's native automatic actions, editor and business objects. No GLPI core changes.

## Compatibility and status

Target: GLPI **12.0.3**, PHP **8.3** and MariaDB **10.11** on Ubuntu 24.04. The predecessor 0.9.0-rc.1 was tested in the laboratory and installed in production; 1.0.0 remains the existing stable distribution. This candidate adds native Change support and requires new native GLPI/Mailpit regression before promotion. RC1 publications and HTTP authorization passed in ASOTECH; the first queue check incorrectly assumed only the mentioned actor: the native and scheduled controls also include the configured QA administrator. Mailpit delivery and no-duplicate validation remain to be completed. It does not certify other GLPI/PHP/database versions or confer Marketplace approval.

- Public/private follow-ups and tasks, public solutions, and scheduled individual approval requests (candidate); IANA time zones and optional native work calendars.
- Native rich-text @mentions for public content and existing eligible direct ticket/change actors, with server-side authorization checks (candidate).
- Own-send editing/rescheduling/cancellation and immediate execution request via the next eligible cron.
- Entity-local policies, bounded pre-publication retries, manual reconciliation of uncertain sends; no blind resend.
- Authorized metadata dashboard, CSV exports and audit; pending body and file data are not shown to other authors.
- Optional public attachments (disabled by default; local ClamAV mandatory, at most two files of 1 MiB each). Private attachments, inline images and replacement of pending files are not supported.
- Additive upgrade from 0.1.1; native editor and English/Spanish/French interface labels.

See [release notes](RELEASE-NOTES.md) and [QA summary](docs/QA-SUMMARY.md) for the known limitations. Use an isolated staging instance before real tickets. The native solution notification control encountered a PHP process fault in QA; its cause remains unknown. Keep candidate features, scheduled solutions and attachments out of ordinary production until native acceptance. There is no entity toggle by publication type in this version; a follow-up-only pilot requires a restricted trusted cohort and operating procedure.

## Installation

For stable use, download a [release asset](https://github.com/kenllyacosta/glpi-scheduledsend/releases/latest) ZIP or tar.gz and verify its published SHA-256, or export the runtime from the exact Git tag. Extract the single `scheduledsend/` directory into GLPI's `plugins/`. Install and activate using native GLPI CLI or the plugin manager. Never uninstall an existing version to upgrade. Back up and verify recovery first. On a fresh install, native Super-Admin profiles with configuration update permission receive all ScheduledSend rights, and the publication action is scheduled in CLI mode (60 s). Existing permissions and cron settings are preserved on upgrade. Configure entity policies and verify the existing external scheduler before using real tickets. See [installation / upgrade](docs/INSTALLATION.md), [quickstart](docs/QUICKSTART.md), [rollback](docs/ROLLBACK.md) and [attachments](docs/ATTACHMENTS-RC.md).

## Español

ScheduledSend permite programar seguimientos, tareas, soluciones y solicitudes de aprobación de tickets y cambios en GLPI 12.0.3. La versión 1.0.0 habilita los permisos del Super-Admin y la acción automática en instalaciones nuevas. Mantiene configuración por entidad, calendario laboral, texto enriquecido, reintentos conservadores, auditoría y reportes. No se modifica el núcleo de GLPI. Consulta la [instalación paso a paso](docs/INSTALLATION.md), las [notas de versión](RELEASE-NOTES.md) y la [guía de administración](docs/ADMIN-GUIDE.md). Revisa las limitaciones y las pruebas pendientes antes de ampliar el uso en producción. Marketplace todavía requiere aprobación externa.

## Development and security

For Marketplace preparation see [the readiness checklist](docs/MARKETPLACE.md). See [testing](docs/TESTING.md), [architecture](docs/ARCHITECTURE.md), [contributing](CONTRIBUTING.md) and [security](SECURITY.md). GPL-3.0-or-later; see LICENSE. Developed by ASOTECH; independent of the GLPI project. No GLPI endorsement implied.
