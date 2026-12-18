# ScheduledSend v1.1.2

This maintenance release converts exactly seven plugin-owned UTC DATETIME fields to TIMESTAMP, using GLPI native Migration. Existing values, IDs, nullability, indexes, profile rights, entity settings and cron settings are preserved. UTC database operations are scoped and restore the caller's time zone.

## Upgrade
- Target: GLPI 12.0.3, PHP 8.3, MariaDB 10.11. Do not run GLPI's global timestamp migration for this upgrade.
- Isolate plugin workers and user writes, verify an empty deliverable/uncertain queue, and take a consistent verified backup of database and runtime before upgrade.
- DDL auto-commits. On error, keep the plugin inactive and inspect the schema and backup; never restore code alone. See [controlled ASOTECH upgrade](docs/ASOTECH-UPGRADE-1.1.2.md).

## QA
The exact candidate passed native CI and LAB migration/reinstall, Ticket/Change publications, five SQL time zones, reports, approvals, notification parity and repeat/cleanup checks. Manual visual QA and reverse cross-type token check were not newly confirmed; other previously tested areas were not repeated. See [QA closure](docs/QA-1.1.2.md) for evidence and limitations. Marketplace acceptance is independent.
