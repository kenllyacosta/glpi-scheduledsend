# ScheduledSend v1.1.1

Maintenance release for GLPI **12.0.3** (PHP 8.3+, native lab PHP 8.3/MariaDB 10.11).

- Native installed-plugin icon and matching catalog assets.
- Additive schema upgrades use GLPI Migration APIs with historical fields and existing configuration preserved.
- GitHub Actions gates include PHP 8.3/8.4, static quality, native migration, fresh install and archive integrity.
- Targeted Ticket and Change regressions, including native approval answers, notifications and automatic named cron, are recorded in [candidate QA](docs/QA-1.1.1.md).

See [installation and upgrade](docs/INSTALLATION.md), [rollback](docs/ROLLBACK.md), and [Marketplace preparation](docs/MARKETPLACE.md). Verify the published archives/checksums and test the exact artifact in staging before controlled rollout. Never uninstall to upgrade. The catalog is updated only after public release assets are verified; no Marketplace approval or Cloud certification is implied. Two transaction-scoped locking reads remain subject to GLPI upstream API guidance.

Historical v1.1.0 release notes remain in the immutable v1.1.0 tag.
