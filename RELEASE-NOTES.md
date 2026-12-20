# ScheduledSend v1.2.1

This patch removes the legacy ScheduledSend reports entry from GLPI's left sidebar. Reports remain available in the Reports tab inside the plugin configuration portal, with the existing permissions, filters and CSV export.

- Disable the legacy menu provider, including calls from older menu registrations.
- Add regression coverage for the disabled sidebar and permission-aware internal reports tab.
- No database migration or changes to scheduling, publication or profile rights.

Compatibility: GLPI 12.0.3 and PHP 8.3; isolated checks also cover PHP 8.4. Upgrade the existing plugin without uninstalling. If a previous sidebar entry remains cached, clear GLPI's cache and sign in again.

Download the ZIP or tar.gz and verify it against the attached SHA-256 manifest. See [installation](docs/INSTALLATION.md) and [release gate](docs/RELEASE-GATE-1.2.1.md).
