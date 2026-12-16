# ScheduledSend for GLPI

**0.9.0-rc.1 · ASOTECH · Public prerelease candidate**

Schedule ticket follow-ups, tasks and solutions for a future date using GLPI's native automatic actions, editor and business objects. No GLPI core changes.

## Compatibility and status

Validated in a laboratory with GLPI **12.0.3**, PHP **8.3** and MariaDB **10.11** on Ubuntu 24.04. The metadata deliberately limits GLPI compatibility to the tested version. Other GLPI/PHP/database versions are not certified. This is a **release candidate**, not a stable release or an approved Marketplace plugin.

- Public/private follow-ups and tasks, public solutions, IANA time zones and optional native work calendars.
- Own-send editing/rescheduling/cancellation and immediate execution request via the next eligible cron.
- Entity-local policies, bounded pre-publication retries, manual reconciliation of uncertain sends; no blind resend.
- Authorized metadata dashboard, CSV exports and audit; pending body and file data are not shown to other authors.
- Optional public attachments (disabled by default; local ClamAV mandatory, at most two files of 1 MiB each). Private attachments, inline images and replacement of pending files are not supported.
- Additive upgrade from 0.1.1; native editor and English/Spanish/French interface labels.

See [release notes](RELEASE-NOTES.md) and [QA summary](docs/QA-SUMMARY.md) for the known limitations. Use an isolated staging instance before real tickets. The native solution notification control encountered a PHP process fault in QA; its cause remains unknown. Keep scheduled solutions and attachments out of the initial production pilot. There is no entity toggle by publication type in this RC; a follow-up-only pilot requires a restricted trusted cohort and operating procedure.

## Installation

Download a release **asset** ZIP or tar.gz and verify its published SHA-256. Extract the single `scheduledsend/` directory into GLPI's `plugins/`. Use the GLPI plugin manager to install and enable. Never uninstall an existing version to upgrade. Backup and verify recovery first. The plugin task starts disabled on fresh install; enable only after configuring permissions, entity settings and a verified external scheduler. See [installation / upgrade](docs/INSTALLATION.md), [quickstart](docs/QUICKSTART.md), [rollback](docs/ROLLBACK.md) and [attachments](docs/ATTACHMENTS-RC.md).

## Español

ScheduledSend permite programar seguimientos, tareas y soluciones de tickets en GLPI 12.0.3. Esta candidata incluye configuración por entidad, calendario laboral, texto enriquecido, reintentos conservadores, auditoría y reportes. No se modifica el núcleo de GLPI. Consulta las [notas de versión](RELEASE-NOTES.md) y [guía de administración](docs/ADMIN-GUIDE.md). La versión estable y Marketplace todavía requieren aceptación.

## Development and security

See [testing](docs/TESTING.md), [architecture](docs/ARCHITECTURE.md), [contributing](CONTRIBUTING.md) and [security](SECURITY.md). GPL-3.0-or-later; see LICENSE. Developed by ASOTECH; independent of the GLPI project. No GLPI endorsement implied.
