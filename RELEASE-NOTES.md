# ScheduledSend v1.2.0-rc.1 — LAB candidate

Implements the Issue #14 navigation and form organization changes without replacing the native GLPI publication or permission logic. The plugin configuration link now opens the authorized portal, with Reports, Reconciliation and Cron status shown only where allowed. Existing report and CSV links remain supported. Ticket and Change retain their native Scheduled sends tabs.

## Upgrade and acceptance

This is a candidate only, not a stable release and not authorized for production. Use GLPI 12.0.3 / PHP 8.3+ and the isolated LAB procedure in [QA-1.2.0-rc.1](docs/QA-1.2.0-rc.1.md). The migrated seven TIMESTAMP columns, history, entity settings, profile rights and cron settings must remain unchanged. No new database migration is intended. Real browser, native notifications and functional acceptance are required; CI alone is not acceptance.
