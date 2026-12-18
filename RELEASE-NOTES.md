# ScheduledSend v1.2.0

This release reorganizes scheduling and configuration while preserving GLPI's native publication, permission and UTC handling.

## What's new

- Ticket and Change forms group content, scheduling and advanced options; controls adapt to the selected publication type and visibility.
- Scheduling displays the selected preset or local date with its IANA timezone. The server still calculates the authoritative UTC due time. Task duration is shown in HH:MM:SS.
- The configuration link opens a permission-aware portal with Configuration, Reports, Reconciliation and Cron status where authorized.
- Native entity and profile tabs and legacy report/CSV URLs remain available. Settings and rights are grouped, and existing scheduled items have a collapsible detail view.

## Compatibility, upgrade and safety

Target: GLPI 12.0.3, PHP 8.3 and MariaDB 10.11. PHP 8.4 is covered by isolated CI checks; broader native compatibility is not claimed. No additional schema migration is intended when upgrading from 1.1.2; preserve the seven UTC TIMESTAMP columns, existing history, rights, entity settings and cron configuration. Use native installation/upgrade without uninstalling, verify backups, and test the exact published archives in an isolated instance before production.

Download the ZIP or tar.gz and verify both archive hashes against the release SHA-256 manifest. See [installation](docs/INSTALLATION.md), [rollback](docs/ROLLBACK.md), [candidate QA](docs/QA-1.2.0-rc.1.md) and the [release gate](docs/RELEASE-GATE-1.2.0.md). GLPI Marketplace approval is a separate external process.
