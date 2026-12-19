# ScheduledSend for GLPI

![ScheduledSend logo](logo.png)

[![GitHub Actions](https://github.com/kenllyacosta/glpi-scheduledsend/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/kenllyacosta/glpi-scheduledsend/actions/workflows/ci.yml)
[![Latest release](https://img.shields.io/github/v/release/kenllyacosta/glpi-scheduledsend?label=release)](https://github.com/kenllyacosta/glpi-scheduledsend/releases/latest)
[![Downloads](https://img.shields.io/github/downloads/kenllyacosta/glpi-scheduledsend/total)](https://github.com/kenllyacosta/glpi-scheduledsend/releases)
[![License: GPL-3.0-or-later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)
[![GLPI 12.0.3](https://img.shields.io/badge/GLPI-12.0.3-blue)](docs/INSTALLATION.md)
[![PHP 8.3+](https://img.shields.io/badge/PHP-8.3%2B-777BB4?logo=php&logoColor=white)](docs/INSTALLATION.md)
[![Issues](https://img.shields.io/github/issues/kenllyacosta/glpi-scheduledsend)](https://github.com/kenllyacosta/glpi-scheduledsend/issues)
[![Stars](https://img.shields.io/github/stars/kenllyacosta/glpi-scheduledsend?style=flat)](https://github.com/kenllyacosta/glpi-scheduledsend/stargazers)

**Version 1.2.0 · ASOTECH** — [download the verified stable release](https://github.com/kenllyacosta/glpi-scheduledsend/releases/tag/v1.2.0). Release Gate: **GO**. Marketplace approval is separate.

Schedule ticket and change follow-ups, tasks, solutions and approval requests for a future date using GLPI's native automatic actions, editor and business objects. No GLPI core changes.

## Compatibility and status

Target: GLPI **12.0.3**, PHP **8.3** and MariaDB **10.11** on Ubuntu 24.04. PHP 8.3/8.4 are covered by isolated CI checks; native integration was exercised on the stated laboratory stack. See the [1.2.0 release gate](docs/RELEASE-GATE-1.2.0.md), [1.2.0 candidate QA](docs/QA-1.2.0-rc.1.md), [1.1.2 QA closure](docs/QA-1.1.2.md), [1.1.1 candidate QA](docs/QA-1.1.1.md) and [historical final QA summary](docs/QA-1.1.0-FINAL.md) for the RC2 regression, operator attestations, limitations and final-package checks. No broader GLPI/PHP/database compatibility or Marketplace approval is implied.

- Public/private follow-ups and tasks, public solutions, and scheduled individual approval requests; IANA time zones and optional native work calendars.
- Native rich-text @mentions for public content and existing eligible direct ticket/change actors, with server-side authorization checks.
- Own-send editing/rescheduling/cancellation and immediate execution request via the next eligible cron.
- Entity-local policies, bounded pre-publication retries, manual reconciliation of uncertain sends; no blind resend.
- Authorized metadata dashboard, CSV exports and audit; pending body and file data are not shown to other authors.
- Optional public attachments (disabled by default; local ClamAV mandatory, at most two files of 1 MiB each). Private attachments, inline images and replacement of pending files are not supported.
- Additive upgrade from 0.1.1; native editor and English/Spanish/French interface labels.

See [release notes](RELEASE-NOTES.md) and the [release gate](docs/RELEASE-GATE-1.2.0.md). The installed plugin list includes a repository link and a configuration link to the active entity when authorized. Verify the exact final artifact on staging before controlled production rollout; there is no separate entity toggle by publication type. Never run fault-injection tests in production.

## Installation

For stable use, download a [release asset](https://github.com/kenllyacosta/glpi-scheduledsend/releases/latest) ZIP or tar.gz and verify its published SHA-256, or export the runtime from the exact Git tag. Extract the single `scheduledsend/` directory into GLPI's `plugins/`. Install and activate using native GLPI CLI or the plugin manager. Never uninstall an existing version to upgrade. Back up and verify recovery first. On a fresh install, native Super-Admin profiles with configuration update permission receive all ScheduledSend rights, and the publication action is scheduled in CLI mode (60 s). Existing permissions and cron settings are preserved on upgrade. Configure entity policies and verify the existing external scheduler before using real tickets. See [installation / upgrade](docs/INSTALLATION.md), [quickstart](docs/QUICKSTART.md), [rollback](docs/ROLLBACK.md) and [attachments](docs/ATTACHMENTS-RC.md).

## Español

ScheduledSend permite programar seguimientos, tareas, soluciones y solicitudes de aprobación de tickets y cambios en GLPI 12.0.3. La versión 1.2.0 reorganiza los formularios y añade un portal de configuración con acceso según permisos; conserva los permisos del Super-Admin y la acción automática en instalaciones nuevas. Mantiene configuración por entidad, calendario laboral, texto enriquecido, reintentos conservadores, auditoría y reportes. No se modifica el núcleo de GLPI. Consulta la [instalación paso a paso](docs/INSTALLATION.md), las [notas de versión](RELEASE-NOTES.md) y la [guía de administración](docs/ADMIN-GUIDE.md). Revisa las limitaciones y valida el paquete final en un entorno aislado antes de ampliar el uso en producción. Marketplace todavía requiere aprobación externa.

## Development and security

For Marketplace preparation see [the readiness checklist](docs/MARKETPLACE.md). See [testing](docs/TESTING.md), [architecture](docs/ARCHITECTURE.md), [contributing](CONTRIBUTING.md) and [security](SECURITY.md). GPL-3.0-or-later; see LICENSE. Developed by ASOTECH; independent of the GLPI project. No GLPI endorsement implied.
