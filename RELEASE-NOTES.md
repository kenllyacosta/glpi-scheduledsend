# ScheduledSend v1.1.0 — stable

ASOTECH · GLPI 12.0.3 · GPL-3.0-or-later

- Schedule follow-ups, tasks, public solutions and individual approval requests in native Tickets and Changes.
- Use native rich-text public @mentions, authorized actor and entity checks, working calendars, reports and audit.
- Add the GitHub repository URL and a configuration link in the installed-plugin list. Authorized users reach the ScheduledSend tab of their active entity; other users are denied.
- Preserve existing scheduled messages, audit history, profile grants, entity settings and cron settings through additive upgrades. Fresh installs grant all rights to authorized native Super-Admin profiles and register a Scheduled/CLI action; no OS cron is installed.

The RC2 native QA and the operator's visual/isolated-clone confirmations support this promotion. The final version/links delta is explicitly covered by CI contract checks; validate it on the exact installed artifact before production. See [final QA](docs/QA-1.1.0-FINAL.md).

Download the installable ZIP or tar.gz plus SHA-256 file (not GitHub's automatic source archive). See [installation and upgrade](docs/INSTALLATION.md), [ASOTECH controlled deployment](docs/ASOTECH-UPGRADE-1.1.0.md), and [rollback](docs/ROLLBACK.md). Never uninstall to upgrade or blindly resend uncertain messages.

Compatibility is restricted to GLPI 12.0.3. Public attachments are optional, with ClamAV required; private attachments and private mentions are not supported. Native notification configuration determines recipients; no claim of exactly-once external SMTP delivery. Marketplace technical review and approval remain separate.
