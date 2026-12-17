# ScheduledSend — GLPI Plugins Catalog / Marketplace submission material

**Prepared by ASOTECH for stable v1.1.0. Not submitted or approved.**

| Field | Value |
|---|---|
| Name / key | ScheduledSend / scheduledsend |
| Author | ASOTECH |
| License | GPL-3.0-or-later |
| Repository | https://github.com/kenllyacosta/glpi-scheduledsend |
| Published stable release | https://github.com/kenllyacosta/glpi-scheduledsend/releases/tag/v1.1.0 |
| Installable tar.gz | https://github.com/kenllyacosta/glpi-scheduledsend/releases/download/v1.1.0/scheduledsend-1.1.0.tar.gz |
| SHA-256 | https://github.com/kenllyacosta/glpi-scheduledsend/releases/download/v1.1.0/scheduledsend-1.1.0.sha256 |
| Catalog XML | https://raw.githubusercontent.com/kenllyacosta/glpi-scheduledsend/main/catalog/scheduledsend.xml |
| Logo 40×40 | https://raw.githubusercontent.com/kenllyacosta/glpi-scheduledsend/main/catalog/scheduledsend.png |
| Support / issues | https://github.com/kenllyacosta/glpi-scheduledsend/issues |
| Native compatibility | GLPI 12.0.3 only; PHP ≥8.3; native QA on PHP 8.3/MariaDB 10.11, isolated CI PHP 8.3/8.4 |

## Description

**English:** ScheduledSend lets authorized GLPI agents schedule follow-ups, tasks, public solutions and individual approval requests for Tickets and Changes. Uses native rich-text public mentions, automatic actions and business objects. Supports entity-local policies, calendars, authorized metadata reports, audit and conservative recovery. No GLPI core changes. Public attachments are optional and require ClamAV.

**Español:** ScheduledSend permite programar seguimientos, tareas, soluciones públicas y solicitudes de aprobación individuales en tickets y cambios. Utiliza menciones públicas, acciones automáticas y registros nativos de GLPI. Incluye políticas por entidad, calendarios, reportes autorizados, auditoría y recuperación conservadora. Sin modificar el núcleo.

**Français :** ScheduledSend permet de planifier les suivis, tâches, solutions publiques et demandes de validation individuelles des tickets et changements. Mentions publiques, actions automatiques et objets natifs de GLPI, politiques par entité, calendriers, rapports autorisés et audit.

## Supporting material and technical review

- Versioned release, installable archives and checksums from the successful GitHub Actions release job.
- [Final QA summary](QA-1.1.0-FINAL.md), [installation](INSTALLATION.md), [administrator guide](ADMIN-GUIDE.md), [security](../SECURITY.md), [rollback](ROLLBACK.md).
- Attach genuine sanitized screenshots from the isolated GLPI instance: Ticket and Change scheduling, mention picker, individual approval, per-entity settings, report and installed-plugin links. Do not include real users, addresses, customer tickets, tokens or private data. Screenshots are not fabricated or attached here.
- Review GLPI-specific code standards and database API requirements. The native transaction locking reads in this release prevent publication/race hazards. The development candidate replaces upgrade DDL with native Migration. Initial CREATE and scoped locking reads require review; do not claim compliance or remove safety locks to pass review. See [MARKETPLACE.md](MARKETPLACE.md).

## Submission sequence

1. Confirm public stable artifacts, checksum, catalog XML and logo; add actual screenshots. Complete the database/API review before claiming conformity.
2. Register/sign in at https://plugins.glpi-project.org/ and submit the raw XML URL. Await catalog review/activation.
3. After catalog activation, request Marketplace review using the following email draft (not sent). Include the actual catalog entry link and sanitized evidence. Marketplace approval is separate; Cloud compatibility is not asserted.

**To:** glpi@teclib.com  
**Subject:** ScheduledSend v1.1.0 — GLPI Marketplace technical review request

Hello GLPI team,

ASOTECH maintains ScheduledSend, an open-source GLPI plugin for scheduled Ticket and Change follow-ups, tasks, solutions and individual approval requests. We would like to request technical review for inclusion in the GLPI Marketplace for self-hosted GLPI.

Repository: https://github.com/kenllyacosta/glpi-scheduledsend  
Stable release: https://github.com/kenllyacosta/glpi-scheduledsend/releases/tag/v1.1.0  
Catalog entry: [insert approved catalog URL]  
License: GPL-3.0-or-later. Native compatibility tested: GLPI 12.0.3.

The release is built and verified via GitHub Actions, with native regression, isolation, notification parity, recovery and clone acceptance summarized in docs/QA-1.1.0-FINAL.md. Installation, upgrade, rollback and security documentation are provided.

We would appreciate guidance on the supported native transaction-locking API for the remaining database compliance review. The plugin currently uses scoped locking reads to maintain correct atomic publication and race protection. We will validate any required alternative before Marketplace distribution.

Thank you,  
ASOTECH

Reference: https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/tutorial.html#publishing-your-plugin
