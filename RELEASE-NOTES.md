# ScheduledSend v1.0.0

First stable distribution release of ScheduledSend by ASOTECH. Target: GLPI 12.0.3 with PHP 8.3 and MariaDB 10.11.

## What's new
- Fresh installation grants all eight ScheduledSend permissions to native GLPI Super-Admin profiles with native configuration update permission; all other profiles start denied. No change to native ticket/entity ACLs.
- Fresh installation registers the native `scheduledsendpublish` action as Scheduled / CLI, every 60 seconds, batch size 20. It reuses GLPI's external scheduler without changing the operating system crontab.
- Upgrades and repeated installation without uninstall preserve existing rights, scheduled messages, event history and automatic-action configuration, including intentionally disabled actions. After a prior uninstall or partial installation, missing grants default to zero and a missing action is registered disabled; removed administrative configuration is not reconstructed.
- GitHub Actions gates the stable GitHub Release on checks, quality and verified packaging. Release files are the runtime ZIP, tar.gz and SHA-256 sidecar; the automatic GitHub source archives are not installation packages.
- Expanded direct CLI installation, upgrade, startup and troubleshooting documentation.

## Scope and known limitations

The 0.9.0-rc.1 laboratory evidence is historical. Its functional follow-up, ACL, concurrency, recovery and notification findings are in [QA-SUMMARY.md](docs/QA-SUMMARY.md). The operator confirmed 0.9.0-rc.1 installation, activation and enabling the automatic action in production; this is not a complete production regression of 1.0.0. Consult the CI run for this exact release and complete isolated native install/upgrade, backup-restore and publication acceptance before wider production deployment.

The stable designation is for the release distribution and core follow-up use. Advanced scheduling (tasks and solutions) and optional public attachments still require specific acceptance before ordinary production use. The native solution-notification control previously suffered a PHP process fault after the native solution persisted; its cause is unknown. Positive private-task notification parity, full negative attachment multipart matrix, visual/accessibility review, fresh final artifact clone restore, global scheduler acceptance, measured coverage and dependency lock review remain open. Attachments are off by default; initial email inclusion is not guaranteed. There is no per-type switch, so restrict access to a trusted cohort and enforce follow-up-only operational scope until acceptance is complete. No claim of production certification, zero defects or end-to-end exactly-once mail.

## Installation
See [Installation / upgrade](docs/INSTALLATION.md), [Administration](docs/ADMIN-GUIDE.md) and [Rollback](docs/ROLLBACK.md). Always verify SHA-256, take a coherent recoverable backup and avoid uninstalling to upgrade. Marketplace approval is a separate step.
